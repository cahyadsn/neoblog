<?php
require_once __DIR__ . '/../Utils/Auth.php';
require_once __DIR__ . '/../Utils/Response.php';
require_once __DIR__ . '/../Utils/CSRF.php';
require_once __DIR__ . '/../Utils/Sanitizer.php';
require_once __DIR__ . '/../Utils/ImageOptimizer.php';
require_once __DIR__ . '/../Models/Media.php';

/**
 * AdminMediaController untuk Media Library & Image Optimizer
 */
class AdminMediaController {
    private function getUploadsBasePath(): string {
        return defined('PUBLIC_PATH') ? PUBLIC_PATH . '/uploads' : __DIR__ . '/../../public/uploads';
    }

    public function index(): void {
        $currentUser = Auth::requireAdminOrEditor();
        if (!$currentUser) {
            return;
        }

        $mediaList = [];
        $flashError = null;
        try {
            $mediaList = Media::getAll(60, 0);
        } catch (Throwable $e) {
            $flashError = 'Gagal memuat daftar media: ' . $e->getMessage();
        }

        Response::render('admin/media/index', [
            'pageTitle'   => 'Media Library - NeoBlog CMS',
            'activeNav'   => 'media',
            'currentUser' => $currentUser,
            'mediaList'   => $mediaList,
            'flashError'  => $flashError,
        ], 'layouts/admin');
    }

    public function upload(): void {
        $currentUser = Auth::requireAdminOrEditor();
        if (!$currentUser) {
            return;
        }

        if (!CSRF::validateRequest()) {
            Response::json(['success' => false, 'error' => 'Token CSRF tidak valid.'], 403);
            return;
        }

        if (empty($_FILES['file']) || !is_array($_FILES['file']) || ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::json(['success' => false, 'error' => 'Berkas tidak ditemukan atau gagal diunggah.'], 400);
            return;
        }

        $file = $_FILES['file'];
        $tmpPath = (string)($file['tmp_name'] ?? '');
        $origName = Sanitizer::clean(basename((string)($file['name'] ?? 'image')));
        $origSize = (int)($file['size'] ?? 0);

        if ($origSize <= 0 || $origSize > ImageOptimizer::MAX_FILE_SIZE) {
            Response::json(['success' => false, 'error' => 'Ukuran berkas melebihi batas maksimum 10MB atau kosong.'], 400);
            return;
        }

        $mime = ImageOptimizer::validateMime($tmpPath);
        if ($mime === null) {
            Response::json(['success' => false, 'error' => 'Format berkas ditolak. Hanya JPEG, PNG, dan WebP yang sah yang diizinkan.'], 400);
            return;
        }

        $yearMonth = date('Y/m');
        $safeFilename = ImageOptimizer::generateSafeFilename();
        $relativePath = $yearMonth . '/' . $safeFilename;

        $baseUploads = $this->getUploadsBasePath();
        $destPath = $baseUploads . '/' . $relativePath;
        $thumbPath = $baseUploads . '/thumbs/' . $safeFilename;

        $result = ImageOptimizer::convertToWebp($tmpPath, $destPath, 82);
        if ($result === null) {
            Response::json(['success' => false, 'error' => 'Gagal mengonversi gambar ke WebP.'], 500);
            return;
        }

        // Buat thumbnail 320px
        ImageOptimizer::createThumbnail($destPath, $thumbPath, 320, 78);

        try {
            $id = Media::create([
                'user_id'       => (int)$currentUser['id'],
                'filename'      => $relativePath,
                'original_name' => $origName,
                'mime_type'     => 'image/webp',
                'file_size'     => $result['size'],
                'width'         => $result['width'],
                'height'        => $result['height'],
            ]);

            Response::json([
                'success' => true,
                'data'    => [
                    'id'            => $id,
                    'filename'      => $relativePath,
                    'url'           => '/uploads/' . $relativePath,
                    'thumb_url'     => '/uploads/thumbs/' . $safeFilename,
                    'original_name' => $origName,
                    'file_size'     => $result['size'],
                    'width'         => $result['width'],
                    'height'        => $result['height'],
                ],
            ], 201);
        } catch (Throwable $e) {
            @unlink($destPath);
            @unlink($thumbPath);
            Response::json(['success' => false, 'error' => 'Gagal menyimpan metadata media ke database.'], 500);
        }
    }

    public function delete(int $id = 0): void {
        $currentUser = Auth::requireAdminOrEditor();
        if (!$currentUser) {
            return;
        }

        if (!CSRF::validateRequest()) {
            Response::json(['success' => false, 'error' => 'Token CSRF tidak valid.'], 403);
            return;
        }

        if ($id <= 0) {
            $id = (int)($_POST['id'] ?? 0);
        }

        if ($id <= 0) {
            Response::json(['success' => false, 'error' => 'ID media tidak valid.'], 400);
            return;
        }

        $media = Media::findById($id);
        if (!$media) {
            Response::json(['success' => false, 'error' => 'Media tidak ditemukan.'], 404);
            return;
        }

        $baseUploads = $this->getUploadsBasePath();
        $filePath = $baseUploads . '/' . $media['filename'];
        $thumbPath = $baseUploads . '/thumbs/' . basename($media['filename']);

        if (is_file($filePath)) {
            @unlink($filePath);
        }
        if (is_file($thumbPath)) {
            @unlink($thumbPath);
        }

        Media::delete($id);
        Response::json(['success' => true, 'message' => 'Media berhasil dihapus.']);
    }
}
