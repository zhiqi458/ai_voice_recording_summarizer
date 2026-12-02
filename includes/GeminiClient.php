<?php
declare(strict_types=1);

final class GeminiClient
{
    private string $key;
    private string $endpoint;
    private string $model;

    public function __construct(string $key, string $endpoint, string $model)
    {
        if ($key === '') {
            throw new RuntimeException('Add a Gemini API key in Settings before processing a recording.');
        }
        if (!function_exists('curl_init')) {
            throw new RuntimeException('The PHP cURL extension is required.');
        }
        $this->key = $key;
        $this->endpoint = rtrim($endpoint, '/');
        $this->model = $model;
    }

    public function testConnection(): string
    {
        $result = $this->generate([
            'contents' => [['parts' => [['text' => 'Reply with the single word READY.']]]],
            'generationConfig' => ['maxOutputTokens' => 16],
        ]);
        return trim((string) ($result['candidates'][0]['content']['parts'][0]['text'] ?? 'Connected'));
    }

    public function transcribeAndSummarise(string $path, string $mime, string $audioLanguage, string $summaryLanguage): array
    {
        $languageInstruction = $audioLanguage === 'auto'
            ? 'Detect all spoken languages automatically and preserve mixed-language speech as spoken.'
            : 'The expected spoken language is ' . $audioLanguage . '; preserve any other language if the speakers switch.';
        $prompt = 'Analyze the entire attached audio/video recording from beginning to end. ' . $languageInstruction . '
Produce a complete verbatim transcript, preserving names, dates, numbers, technical terms, and meaningful context. Do not invent speech. Then write every summary section in ' . $summaryLanguage . '.
Return only valid JSON with exactly these string/array fields:
{"transcript":"complete transcript","overall_summary":"comprehensive paragraph","main_topics":["topic"],"important_points":["point"],"key_metrics_references":["detail"],"decisions_conclusions":["decision or empty-state text"],"action_items":["action or empty-state text"],"high_level_synthesis":"combined takeaways and next steps"}.
If there are no decisions or action items, use a short appropriate empty-state sentence in the selected summary language. Do not omit any of the seven summary sections.';

        $parts = [['text' => $prompt]];
        $remoteName = null;
        try {
            if (filesize($path) <= 15 * 1024 * 1024) {
                $contents = file_get_contents($path);
                if ($contents === false) {
                    throw new RuntimeException('The uploaded recording could not be read.');
                }
                $parts[] = ['inlineData' => ['mimeType' => $mime, 'data' => base64_encode($contents)]];
            } else {
                $remote = $this->uploadLargeFile($path, $mime, $remoteName);
                $parts[] = ['fileData' => ['mimeType' => $remote['mimeType'] ?? $mime, 'fileUri' => $remote['uri']]];
            }
            $response = $this->generate([
                'contents' => [['role' => 'user', 'parts' => $parts]],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'responseSchema' => [
                        'type' => 'OBJECT',
                        'required' => [
                            'transcript', 'overall_summary', 'main_topics', 'important_points',
                            'key_metrics_references', 'decisions_conclusions', 'action_items',
                            'high_level_synthesis',
                        ],
                        'properties' => [
                            'transcript' => ['type' => 'STRING'],
                            'overall_summary' => ['type' => 'STRING'],
                            'main_topics' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                            'important_points' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                            'key_metrics_references' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                            'decisions_conclusions' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                            'action_items' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                            'high_level_synthesis' => ['type' => 'STRING'],
                        ],
                    ],
                    'temperature' => 0.1,
                ],
            ]);
            $text = (string) ($response['candidates'][0]['content']['parts'][0]['text'] ?? '');
            $decoded = json_decode($text, true);
            if (!is_array($decoded)) {
                throw new RuntimeException('Gemini returned an unreadable result. Please try processing the recording again.');
            }
            return self::normalise($decoded);
        } finally {
            if ($remoteName !== null) {
                $this->deleteRemoteFile($remoteName);
            }
        }
    }

    private function generate(array $payload): array
    {
        $url = $this->endpoint . '/models/' . rawurlencode($this->model) . ':generateContent?key=' . rawurlencode($this->key);
        return $this->requestJson('POST', $url, $payload);
    }

    private function uploadLargeFile(string $path, string $mime, ?string &$remoteName): array
    {
        $url = preg_replace('~/v1/?$~', '/upload/v1beta/files', $this->endpoint) ?: $this->endpoint . '/upload/v1beta/files';
        $start = $this->curlRequest('POST', $url . '?key=' . rawurlencode($this->key), [
            'Content-Type: application/json',
            'X-Goog-Upload-Protocol: resumable',
            'X-Goog-Upload-Command: start',
            'X-Goog-Upload-Header-Content-Length: ' . filesize($path),
            'X-Goog-Upload-Header-Content-Type: ' . $mime,
        ], json_encode(['file' => ['display_name' => basename($path)]], JSON_THROW_ON_ERROR));
        $uploadUrl = $start['headers']['x-goog-upload-url'] ?? null;
        if (!$uploadUrl) {
            throw new RuntimeException('Gemini did not provide a resumable upload URL.');
        }
        $result = $this->curlStreamRequest($uploadUrl, $path, [
            'X-Goog-Upload-Offset: 0',
            'X-Goog-Upload-Command: upload, finalize',
        ]);
        $file = json_decode($result['body'], true);
        if (!is_array($file) || empty($file['file']['uri']) || empty($file['file']['name'])) {
            throw new RuntimeException('Gemini did not finish storing the recording.');
        }
        $remoteFile = $file['file'];
        $remoteName = (string) $remoteFile['name'];
        $deadline = time() + 1800;
        while (($remoteFile['state'] ?? 'ACTIVE') !== 'ACTIVE') {
            if (($remoteFile['state'] ?? '') === 'FAILED') {
                throw new RuntimeException('Gemini could not prepare the uploaded recording.');
            }
            if (time() >= $deadline) {
                throw new RuntimeException('Gemini timed out while preparing the recording.');
            }
            sleep(2);
            $status = $this->curlRequest('GET', $this->endpoint . '/' . ltrim($remoteFile['name'], '/') . '?key=' . rawurlencode($this->key), [], '');
            $remoteFile = json_decode($status['body'], true) ?: [];
        }
        return $remoteFile;
    }

    private function deleteRemoteFile(string $name): void
    {
        $this->curlRequest('DELETE', $this->endpoint . '/' . ltrim($name, '/') . '?key=' . rawurlencode($this->key), [], '');
    }

    private function curlStreamRequest(string $url, string $path, array $headers): array
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('The uploaded recording could not be read.');
        }
        $responseHeaders = [];
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_UPLOAD => true,
            CURLOPT_INFILE => $stream,
            CURLOPT_INFILESIZE => filesize($path),
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_TIMEOUT => 1800,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
                $length = strlen($line);
                $pair = explode(':', $line, 2);
                if (count($pair) === 2) {
                    $responseHeaders[strtolower(trim($pair[0]))] = trim($pair[1]);
                }
                return $length;
            },
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        fclose($stream);
        if ($body === false) {
            throw new RuntimeException('Could not upload the recording to Gemini: ' . $error);
        }
        if ($status < 200 || $status >= 300) {
            $decoded = json_decode($body, true);
            throw new RuntimeException((string) ($decoded['error']['message'] ?? ('The AI provider returned HTTP ' . $status . '.')));
        }
        return ['body' => $body, 'headers' => $responseHeaders];
    }

    private function requestJson(string $method, string $url, array $payload): array
    {
        $result = $this->curlRequest($method, $url, ['Content-Type: application/json'], json_encode($payload, JSON_THROW_ON_ERROR));
        $decoded = json_decode($result['body'], true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Gemini returned an invalid response.');
        }
        return $decoded;
    }

    private function curlRequest(string $method, string $url, array $headers, string $body): array
    {
        $responseHeaders = [];
        $curl = curl_init($url);
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_TIMEOUT => 1800,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
                $length = strlen($line);
                $pair = explode(':', $line, 2);
                if (count($pair) === 2) {
                    $responseHeaders[strtolower(trim($pair[0]))] = trim($pair[1]);
                }
                return $length;
            },
        ];
        if ($method === 'GET') {
            $options[CURLOPT_HTTPGET] = true;
        } else {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($curl, $options);
        $result = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($result === false) {
            throw new RuntimeException('Could not connect to the AI provider: ' . $error);
        }
        if ($status < 200 || $status >= 300) {
            $decoded = json_decode($result, true);
            $message = $decoded['error']['message'] ?? ('The AI provider returned HTTP ' . $status . '.');
            throw new RuntimeException((string) $message);
        }
        return ['body' => $result, 'headers' => $responseHeaders];
    }

    private static function normalise(array $result): array
    {
        $summary = is_array($result['summary'] ?? null) ? $result['summary'] : [];
        $source = array_merge($summary, $result);
        $aliases = [
            'transcript' => ['transcript', 'transcription', 'full_transcript', 'complete_transcript', 'transcript_text'],
            'overall_summary' => ['overall_summary', 'executive_summary', 'summary_overview', 'overview', 'summary'],
            'main_topics' => ['main_topics', 'topics_discussed', 'main_topics_discussed', 'topics'],
            'important_points' => ['important_points', 'key_points', 'important_discussion_points'],
            'key_metrics_references' => ['key_metrics_references', 'key_metrics', 'metrics_references', 'references_information'],
            'decisions_conclusions' => ['decisions_conclusions', 'decisions', 'conclusions'],
            'action_items' => ['action_items', 'next_steps', 'action_items_next_steps'],
            'high_level_synthesis' => ['high_level_synthesis', 'high_level_summary', 'synthesis'],
        ];
        $find = static function (array $source, array $names) {
            $wanted = array_map(
                static fn(string $name): string => strtolower(str_replace(['_', '-', ' '], '', $name)),
                $names
            );
            foreach ($source as $key => $value) {
                if (in_array(strtolower(str_replace(['_', '-', ' '], '', (string) $key)), $wanted, true)) {
                    return $value;
                }
            }
            return null;
        };
        $toText = static function ($value) use (&$toText): string {
            if (is_string($value) || is_numeric($value)) {
                return trim((string) $value);
            }
            if (is_array($value)) {
                if (isset($value['text'])) {
                    return $toText($value['text']);
                }
                $items = array_map($toText, $value);
                return trim(implode("\n", array_filter($items, static fn(string $item): bool => $item !== '')));
            }
            return '';
        };
        $normal = [];
        foreach (['transcript', 'overall_summary', 'high_level_synthesis'] as $key) {
            $normal[$key] = $toText($find($source, $aliases[$key]));
        }
        foreach (['main_topics', 'important_points', 'key_metrics_references', 'decisions_conclusions', 'action_items'] as $key) {
            $value = $find($source, $aliases[$key]);
            $values = is_array($value) ? $value : ($value === null || trim((string) $value) === '' ? [] : [$value]);
            $normal[$key] = array_values(array_filter(
                array_map($toText, $values),
                static fn(string $item): bool => $item !== ''
            ));
        }
        $missing = array_values(array_filter(
            ['transcript', 'overall_summary', 'high_level_synthesis'],
            static fn(string $key): bool => $normal[$key] === ''
        ));
        if ($missing) {
            throw new RuntimeException('Gemini response is missing required content: ' . implode(', ', $missing) . '. Please retry.');
        }
        return $normal;
    }
}
