(() => {
    'use strict';

    const $ = id => document.getElementById(id);
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

    const form = $('resourceForm');
    const fileInput = $('resourceFile');
    const dropzone = $('dropzone');
    const filePreview = $('filePreview');
    const fileIcon = $('fileIcon');
    const feedback = $('formFeedback');
    const levelSelect = $('level');
    const classSelect = $('className');
    const uploadButton = $('uploadButton');
    const grid = $('resourceGrid');
    const pager = $('pager');
    const emptyState = $('emptyState');
    const searchInput = $('searchInput');
    const levelFilter = $('levelFilter');
    const subjectFilter = $('subjectFilter');
    const typeFilter = $('typeFilter');

    const maxBytes = Number(form.dataset.maxBytes);
    const classesByLevel = JSON.parse(form.dataset.classes);
    const allowedExtensions = ['pdf', 'doc', 'docx', 'pptx'];
    const fileIcons = { pdf: 'fa-file-pdf', doc: 'fa-file-word', docx: 'fa-file-word', pptx: 'fa-file-powerpoint' };

    const state = { page: 1, q: '', level: '', subject: '', type: '', highlightId: null };
    let requestCounter = 0;
    let pendingDelete = null;
    let uploading = false;
    let coverBlob = null;
    let coverPromise = Promise.resolve();
    let coverToken = 0;
    let thumbUrl = null;
    const PDFJS_URL = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';
    const PDFJS_WORKER = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    const coverMaxBytes = 5 * 1024 * 1024;
    const coverFile = $('coverFile');
    const coverThumb = $('coverThumb');
    const coverHint = $('coverHint');
    const coverHintDefault = coverHint.textContent;
    let pdfJsPromise = null;

    const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function formatBytes(bytes) {
        if (bytes < 1024) return `${bytes} B`;
        if (bytes < 1024 * 1024) return `${+(bytes / 1024).toFixed(1)} KB`;
        return `${+(bytes / (1024 * 1024)).toFixed(1)} MB`;
    }

    function formatDate(value) {
        const date = new Date(`${value}T00:00:00`);
        return Number.isNaN(date.getTime()) ? value : date.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
    }

    /* ---------- Toasts ---------- */
    const toastEl = $('appToast');
    const toast = bootstrap.Toast.getOrCreateInstance(toastEl, { delay: 4500 });
    function notify(message, type = 'success') {
        toastEl.classList.remove('text-bg-success', 'text-bg-danger');
        toastEl.classList.add(type === 'success' ? 'text-bg-success' : 'text-bg-danger');
        $('toastMessage').textContent = message;
        toast.show();
    }

    /* ---------- Cover image ---------- */
    function loadPdfJs() {
        if (window.pdfjsLib) return Promise.resolve(window.pdfjsLib);
        if (!pdfJsPromise) {
            pdfJsPromise = new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = PDFJS_URL;
                script.onload = () => {
                    window.pdfjsLib.GlobalWorkerOptions.workerSrc = PDFJS_WORKER;
                    resolve(window.pdfjsLib);
                };
                script.onerror = () => { pdfJsPromise = null; reject(new Error('pdf.js could not be loaded')); };
                document.head.appendChild(script);
            });
        }
        return pdfJsPromise;
    }

    function updateCoverPreview() {
        const source = (coverFile.files && coverFile.files[0]) || coverBlob;
        if (thumbUrl) { URL.revokeObjectURL(thumbUrl); thumbUrl = null; }
        if (!source) {
            coverThumb.innerHTML = '<i class="fa-regular fa-image"></i>';
            return;
        }
        thumbUrl = URL.createObjectURL(source);
        coverThumb.innerHTML = `<img src="${thumbUrl}" alt="Cover preview">`;
    }

    function setCoverHint(message, isError = false) {
        coverHint.textContent = message || coverHintDefault;
        coverHint.classList.toggle('error', isError);
    }

    async function renderPdfCover(file) {
        const pdfjs = await loadPdfJs();
        const pdf = await pdfjs.getDocument({ data: await file.arrayBuffer() }).promise;
        const page = await pdf.getPage(1);
        const base = page.getViewport({ scale: 1 });
        const viewport = page.getViewport({ scale: 480 / base.width });
        const canvas = document.createElement('canvas');
        canvas.width = Math.floor(viewport.width);
        canvas.height = Math.floor(viewport.height);
        const context = canvas.getContext('2d');
        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        await page.render({ canvasContext: context, viewport }).promise;
        const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/jpeg', 0.82));
        pdf.destroy();
        return blob;
    }

    function generateCover(file) {
        const ticket = ++coverToken;
        coverBlob = null;
        updateCoverPreview();
        setCoverHint('Creating cover from the first page...');
        coverPromise = renderPdfCover(file)
            .then(blob => {
                if (ticket !== coverToken) return;
                coverBlob = blob;
                updateCoverPreview();
                setCoverHint('Cover created automatically from the first page.');
            })
            .catch(() => {
                if (ticket !== coverToken) return;
                setCoverHint('The cover could not be created automatically. You can upload an image instead.', true);
            });
    }

    function resetCover() {
        coverToken++;
        coverBlob = null;
        coverFile.value = '';
        coverPromise = Promise.resolve();
        updateCoverPreview();
        setCoverHint('');
    }

    coverFile.addEventListener('change', () => {
        const file = coverFile.files[0];
        if (file && (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size > coverMaxBytes)) {
            coverFile.value = '';
            setCoverHint('The cover must be a JPG, PNG or WebP image of 5 MB or less.', true);
        } else {
            setCoverHint(file ? 'Using your uploaded cover image.' : (coverBlob ? 'Cover created automatically from the first page.' : ''));
        }
        updateCoverPreview();
    });

    /* ---------- Upload form ---------- */
    function showFeedback(message, type = 'error') {
        feedback.textContent = message;
        feedback.className = `form-feedback${type === 'success' ? ' success' : ''}`;
    }

    function clearInvalid() {
        form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
        dropzone.classList.remove('invalid');
    }

    function markInvalid(errors) {
        Object.keys(errors).forEach(name => {
            if (name === 'resource_file') {
                dropzone.classList.add('invalid');
                return;
            }
            const field = form.elements[name];
            if (field) field.classList.add('is-invalid');
        });
    }

    function updateClassOptions() {
        const level = levelSelect.value;
        classSelect.innerHTML = '';
        if (!level || !classesByLevel[level]) {
            classSelect.add(new Option('Select educational level first', ''));
            classSelect.disabled = true;
            return;
        }
        classSelect.add(new Option('Select class', ''));
        classesByLevel[level].forEach(item => classSelect.add(new Option(item, item)));
        classSelect.disabled = false;
    }

    function resetFilePicker() {
        fileInput.value = '';
        filePreview.hidden = true;
        coverToken++;
        coverBlob = null;
        coverPromise = Promise.resolve();
        updateCoverPreview();
        if (!coverFile.files.length) setCoverHint('');
    }

    function displayFile(file) {
        if (!file) return;
        clearInvalid();
        const extension = file.name.split('.').pop().toLowerCase();
        if (!allowedExtensions.includes(extension)) {
            showFeedback('Unsupported file format. Please choose PDF, DOC, DOCX or PPTX.');
            dropzone.classList.add('invalid');
            resetFilePicker();
            return;
        }
        if (file.size === 0) {
            showFeedback('The selected file is empty.');
            dropzone.classList.add('invalid');
            resetFilePicker();
            return;
        }
        if (file.size > maxBytes) {
            showFeedback(`The selected file is larger than the ${formatBytes(maxBytes)} limit.`);
            dropzone.classList.add('invalid');
            resetFilePicker();
            return;
        }
        $('fileName').textContent = file.name;
        $('fileMeta').textContent = `${extension.toUpperCase()} · ${formatBytes(file.size)}`;
        fileIcon.className = `file-icon ext-${extension}`;
        fileIcon.innerHTML = `<i class="fa-solid ${fileIcons[extension]}"></i>`;
        filePreview.hidden = false;
        showFeedback('');

        if (extension === 'pdf') generateCover(file);
        else { coverToken++; coverBlob = null; coverPromise = Promise.resolve(); updateCoverPreview(); setCoverHint(''); }

        const titleField = $('title');
        if (!titleField.value.trim()) {
            titleField.value = file.name.replace(/\.[^.]+$/, '').replace(/[_]+/g, ' ').trim();
        }
    }

    function setUploading(active) {
        uploading = active;
        uploadButton.disabled = active;
        uploadButton.querySelector('span').textContent = active ? 'Uploading…' : 'Upload resource';
        $('progressWrap').hidden = !active;
        if (active) {
            $('progressBar').style.width = '0%';
            $('progressValue').textContent = '0%';
            $('progressLabel').textContent = 'Uploading resource...';
        }
    }

    function sendUpload() {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', 'api/upload.php');
        xhr.setRequestHeader('X-CSRF-Token', csrfToken);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.responseType = 'text';

        xhr.upload.addEventListener('progress', event => {
            if (!event.lengthComputable) return;
            const percent = Math.round((event.loaded / event.total) * 100);
            $('progressBar').style.width = `${percent}%`;
            $('progressValue').textContent = `${percent}%`;
            if (percent === 100) $('progressLabel').textContent = 'Processing file...';
        });

        xhr.addEventListener('load', () => {
            let data = null;
            try { data = JSON.parse(xhr.responseText); } catch (e) { /* non-JSON response */ }
            setUploading(false);

            if (data && data.success) {
                form.reset();
                clearInvalid();
                resetFilePicker();
                resetCover();
                updateClassOptions();
                showFeedback('');
                notify(data.message);
                Object.assign(state, { page: 1, q: '', level: '', subject: '', type: '', highlightId: data.resource.id });
                searchInput.value = '';
                levelFilter.value = '';
                typeFilter.value = '';
                subjectFilter.value = '';
                loadResources().then(() => $('library').scrollIntoView({ behavior: 'smooth', block: 'start' }));
                return;
            }
            const message = (data && data.message) || 'The upload failed. Please check your connection and try again.';
            if (data && data.errors) markInvalid(data.errors);
            showFeedback(message);
            notify(message, 'error');
        });

        xhr.addEventListener('error', () => {
            setUploading(false);
            showFeedback('Network error. Check that Apache is running and try again.');
        });

        const data = new FormData(form);
        const manualCover = coverFile.files && coverFile.files[0];
        if (!manualCover) {
            data.delete('cover_image');
            if (coverBlob) data.append('cover_image', coverBlob, 'cover.jpg');
        }
        setUploading(true);
        xhr.send(data);
    }

    dropzone.addEventListener('click', event => {
        if (event.target.closest('button')) return;
        fileInput.click();
    });
    $('browseButton').addEventListener('click', () => fileInput.click());
    dropzone.addEventListener('keydown', event => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            fileInput.click();
        }
    });
    fileInput.addEventListener('change', () => displayFile(fileInput.files[0]));
    $('removeFile').addEventListener('click', resetFilePicker);
    levelSelect.addEventListener('change', updateClassOptions);
    form.addEventListener('input', event => event.target.classList.remove('is-invalid'));

    ['dragenter', 'dragover'].forEach(name => dropzone.addEventListener(name, event => {
        event.preventDefault();
        dropzone.classList.add('dragover');
    }));
    ['dragleave', 'drop'].forEach(name => dropzone.addEventListener(name, event => {
        event.preventDefault();
        dropzone.classList.remove('dragover');
    }));
    dropzone.addEventListener('drop', event => {
        const file = event.dataTransfer.files[0];
        if (!file) return;
        const transfer = new DataTransfer();
        transfer.items.add(file);
        fileInput.files = transfer.files;
        displayFile(file);
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (uploading) return;
        clearInvalid();
        showFeedback('');

        if (!fileInput.files.length) {
            dropzone.classList.add('invalid');
            showFeedback('Please choose a resource file first.');
            return;
        }
        if (!form.reportValidity()) return;
        await coverPromise; // wait for the automatic cover to finish
        sendUpload();
    });

    /* ---------- Library list ---------- */
    function cardHtml(r) {
        const ext = esc(r.extension);
        const view = r.can_preview
            ? `<a class="btn btn-sm btn-primary" href="${esc(r.view_url)}" target="_blank" rel="noopener"><i class="fa-regular fa-eye"></i> View</a>` : '';
        const cover = r.cover_url
            ? `<img src="${esc(r.cover_url)}" alt="Cover of ${esc(r.title)}" loading="lazy" onerror="this.closest('.rc-cover').classList.add('no-img');this.remove()">`
            : '';
        return `
        <article class="resource-card${r.id === state.highlightId ? ' just-added' : ''}" data-id="${r.id}">
            <div class="rc-cover${r.cover_url ? '' : ' no-img'}">
                ${cover}
                <div class="rc-icon ext-${ext}"><i class="fa-solid ${fileIcons[r.extension] || 'fa-file'}"></i></div>
                <span class="rc-type">${esc(r.type)}</span>
                <span class="rc-ext ext-${ext}">${ext.toUpperCase()}</span>
            </div>
            <h3 class="rc-title" title="${esc(r.title)}">${esc(r.title)}</h3>
            <p class="rc-author"><i class="fa-regular fa-user"></i>${esc(r.author)}</p>
            <div class="rc-tags"><span>${esc(r.level)}</span><span>${esc(r.class_name)}</span><span>${esc(r.subject)}</span></div>
            <p class="rc-desc${r.description ? '' : ' empty'}">${r.description ? esc(r.description) : 'No description provided.'}</p>
            <div class="rc-meta">
                <span><i class="fa-regular fa-file"></i> ${ext.toUpperCase()} · ${esc(r.size_label)}</span>
                <span><i class="fa-regular fa-calendar"></i> ${esc(formatDate(r.upload_date))}</span>
            </div>
            <div class="rc-actions">
                ${view}
                <a class="btn btn-sm ${r.can_preview ? 'btn-outline-primary' : 'btn-primary'}" href="${esc(r.download_url)}"><i class="fa-solid fa-download"></i> Download</a>
                <button type="button" class="icon-button rc-delete" data-id="${r.id}" data-title="${esc(r.title)}" aria-label="Delete ${esc(r.title)}"><i class="fa-regular fa-trash-can"></i></button>
            </div>
        </article>`;
    }

    function skeletonHtml() {
        return Array.from({ length: 6 }, () => '<div class="resource-card skeleton"><span></span><span></span><span></span><span></span></div>').join('');
    }

    function filtersActive() {
        return Boolean(state.q || state.level || state.subject || state.type);
    }

    function showState({ icon, title, text, action, actionLabel, actionIcon }) {
        $('stateIcon').innerHTML = `<i class="fa-solid ${icon}"></i>`;
        $('stateTitle').textContent = title;
        $('stateText').textContent = text;
        const button = $('stateAction');
        button.dataset.action = action;
        button.querySelector('span').textContent = actionLabel;
        button.querySelector('i').className = `fa-solid ${actionIcon}`;
        emptyState.hidden = false;
    }

    function fillSubjects(subjects) {
        const current = state.subject;
        subjectFilter.innerHTML = '<option value="">All subjects</option>';
        subjects.forEach(name => subjectFilter.add(new Option(name, name)));
        if (current && !subjects.includes(current)) state.subject = '';
        subjectFilter.value = state.subject;
    }

    function renderPager(page, pages) {
        if (pages <= 1) {
            pager.hidden = true;
            pager.innerHTML = '';
            return;
        }
        const button = (label, target, { active = false, disabled = false, aria = '' } = {}) =>
            `<button type="button" class="pager-btn${active ? ' active' : ''}" data-page="${target}"${disabled ? ' disabled' : ''}${aria ? ` aria-label="${aria}"` : ''}${active ? ' aria-current="page"' : ''}>${label}</button>`;
        let start = Math.max(1, page - 2);
        const end = Math.min(pages, start + 4);
        start = Math.max(1, end - 4);
        let html = button('<i class="fa-solid fa-chevron-left"></i>', page - 1, { disabled: page === 1, aria: 'Previous page' });
        for (let p = start; p <= end; p++) html += button(p, p, { active: p === page });
        html += button('<i class="fa-solid fa-chevron-right"></i>', page + 1, { disabled: page === pages, aria: 'Next page' });
        pager.innerHTML = html;
        pager.hidden = false;
    }

    async function loadResources() {
        const ticket = ++requestCounter;
        emptyState.hidden = true;
        grid.innerHTML = skeletonHtml();
        grid.setAttribute('aria-busy', 'true');

        const params = new URLSearchParams({ page: state.page, q: state.q, level: state.level, subject: state.subject, type: state.type });
        try {
            const response = await fetch(`api/resources.php?${params}`, { headers: { Accept: 'application/json' } });
            let data = null;
            try { data = await response.json(); } catch (e) { /* ignore */ }
            if (ticket !== requestCounter) return; // a newer request replaced this one
            if (!response.ok || !data || !data.success) {
                throw new Error((data && data.message) || 'The library could not be loaded.');
            }

            state.page = data.page;
            $('resourceCount').textContent = data.stats.total;
            $('storageUsed').textContent = data.stats.storage_label;
            $('subjectCount').textContent = data.stats.subjects;
            $('visibleCount').textContent = data.total;
            fillSubjects(data.subjects);

            grid.innerHTML = data.items.map(cardHtml).join('');
            renderPager(data.page, data.pages);

            if (data.items.length === 0) {
                if (filtersActive()) {
                    showState({ icon: 'fa-magnifying-glass', title: 'No matching resources', text: 'Try a different keyword or clear the filters to see everything in the library.', action: 'clear', actionLabel: 'Clear filters', actionIcon: 'fa-rotate-left' });
                } else {
                    showState({ icon: 'fa-book-open-reader', title: 'Your library is empty', text: 'Upload your first resource and it will appear here.', action: 'add', actionLabel: 'Add a resource', actionIcon: 'fa-plus' });
                }
            }
            const added = grid.querySelector('.just-added');
            if (added) setTimeout(() => added.classList.remove('just-added'), 3500);
            state.highlightId = null;
        } catch (error) {
            if (ticket !== requestCounter) return;
            grid.innerHTML = '';
            pager.hidden = true;
            showState({ icon: 'fa-triangle-exclamation', title: 'Could not load the library', text: error.message, action: 'retry', actionLabel: 'Try again', actionIcon: 'fa-rotate-right' });
        } finally {
            if (ticket === requestCounter) grid.removeAttribute('aria-busy');
        }
    }

    $('stateAction').addEventListener('click', event => {
        const action = event.currentTarget.dataset.action;
        if (action === 'add') {
            $('upload').scrollIntoView({ behavior: 'smooth', block: 'start' });
            $('title').focus({ preventScroll: true });
        } else if (action === 'clear') {
            Object.assign(state, { page: 1, q: '', level: '', subject: '', type: '' });
            searchInput.value = levelFilter.value = subjectFilter.value = typeFilter.value = '';
            loadResources();
        } else {
            loadResources();
        }
    });

    let searchTimer;
    searchInput.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            state.q = searchInput.value.trim();
            state.page = 1;
            loadResources();
        }, 300);
    });
    [[levelFilter, 'level'], [subjectFilter, 'subject'], [typeFilter, 'type']].forEach(([element, key]) => {
        element.addEventListener('change', () => {
            state[key] = element.value;
            state.page = 1;
            loadResources();
        });
    });

    pager.addEventListener('click', event => {
        const target = event.target.closest('.pager-btn');
        if (!target || target.disabled) return;
        state.page = Number(target.dataset.page);
        loadResources().then(() => $('library').scrollIntoView({ behavior: 'smooth', block: 'start' }));
    });

    /* ---------- Delete ---------- */
    const deleteModalEl = $('deleteModal');
    const deleteModal = bootstrap.Modal.getOrCreateInstance(deleteModalEl);

    grid.addEventListener('click', event => {
        const button = event.target.closest('.rc-delete');
        if (!button) return;
        pendingDelete = Number(button.dataset.id);
        $('deleteTitle').textContent = button.dataset.title;
        deleteModal.show();
    });

    $('confirmDelete').addEventListener('click', async event => {
        if (!pendingDelete) return;
        const confirmButton = event.currentTarget;
        confirmButton.disabled = true;
        try {
            const body = new FormData();
            body.append('id', pendingDelete);
            const response = await fetch('api/delete.php', { method: 'POST', body, headers: { 'X-CSRF-Token': csrfToken, Accept: 'application/json' } });
            const data = await response.json().catch(() => null);
            if (!response.ok || !data || !data.success) throw new Error((data && data.message) || 'The resource could not be deleted.');
            deleteModal.hide();
            notify(data.message);
            if (grid.querySelectorAll('.resource-card').length === 1 && state.page > 1) state.page -= 1;
            loadResources();
        } catch (error) {
            deleteModal.hide();
            notify(error.message, 'error');
        } finally {
            confirmButton.disabled = false;
            pendingDelete = null;
        }
    });

    /* ---------- Navigation ---------- */
    const sidebar = $('sidebar');
    $('menuToggle').addEventListener('click', () => sidebar.classList.toggle('open'));
    sidebar.querySelectorAll('.nav-link').forEach(link => link.addEventListener('click', () => {
        sidebar.classList.remove('open');
        sidebar.querySelectorAll('.nav-link').forEach(item => item.classList.toggle('active', item === link));
    }));

    updateClassOptions();
    loadResources();
})();
