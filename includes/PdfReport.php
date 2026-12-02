<?php
declare(strict_types=1);

final class PdfReport
{
    public static function render(array $report): string
    {
        $meta = $report['meta'] ?? [];
        $sections = [
            'Overall Summary' => $report['overall_summary'] ?? '',
            'Main Topics Discussed' => $report['main_topics'] ?? [],
            'Important Points' => $report['important_points'] ?? [],
            'Key Metrics, References & Information' => $report['key_metrics_references'] ?? [],
            'Decisions & Conclusions' => $report['decisions_conclusions'] ?? [],
            'Action Items & Next Steps' => $report['action_items'] ?? [],
            'High-Level Synthesis' => $report['high_level_synthesis'] ?? '',
        ];
        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Executive Summary Report</title>';
        $html .= '<style>
            @page{size:A4;margin:20mm}*{box-sizing:border-box}body{font:12pt/1.6 Arial,sans-serif;color:#17233c;margin:0}
            h1{font-size:24pt;margin:0 0 8px;color:#102b56}h2{font-size:14pt;color:#245fc4;border-bottom:1px solid #dce5f4;padding-bottom:5px;margin:24px 0 8px}
            .meta{font-size:10pt;color:#53627b;border-bottom:2px solid #e8eef8;padding:12px 0 18px}.meta span{display:block}
            ul{padding-left:22px}li{margin:4px 0}.brand{font-size:9pt;letter-spacing:1px;color:#53709d;text-transform:uppercase}
            @media print{body{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
        </style></head><body>';
        $html .= '<div class="brand">AI Voice Summarizer · Executive Report</div><h1>Recording Summary</h1><div class="meta">';
        foreach ([
            'Recording' => (string) ($meta['filename'] ?? ''),
            'Duration' => (string) ($meta['duration'] ?? 'Not available'),
            'File size' => (string) ($meta['file_size'] ?? ''),
            'Summary language' => (string) ($meta['language'] ?? ''),
            'Processed' => (string) ($meta['processed_at'] ?? ''),
        ] as $label => $value) {
            $html .= '<span><strong>' . Security::escape($label) . ':</strong> ' . Security::escape($value) . '</span>';
        }
        $html .= '</div>';
        foreach ($sections as $heading => $content) {
            $html .= '<section><h2>' . Security::escape($heading) . '</h2>';
            if (is_array($content)) {
                $html .= '<ul>';
                foreach ($content as $item) {
                    $html .= '<li>' . nl2br(Security::escape((string) $item)) . '</li>';
                }
                $html .= '</ul>';
            } else {
                $html .= '<p>' . nl2br(Security::escape((string) $content)) . '</p>';
            }
            $html .= '</section>';
        }
        $html .= '<script>window.addEventListener("load",function(){window.print()})</script></body></html>';
        return $html;
    }
}
