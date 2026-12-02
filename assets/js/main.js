(() => {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const allowed = new Set(['mp3', 'wav', 'm4a', 'aac', 'flac', 'ogg', 'wma', 'mp4', 'wmv']);
    const maxBytes = 250 * 1024 * 1024;
    let selectedFile = null;
    let uploadedDuration = 0;
    let reportId = '';
    let currentResult = null;
    let audioUrl = '';
    const toast = bootstrap.Toast.getOrCreateInstance($('noticeToast'), { delay: 4000 });

    function updateEngineStatus(ready) {
        const status = $('engineStatus');
        status.classList.toggle('not-ready', !ready);
        status.querySelector('span').textContent = ready ? 'AI Engine Ready' : 'AI Engine Setup Required';
    }
    const showNotice = (message, isError = false) => {
        const element = $('noticeToast');
        element.classList.toggle('toast-error', isError);
        element.querySelector('.toast-body').textContent = message;
        toast.show();
    };
    const showError = (message) => {
        $('formAlert').textContent = message;
        $('formAlert').hidden = false;
    };
    const setStep = (step, message, percent) => {
        $('processingMessage').textContent = message;
        $('processingPercent').textContent = `${percent}%`;
        $('uploadProgress').style.width = `${percent}%`;
        const order = ['upload', 'prepare', 'analysis', 'summary', 'report', 'complete'];
        const current = order.indexOf(step);
        document.querySelectorAll('.stepper li').forEach((item, index) => {
            item.classList.toggle('active', index === current);
            item.classList.toggle('done', index < current);
        });
    };
    const formatSize = (bytes) => bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(2)} MB` : `${(bytes / 1024).toFixed(0)} KB`;

    function setFile(file) {
        $('formAlert').hidden = true;
        if (!file) return;
        const extension = file.name.split('.').pop().toLowerCase();
        if (!allowed.has(extension)) return showError('That file type is not supported. Choose one of the listed audio or video formats.');
        if (file.size < 1 || file.size > maxBytes) return showError('Choose a recording no larger than 250 MB.');
        selectedFile = file;
        uploadedDuration = 0;
        $('processButton').disabled = false;
        $('filePreview').replaceChildren();
        $('filePreview').hidden = false;
        const icon = document.createElement('span');
        icon.className = 'preview-icon';
        icon.innerHTML = extension === 'mp4' || extension === 'wmv' ? '<i class="fa-solid fa-film"></i>' : '<i class="fa-solid fa-file-audio"></i>';
        const info = document.createElement('div');
        info.className = 'preview-info';
        const name = document.createElement('strong');
        name.textContent = file.name;
        const detail = document.createElement('span');
        detail.textContent = `${formatSize(file.size)} · ${extension.toUpperCase()} · Duration loading`;
        info.append(name, detail);
        const remove = document.createElement('button');
        remove.className = 'icon-button remove-file';
        remove.type = 'button';
        remove.setAttribute('aria-label', 'Remove selected recording');
        remove.innerHTML = '<i class="fa-solid fa-xmark"></i>';
        remove.addEventListener('click', clearFile);
        $('filePreview').append(icon, info, remove);

        if (audioUrl) URL.revokeObjectURL(audioUrl);
        audioUrl = URL.createObjectURL(file);
        const media = document.createElement(extension === 'mp4' || extension === 'wmv' ? 'video' : 'audio');
        media.src = audioUrl;
        media.preload = 'metadata';
        media.controls = true;
        media.className = 'media-preview';
        media.addEventListener('loadedmetadata', () => {
            uploadedDuration = Number.isFinite(media.duration) ? Math.floor(media.duration) : 0;
            detail.textContent = `${formatSize(file.size)} · ${extension.toUpperCase()} · ${uploadedDuration ? formatDuration(uploadedDuration) : 'Duration unavailable'}`;
        }, { once: true });
        media.addEventListener('error', () => { detail.textContent = `${formatSize(file.size)} · ${extension.toUpperCase()} · Preview unavailable`; }, { once: true });
        $('filePreview').append(media);
    }

    function formatDuration(seconds) {
        return new Date(seconds * 1000).toISOString().slice(seconds >= 3600 ? 11 : 14, 19);
    }
    function clearFile() {
        selectedFile = null;
        uploadedDuration = 0;
        $('fileInput').value = '';
        $('filePreview').replaceChildren();
        $('filePreview').hidden = true;
        $('processButton').disabled = true;
        if (audioUrl) URL.revokeObjectURL(audioUrl);
        audioUrl = '';
    }

    $('browseButton').addEventListener('click', () => $('fileInput').click());
    $('dropZone').addEventListener('click', (event) => {
        if (event.target !== $('browseButton')) $('fileInput').click();
    });
    $('dropZone').addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); $('fileInput').click(); }
    });
    $('fileInput').addEventListener('change', (event) => setFile(event.target.files[0]));
    ['dragenter', 'dragover'].forEach((name) => $('dropZone').addEventListener(name, (event) => {
        event.preventDefault();
        $('dropZone').classList.add('dragging');
    }));
    ['dragleave', 'drop'].forEach((name) => $('dropZone').addEventListener(name, (event) => {
        event.preventDefault();
        $('dropZone').classList.remove('dragging');
        if (name === 'drop' && event.dataTransfer.files[0]) setFile(event.dataTransfer.files[0]);
    }));

    $('processButton').addEventListener('click', async () => {
        if (!selectedFile) return;
        $('formAlert').hidden = true;
        $('processButton').disabled = true;
        $('processingPanel').hidden = false;
        setStep('upload', 'Uploading your recording...', 5);
        try {
            const upload = await new Promise((resolve, reject) => {
                const request = new XMLHttpRequest();
                request.open('POST', 'upload.php');
                request.setRequestHeader('X-CSRF-Token', csrf);
                request.upload.onprogress = (event) => {
                    if (event.lengthComputable) {
                        const percent = Math.min(35, Math.round(event.loaded / event.total * 35));
                        setStep('upload', 'Uploading your recording...', percent);
                    }
                };
                request.onload = () => {
                    let response;
                    try { response = JSON.parse(request.responseText); } catch { return reject(new Error('The server returned an invalid upload response.')); }
                    if (request.status < 200 || request.status >= 300) return reject(new Error(response.error || 'Upload failed.'));
                    resolve(response);
                };
                request.onerror = () => reject(new Error('Network error while uploading the recording.'));
                const form = new FormData();
                form.append('csrf_token', csrf);
                form.append('recording', selectedFile);
                request.send(form);
            });
            setStep('prepare', 'Preparing recording for analysis...', 42);
            setStep('analysis', 'Gemini is analyzing the full recording...', 55);
            const response = await fetch('process.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                body: JSON.stringify({
                    upload_id: upload.upload_id,
                    audio_language: $('audioLanguage').value,
                    summary_language: $('summaryLanguage').value,
                    duration: uploadedDuration
                })
            });
            setStep('summary', 'Generating transcript and executive summary...', 78);
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Could not process this recording.');
            setStep('report', 'Preparing your executive report...', 94);
            await new Promise((resolve) => window.setTimeout(resolve, 120));
            setStep('complete', 'Analysis complete. Your report is ready.', 100);
            currentResult = data.result;
            reportId = data.report_id;
            renderResult(currentResult);
            $('results').hidden = false;
            $('results').scrollIntoView({ behavior: 'smooth', block: 'start' });
            showNotice('Recording processed successfully.');
        } catch (error) {
            showError(error.message || 'An unexpected processing error occurred.');
            $('processButton').disabled = false;
        } finally {
            window.setTimeout(() => { $('processingPanel').hidden = true; }, 1300);
        }
    });

    function renderResult(result) {
        const definitions = [
            ['overall_summary', 'Overall Summary', 'fa-align-left', false],
            ['main_topics', 'Main Topics Discussed', 'fa-list-ul', true],
            ['important_points', 'Important Points', 'fa-bullseye', true],
            ['key_metrics_references', 'Key Metrics, References & Information', 'fa-chart-simple', true],
            ['decisions_conclusions', 'Decisions & Conclusions', 'fa-circle-check', true],
            ['action_items', 'Action Items & Next Steps', 'fa-list-check', true],
            ['high_level_synthesis', 'High-Level Synthesis', 'fa-layer-group', false]
        ];
        const grid = $('summaryGrid');
        grid.replaceChildren();
        definitions.forEach(([key, title, icon, list]) => {
            const card = document.createElement('article');
            card.className = `summary-card ${key === 'overall_summary' || key === 'high_level_synthesis' ? 'wide' : ''}`;
            const heading = document.createElement('h3');
            heading.innerHTML = `<span class="summary-icon"><i class="fa-solid ${icon}"></i></span>`;
            const headingText = document.createElement('span');
            headingText.textContent = title;
            heading.append(headingText);
            card.append(heading);
            const content = result[key];
            if (list) {
                const ul = document.createElement('ul');
                const items = Array.isArray(content) && content.length ? content : ['No details were identified in the recording.'];
                items.forEach((value) => {
                    const li = document.createElement('li');
                    li.textContent = value;
                    ul.append(li);
                });
                card.append(ul);
            } else {
                const p = document.createElement('p');
                p.textContent = content || '';
                card.append(p);
            }
            grid.append(card);
        });
        $('transcriptText').textContent = result.transcript;
        $('transcriptLanguage').textContent = `${result.transcript.length.toLocaleString()} characters · Summary in ${result.meta.language}`;
    }
    function summaryText() {
        if (!currentResult) return '';
        const headings = {
            overall_summary: 'Overall Summary', main_topics: 'Main Topics Discussed', important_points: 'Important Points',
            key_metrics_references: 'Key Metrics, References & Information', decisions_conclusions: 'Decisions & Conclusions',
            action_items: 'Action Items & Next Steps', high_level_synthesis: 'High-Level Synthesis'
        };
        return Object.keys(headings).map((key) => `${headings[key]}\n${Array.isArray(currentResult[key]) ? currentResult[key].join('\n• ') : currentResult[key]}`).join('\n\n');
    }
    async function copyText(text, label) {
        try {
            await navigator.clipboard.writeText(text);
            showNotice(`${label} copied to clipboard.`);
        } catch {
            showNotice(`Could not copy ${label.toLowerCase()}. Check browser clipboard permissions.`, true);
        }
    }
    $('copySummary').addEventListener('click', () => copyText(summaryText(), 'Summary'));
    $('copyTranscript').addEventListener('click', () => copyText(currentResult?.transcript || '', 'Transcript'));
    $('newAudio').addEventListener('click', () => {
        currentResult = null;
        reportId = '';
        $('results').hidden = true;
        $('summaryGrid').replaceChildren();
        $('transcriptText').textContent = '';
        $('formAlert').hidden = true;
        $('processingPanel').hidden = true;
        clearFile();
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
    $('downloadPdf').addEventListener('click', async () => {
        if (!reportId) return showNotice('The report is no longer available. Process the recording again.', true);
        const popup = window.open('', '_blank');
        if (!popup) return showNotice('Allow pop-ups to open the print-ready report.', true);
        popup.document.write('<title>Preparing report…</title><p style="font:16px Arial;padding:2rem">Preparing your report…</p>');
        try {
            const response = await fetch('download_pdf.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                body: JSON.stringify({ report_id: reportId })
            });
            if (!response.ok) throw new Error('Could not create the report.');
            popup.document.open();
            popup.document.write(await response.text());
            popup.document.close();
        } catch (error) {
            popup.close();
            showNotice(error.message, true);
        }
    });

    const settingsPanel = $('settingsPanel');
    function toggleSettings(show) {
        settingsPanel.hidden = !show;
        $('settingsToggle').setAttribute('aria-expanded', String(show));
        if (show) settingsPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    $('settingsToggle').addEventListener('click', () => toggleSettings(settingsPanel.hidden));
    $('settingsClose').addEventListener('click', () => toggleSettings(false));
    function modelValue(selectId, customId, value) {
        const select = $(selectId);
        const standard = Array.from(select.options).some((option) => option.value === value || option.text === value);
        select.value = standard ? (Array.from(select.options).find((option) => option.value === value || option.text === value)?.value) : 'custom';
        $(customId).hidden = select.value !== 'custom';
        if (!standard) $(customId).value = value;
    }
    function chosenModel(selectId, customId) {
        return $(selectId).value === 'custom' ? $(customId).value.trim() : $(selectId).selectedOptions[0].text;
    }
    [['geminiModel', 'geminiCustomModel'], ['agnesModel', 'agnesCustomModel']].forEach(([selectId, customId]) => {
        $(selectId).addEventListener('change', () => {
            $(customId).hidden = $(selectId).value !== 'custom';
            if ($(selectId).value === 'custom') $(customId).focus();
        });
    });
    async function loadSettings() {
        try {
            const response = await fetch('api_settings.php');
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Could not load settings.');
            const settings = data.settings;
            $('geminiEndpoint').value = settings.gemini_endpoint;
            $('agnesEndpoint').value = settings.agnes_endpoint;
            modelValue('geminiModel', 'geminiCustomModel', settings.gemini_model);
            modelValue('agnesModel', 'agnesCustomModel', settings.agnes_model);
            const localGemini = localStorage.getItem('gemini_api_key');
            const localAgnes = localStorage.getItem('agnes_api_key');
            updateEngineStatus(settings.gemini_key_set);
            if (localGemini) $('geminiKey').value = localGemini;
            if (localAgnes) $('agnesKey').value = localAgnes;
            if (settings.gemini_key_set && !$('geminiKey').value) $('geminiKey').placeholder = 'A server key is saved (leave blank to keep it)';
            if (settings.agnes_key_set && !$('agnesKey').value) $('agnesKey').placeholder = 'A server key is saved (leave blank to keep it)';
        } catch (error) {
            updateEngineStatus(false);
            $('settingsMessage').textContent = error.message;
        }
    }
    function settingsPayload(action) {
        return {
            action,
            gemini_endpoint: $('geminiEndpoint').value.trim(),
            gemini_model: chosenModel('geminiModel', 'geminiCustomModel'),
            gemini_key: $('geminiKey').value,
            agnes_endpoint: $('agnesEndpoint').value.trim(),
            agnes_model: chosenModel('agnesModel', 'agnesCustomModel'),
            agnes_key: $('agnesKey').value
        };
    }
    async function submitSettings(action) {
        const response = await fetch('api_settings.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify(settingsPayload(action))
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'Settings request failed.');
        return data;
    }
    document.querySelectorAll('[data-test]').forEach((button) => button.addEventListener('click', async () => {
        const provider = button.dataset.test;
        const output = $(`${provider}TestResult`);
        button.disabled = true;
        output.textContent = 'Testing…';
        output.className = 'test-result';
        try {
            const data = await submitSettings(`test_${provider}`);
            output.textContent = data.message;
            output.classList.add('success');
        } catch (error) {
            output.textContent = error.message;
            output.classList.add('failure');
        } finally {
            button.disabled = false;
        }
    }));
    $('saveSettings').addEventListener('click', async () => {
        const button = $('saveSettings');
        const message = $('settingsMessage');
        button.disabled = true;
        message.textContent = 'Saving settings…';
        try {
            const payload = settingsPayload('save');
            const data = await submitSettings('save');
            updateEngineStatus(data.settings.gemini_key_set);
            if (payload.gemini_key) localStorage.setItem('gemini_api_key', payload.gemini_key);
            if (payload.agnes_key) localStorage.setItem('agnes_api_key', payload.agnes_key);
            $('geminiKey').value = '';
            $('agnesKey').value = '';
            if (data.settings.gemini_key_set) $('geminiKey').placeholder = 'A server key is saved (leave blank to keep it)';
            if (data.settings.agnes_key_set) $('agnesKey').placeholder = 'A server key is saved (leave blank to keep it)';
            message.textContent = data.message;
        } catch (error) {
            message.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    });
    loadSettings();
})();
