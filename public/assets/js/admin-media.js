/**
 * Admin Media Library (Vanilla JS ES6+)
 * Drag-and-drop multi-file upload, WebP progress, Copy Markdown Link, Delete
 */
(function () {
    'use strict';

    function getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function showStatus(message, isError = false) {
        const alertBox = document.getElementById('mediaStatusAlert');
        if (!alertBox) return;
        alertBox.textContent = message;
        alertBox.className = 'alert ' + (isError ? 'alert-danger' : 'alert-success');
        alertBox.hidden = false;
        setTimeout(() => {
            alertBox.hidden = true;
        }, 4000);
    }

    function escapeHtmlText(str) {
        if (typeof window.escapeHtml === 'function') {
            return window.escapeHtml(str);
        }
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function createMediaCard(item) {
        const card = document.createElement('div');
        card.className = 'media-card';
        card.setAttribute('data-media-id', item.id);
        const sizeKb = (item.file_size / 1024).toFixed(1);

        card.innerHTML = `
            <div class="media-card-thumb">
                <img src="${escapeHtmlText(item.thumb_url)}" alt="${escapeHtmlText(item.original_name)}" loading="lazy">
            </div>
            <div class="media-card-body">
                <div class="media-card-title" title="${escapeHtmlText(item.original_name)}">
                    ${escapeHtmlText(item.original_name)}
                </div>
                <div class="media-card-meta">
                    <span>${item.width || 0}&times;${item.height || 0} px</span>
                    <span>&bull;</span>
                    <span>${sizeKb} KB</span>
                </div>
                <div class="media-card-actions">
                    <button type="button" class="btn btn-secondary btn-sm copy-md-btn" data-url="${escapeHtmlText(item.url)}" data-alt="${escapeHtmlText(item.original_name)}">
                        Salin Markdown
                    </button>
                    <button type="button" class="btn btn-danger btn-sm delete-media-btn" data-id="${item.id}">
                        Hapus
                    </button>
                </div>
            </div>
        `;
        return card;
    }

    async function uploadFiles(files) {
        if (!files || files.length === 0) return;

        const progressWrap = document.getElementById('mediaUploadProgress');
        const progressBar = document.getElementById('mediaProgressBar');
        const progressText = document.getElementById('mediaProgressText');
        const grid = document.getElementById('mediaGrid');
        const emptyState = document.getElementById('mediaEmptyState');

        if (progressWrap) progressWrap.hidden = false;

        let successCount = 0;
        let failCount = 0;

        for (let i = 0; i < files.length; i++) {
            const file = files[i];
            if (progressText) {
                progressText.textContent = `Mengunggah & mengonversi (${i + 1}/${files.length}): ${file.name}...`;
            }
            if (progressBar) {
                progressBar.style.width = Math.round(((i) / files.length) * 100) + '%';
            }

            const formData = new FormData();
            formData.append('file', file);
            formData.append('csrf_token', getCsrfToken());

            try {
                const res = await fetch('/admin/media/upload', {
                    method: 'POST',
                    headers: { 'X-CSRF-Token': getCsrfToken() },
                    body: formData
                });
                const json = await res.json();
                if (res.ok && json.success && json.data) {
                    successCount++;
                    if (emptyState) emptyState.remove();
                    if (grid) {
                        grid.prepend(createMediaCard(json.data));
                    }
                } else {
                    failCount++;
                    showStatus(json.error || `Gagal mengunggah ${file.name}`, true);
                }
            } catch (err) {
                failCount++;
                showStatus(`Kesalahan jaringan saat mengunggah ${file.name}`, true);
            }
        }

        if (progressBar) progressBar.style.width = '100%';
        setTimeout(() => {
            if (progressWrap) progressWrap.hidden = true;
            if (progressBar) progressBar.style.width = '0%';
        }, 600);

        if (successCount > 0 && failCount === 0) {
            showStatus(`${successCount} gambar berhasil diunggah dan dikonversi ke WebP.`);
        }
    }

    function initMediaLibrary() {
        const dropzone = document.getElementById('mediaDropzone');
        const fileInput = document.getElementById('mediaFileInput');
        const grid = document.getElementById('mediaGrid');

        if (!dropzone || !fileInput) return;

        dropzone.addEventListener('click', () => fileInput.click());
        dropzone.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                fileInput.click();
            }
        });

        fileInput.addEventListener('change', () => {
            uploadFiles(fileInput.files);
            fileInput.value = '';
        });

        ['dragenter', 'dragover'].forEach((evt) => {
            dropzone.addEventListener(evt, (e) => {
                e.preventDefault();
                dropzone.classList.add('is-dragover');
            });
        });

        ['dragleave', 'drop'].forEach((evt) => {
            dropzone.addEventListener(evt, (e) => {
                e.preventDefault();
                dropzone.classList.remove('is-dragover');
            });
        });

        dropzone.addEventListener('drop', (e) => {
            if (e.dataTransfer && e.dataTransfer.files) {
                uploadFiles(e.dataTransfer.files);
            }
        });

        if (grid) {
            grid.addEventListener('click', async (e) => {
                const copyBtn = e.target.closest('.copy-md-btn');
                if (copyBtn) {
                    const url = copyBtn.getAttribute('data-url');
                    const alt = copyBtn.getAttribute('data-alt') || 'image';
                    const md = `![${alt}](${url})`;
                    try {
                        await navigator.clipboard.writeText(md);
                        showStatus('Tag Markdown berhasil disalin ke clipboard!');
                    } catch (err) {
                        showStatus('Gagal menyalin ke clipboard.', true);
                    }
                    return;
                }

                const delBtn = e.target.closest('.delete-media-btn');
                if (delBtn) {
                    const id = delBtn.getAttribute('data-id');
                    if (!id || !confirm('Hapus berkas media ini secara permanen?')) return;

                    try {
                        const res = await fetch(`/admin/media/${encodeURIComponent(id)}/delete`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-Token': getCsrfToken()
                            },
                            body: JSON.stringify({ csrf_token: getCsrfToken() })
                        });
                        const json = await res.json();
                        if (res.ok && json.success) {
                            const card = delBtn.closest('.media-card');
                            if (card) card.remove();
                            showStatus('Media berhasil dihapus.');
                        } else {
                            showStatus(json.error || 'Gagal menghapus media.', true);
                        }
                    } catch (err) {
                        showStatus('Kesalahan jaringan saat menghapus media.', true);
                    }
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initMediaLibrary);
    } else {
        initMediaLibrary();
    }
})();
