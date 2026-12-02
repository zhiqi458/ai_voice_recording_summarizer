<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/Security.php';
Security::startSession();
$csrf = Security::csrfToken();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= Security::escape($csrf) ?>">
    <title>AI Voice Summarizer</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
<nav class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="./" aria-label="AI Voice Summarizer home"><span class="brand-icon"><i class="fa-solid fa-wave-square"></i></span><span>AI Voice Summarizer</span></a>
        <div class="nav-status"><span class="engine-indicator" id="engineStatus"><i></i><span>Checking AI engine…</span></span><span class="stateless-badge">STATELESS REALTIME</span>
            <button type="button" class="settings-toggle" id="settingsToggle" aria-expanded="false" aria-controls="settingsPanel"><i class="fa-solid fa-sliders"></i><span>Settings</span></button>
        </div>
    </div>
</nav>
<main class="app-shell">
    <section class="hero">
        <div class="eyebrow"><span class="eyebrow-line"></span> LISTEN LESS. UNDERSTAND MORE.</div>
        <h1>Transform Voice &amp; Video into<br><span>Executive Intelligence</span></h1>
        <p>Transcribe meeting recordings, technical lectures, or bilingual audio with high-precision AI. Generate comprehensive multi-section summaries and PDF reports.</p>
    </section>

    <section class="settings-panel" id="settingsPanel" hidden aria-label="AI configuration">
        <div class="panel-heading"><div><span class="section-kicker">PROVIDER CONFIGURATION</span><h2>AI Engine Settings</h2></div><button class="icon-button" id="settingsClose" aria-label="Close settings"><i class="fa-solid fa-xmark"></i></button></div>
        <p class="panel-description">Keys are stored on this server in the protected .env file. Saved browser keys are kept in this browser only.</p>
        <div class="provider-grid">
            <div class="provider-card">
                <h3><span class="provider-mark gemini-mark"><i class="fa-solid fa-sparkles"></i></span>Google Gemini <small>PRIMARY ENGINE</small></h3>
                <label for="geminiEndpoint">API Base Endpoint</label><input id="geminiEndpoint" class="form-control" type="url" autocomplete="url" value="https://generativelanguage.googleapis.com/v1">
                <label for="geminiModel">Gemini Model</label><select id="geminiModel" class="form-select"><option>gemini-3.5-flash-lite</option><option>gemini-3.1-flash-lite</option><option>gemini-2.0-flash</option><option value="custom">Custom Model Name</option></select>
                <input id="geminiCustomModel" class="form-control custom-model" type="text" maxlength="120" placeholder="Custom model name" hidden>
                <label for="geminiKey">Gemini API Key</label><input id="geminiKey" class="form-control" type="password" autocomplete="new-password" placeholder="Paste API key (hidden)">
                <div class="provider-actions"><button class="btn btn-outline-primary btn-sm" data-test="gemini"><i class="fa-solid fa-plug"></i> Test Gemini Connection</button><span id="geminiTestResult" class="test-result" role="status"></span></div>
            </div>
            <div class="provider-card">
                <h3><span class="provider-mark agnes-mark"><i class="fa-solid fa-atom"></i></span>Agnes AI <small>SECONDARY PROVIDER</small></h3>
                <label for="agnesEndpoint">Agnes API Endpoint</label><input id="agnesEndpoint" class="form-control" type="url" autocomplete="url" value="https://apihub.agnes-ai.com/v1">
                <label for="agnesModel">Agnes AI Model</label><select id="agnesModel" class="form-select"><option>agnes-3.0-flash</option><option>agnes-2.5-flash</option><option value="custom">Custom Model Name</option></select>
                <input id="agnesCustomModel" class="form-control custom-model" type="text" maxlength="120" placeholder="Custom model name" hidden>
                <label for="agnesKey">Agnes API Key</label><input id="agnesKey" class="form-control" type="password" autocomplete="new-password" placeholder="Paste API key (hidden)">
                <div class="provider-actions"><button class="btn btn-outline-primary btn-sm" data-test="agnes"><i class="fa-solid fa-plug"></i> Test Agnes AI Connection</button><span id="agnesTestResult" class="test-result" role="status"></span></div>
            </div>
        </div>
        <div class="settings-footer"><span id="settingsMessage" role="status"></span><button class="btn btn-primary" id="saveSettings"><i class="fa-solid fa-shield-halved"></i> Save Settings to Server (.env)</button></div>
    </section>

    <section class="workspace-card">
        <div class="workspace-heading"><div><span class="section-kicker">NEW ANALYSIS</span><h2>Start with a recording</h2></div><span class="secure-note"><i class="fa-solid fa-lock"></i> Private by design</span></div>
        <div class="drop-zone" id="dropZone" tabindex="0" role="button" aria-label="Choose or drop an audio or video recording">
            <input id="fileInput" type="file" accept=".mp3,.wav,.m4a,.aac,.flac,.ogg,.wma,.mp4,.wmv,audio/*,video/mp4,video/x-ms-wmv" hidden>
            <div class="upload-icon"><i class="fa-solid fa-arrow-up-from-bracket"></i></div>
            <h3>Drop your recording here</h3><p>or <button type="button" class="browse-button" id="browseButton">browse files</button> from your device</p>
            <div class="format-tags"><span>MP3</span><span>WAV</span><span>M4A</span><span>AAC</span><span>FLAC</span><span>OGG</span><span>WMA</span><span>MP4</span><span>WMV</span><span>UP TO 250 MB</span></div>
        </div>
        <div class="file-preview" id="filePreview" hidden></div>
        <div class="configuration-row">
            <div class="language-field"><label for="audioLanguage"><span class="field-icon"><i class="fa-solid fa-ear-listen"></i></span> Audio language</label><select id="audioLanguage" class="form-select"><option value="auto" selected>Auto Detect</option><option value="Chinese">Chinese</option><option value="English">English</option><option value="Malay">Malay</option></select></div>
            <div class="language-field"><label for="summaryLanguage"><span class="field-icon purple"><i class="fa-solid fa-language"></i></span> Summary language</label><select id="summaryLanguage" class="form-select"><option>English</option><option>Malay</option><option selected>Chinese</option></select></div>
        </div>
        <div class="form-alert" id="formAlert" role="alert" hidden></div>
        <div class="processing-panel" id="processingPanel" hidden>
            <div class="processing-top"><span id="processingMessage">Preparing your recording...</span><span id="processingPercent">0%</span></div>
            <div class="progress"><div id="uploadProgress" class="progress-bar" style="width:0%"></div></div>
            <ol class="stepper" id="stepper"><li data-step="upload">Upload</li><li data-step="prepare">Prepare</li><li data-step="analysis">AI analysis</li><li data-step="summary">Summary</li><li data-step="report">Report</li><li data-step="complete">Complete</li></ol>
        </div>
        <button id="processButton" class="btn btn-primary process-button" disabled><i class="fa-solid fa-wand-magic-sparkles"></i> Transcribe &amp; Summarize</button>
        <p class="privacy-note"><i class="fa-solid fa-trash-can"></i> Your recording is deleted from the server after processing.</p>
    </section>

    <section class="results" id="results" hidden>
        <div class="results-toolbar"><div><span class="section-kicker">ANALYSIS COMPLETE</span><h2>Your Executive Summary</h2></div><div class="result-actions"><button class="btn btn-light" id="copySummary"><i class="fa-regular fa-copy"></i> Copy Summary</button><button class="btn btn-light" id="newAudio"><i class="fa-solid fa-plus"></i> New Audio</button><button class="btn btn-primary" id="downloadPdf"><i class="fa-regular fa-file-pdf"></i> Download PDF</button></div></div>
        <div class="summary-grid" id="summaryGrid"></div>
        <details class="transcript-card"><summary><span><i class="fa-solid fa-align-left"></i> Complete Audio Transcription (Whisper AI)</span><i class="fa-solid fa-chevron-down accordion-chevron"></i></summary><div class="transcript-body"><div class="transcript-tools"><span id="transcriptLanguage"></span><button class="btn btn-sm btn-outline-primary" id="copyTranscript"><i class="fa-regular fa-copy"></i> Copy Transcript</button></div><pre id="transcriptText"></pre></div></details>
    </section>
    <footer><span>AI Voice Summarizer</span><span><i class="fa-solid fa-shield-halved"></i> Stateless processing · No recording history</span></footer>
</main>
<div class="toast-container position-fixed bottom-0 end-0 p-3"><div id="noticeToast" class="toast border-0" role="status"><div class="toast-body"></div></div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/main.js" defer></script>
</body>
</html>
