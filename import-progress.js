(() => {
    'use strict';

    const messages = window.smartBeaverImport;
    const form = document.getElementById('fwi-form');
    const input = document.getElementById('fwi-files');
    const drop = document.getElementById('fwi-drop');
    const progress = document.getElementById('fwi-progress');
    const results = document.getElementById('fwi-results');
    const controls = form.querySelector('fieldset');
    let queue = [];
    let updateProgress = null;

    for (const slider of form.querySelectorAll('input[data-presets]')) {
        const presets = slider.dataset.presets.split(',');
        const display = slider.parentElement.querySelector('.fwi-slider-value');
        const updateValue = () => {
            const value = presets[slider.value] + slider.dataset.unit;
            display.textContent = value;
            slider.setAttribute('aria-valuetext', value);
        };
        slider.addEventListener('input', updateValue);
        updateValue();
    }

    function select(files) {
        if (!files.length) {
            return;
        }

        for (const file of files) {
            const row = document.createElement('li');
            const name = document.createElement('bdi');
            const status = document.createElement('span');
            name.textContent = file.name;
            status.textContent = messages.queued;
            row.append(name, ' · ', status);
            results.append(row);
            queue.push({ file, status, name });
        }
        if (updateProgress) {
            updateProgress();
        } else {
            void importQueue();
        }
    }

    input.addEventListener('change', () => {
        select(input.files);
        input.value = '';
    });
    drop.addEventListener('dragover', (event) => {
        event.preventDefault();
        event.dataTransfer.dropEffect = 'copy';
        drop.classList.add('is-dragging');
    });
    drop.addEventListener('dragleave', (event) => {
        if (!drop.contains(event.relatedTarget)) {
            drop.classList.remove('is-dragging');
        }
    });
    drop.addEventListener('drop', (event) => {
        event.preventDefault();
        drop.classList.remove('is-dragging');
        select(event.dataTransfer.files);
    });

    function uploadWithProgress(job, body, bar) {
        return new Promise((resolve, reject) => {
            const xhr = new XMLHttpRequest();
            let processingTimer;
            xhr.upload.addEventListener('progress', (event) => {
                if (!event.lengthComputable || !event.total) {
                    bar.removeAttribute('value');
                    return;
                }
                const percent = Math.floor(event.loaded / event.total * 100);
                bar.value = percent;
                job.status.textContent = messages.uploadPercent.replace('%d', percent).replace('%%', '%');
            });
            xhr.upload.addEventListener('load', () => {
                job.status.textContent = messages.processing;
                bar.removeAttribute('value');
                bar.setAttribute('aria-label', job.file.name + ' · ' + messages.processing);
                if (!messages.processingTime) {
                    return;
                }
                const started = performance.now();
                const time = document.createElement('span');
                time.className = 'fwi-processing-time';
                const updateTime = () => {
                    const seconds = Math.floor((performance.now() - started) / 1000);
                    const duration = Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
                    time.textContent = messages.processingTime.replace('%s', duration);
                };
                job.status.append(' · ', time);
                updateTime();
                processingTimer = setInterval(updateTime, 1000);
            });
            xhr.addEventListener('loadend', () => clearInterval(processingTimer));
            xhr.addEventListener('load', () => resolve(xhr));
            for (const event of ['error', 'abort', 'timeout']) {
                xhr.addEventListener(event, reject);
            }
            xhr.open('POST', messages.url);
            xhr.responseType = 'json';
            xhr.send(body);
        });
    }

    async function upload(job, settings) {
        const bar = document.createElement('progress');
        bar.className = 'fwi-file-progress';
        bar.max = 100;
        bar.value = 0;
        bar.setAttribute('aria-label', job.file.name + ' · ' + messages.uploading);
        job.status.textContent = messages.uploading;
        job.status.after(bar);
        try {
            const body = new FormData();
            body.set('action', messages.action);
            body.set('nonce', messages.nonce);
            body.set('image', job.file, job.file.name);
            for (const [name, value] of settings) {
                body.set(name, value);
            }
            const xhr = await uploadWithProgress(job, body, bar);
            const result = xhr.response;
            if (xhr.status < 200 || xhr.status >= 300 || !result?.success) {
                job.status.textContent = result?.data?.message || messages.failed;
                job.status.classList.add('fwi-error');
                return 0;
            }
            const link = document.createElement('a');
            link.href = result.data.url;
            link.replaceChildren(job.name);
            job.status.parentNode.prepend(link);
            job.status.textContent = result.data.note;
            if (result.data.sizes) {
                const sizes = document.createElement('span');
                sizes.className = 'fwi-size-stats';
                sizes.textContent = result.data.sizes;
                job.status.after(sizes);
            }
            return result.data.parallel === 2 ? 2 : 1;
        } catch {
            job.status.textContent = messages.failed;
            job.status.classList.add('fwi-error');
            return 0;
        } finally {
            bar.remove();
        }
    }

    form.addEventListener('submit', (event) => event.preventDefault());

    async function importQueue() {
        const settings = new FormData(form);
        const mode = settings.get('parallel');
        const selected = form.elements.namedItem('parallel')?.selectedOptions[0];
        const auto = mode === 'auto' || selected?.hasAttribute('data-auto');
        let parallel = !auto && ['2', '3'].includes(mode) ? Number(mode) : 1;
        settings.delete('parallel');
        if (auto) {
            settings.set('auto_parallel', '1');
        }
        let next = 0;
        let done = 0;
        const showProgress = () => {
            const total = queue.length;
            const count = messages.progress.replace('%1$d', done).replace('%2$d', total);
            const active = Math.min(total - done, parallel);
            progress.textContent = auto && active > 0 && messages.autoParallel
                ? count + ' · ' + messages.autoParallel.replace('%d', active)
                : count;
        };

        updateProgress = showProgress;
        controls.disabled = true;
        async function worker() {
            while (next < queue.length) {
                const job = queue[next++];
                await upload(job, settings);
                done++;
                showProgress();
            }
        }

        try {
            showProgress();
            if (auto) {
                while (next < queue.length) {
                    showProgress();
                    const jobs = queue.slice(next, next + parallel);
                    next += jobs.length;
                    const limits = await Promise.all(jobs.map((job) => upload(job, settings)));
                    done += jobs.length;
                    if (limits.includes(0)) {
                        settings.delete('auto_parallel');
                    }
                    parallel = limits.every((limit) => limit === 2) ? 2 : 1;
                }
                showProgress();
            } else {
                await Promise.all(Array.from({ length: Math.min(queue.length, parallel) }, worker));
            }
        } finally {
            queue = [];
            updateProgress = null;
            controls.disabled = false;
        }
    }
})();
