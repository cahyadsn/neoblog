<div class="admin-page-header">
    <div>
        <h1>Media Library &amp; Image Optimizer</h1>
        <p class="text-muted">Unggah gambar (JPEG, PNG, WebP). Otomatis dikonversi ke format WebP terkompresi tanpa metadata EXIF.</p>
    </div>
</div>

<!-- Dropzone Upload -->
<div id="mediaDropzone" class="media-dropzone" role="button" tabindex="0" aria-label="Area unggah gambar">
    <div class="media-dropzone-content">
        <span class="media-dropzone-icon">🖼️</span>
        <p><strong>Tarik &amp; lepaskan gambar ke sini</strong> atau klik untuk memilih berkas</p>
        <p class="text-muted text-sm">Maksimal 10MB per berkas (JPEG, PNG, WebP)</p>
    </div>
    <input type="file" id="mediaFileInput" accept="image/jpeg,image/png,image/webp" multiple hidden>
</div>

<!-- Progress Bar Container -->
<div id="mediaUploadProgress" class="media-upload-progress" hidden>
    <div class="media-progress-bar-bg">
        <div id="mediaProgressBar" class="media-progress-bar-fill" style="width: 0%;"></div>
    </div>
    <span id="mediaProgressText" class="text-sm text-muted">Mengunggah...</span>
</div>

<div id="mediaStatusAlert" class="alert" hidden></div>

<!-- Media Grid -->
<div id="mediaGrid" class="media-grid">
    <?php if (empty($mediaList)): ?>
        <div id="mediaEmptyState" class="media-empty-state">
            <p>Belum ada berkas media yang diunggah.</p>
        </div>
    <?php else: ?>
        <?php foreach ($mediaList as $item): ?>
            <?php
            $thumbFile = basename((string)$item['filename']);
            $url = '/uploads/' . $item['filename'];
            $thumbUrl = '/uploads/thumbs/' . $thumbFile;
            $sizeKb = round(((int)$item['file_size']) / 1024, 1);
            ?>
            <div class="media-card" data-media-id="<?= (int)$item['id'] ?>">
                <div class="media-card-thumb">
                    <img src="<?= Sanitizer::clean($thumbUrl) ?>" alt="<?= Sanitizer::clean($item['original_name']) ?>" loading="lazy">
                </div>
                <div class="media-card-body">
                    <div class="media-card-title" title="<?= Sanitizer::clean($item['original_name']) ?>">
                        <?= Sanitizer::clean($item['original_name']) ?>
                    </div>
                    <div class="media-card-meta">
                        <span><?= (int)($item['width'] ?? 0) ?>&times;<?= (int)($item['height'] ?? 0) ?> px</span>
                        <span>&bull;</span>
                        <span><?= $sizeKb ?> KB</span>
                    </div>
                    <div class="media-card-actions">
                        <button type="button" class="btn btn-secondary btn-sm copy-md-btn" data-url="<?= Sanitizer::clean($url) ?>" data-alt="<?= Sanitizer::clean($item['original_name']) ?>">
                            Salin Markdown
                        </button>
                        <button type="button" class="btn btn-danger btn-sm delete-media-btn" data-id="<?= (int)$item['id'] ?>">
                            Hapus
                        </button>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<script src="/assets/js/admin-media.js"></script>
