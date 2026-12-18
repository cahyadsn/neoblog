<?php
/**
 * ImageOptimizer Native (PHP GD + finfo)
 * Memvalidasi magic bytes, menghapus metadata EXIF, mengonversi ke WebP, dan membuat thumbnail responsif.
 */
class ImageOptimizer {
    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    public const MAX_FILE_SIZE = 10485760; // 10 MB

    /**
     * Validasi MIME type menggunakan magic bytes (finfo_file)
     */
    public static function validateMime(string $filePath): ?string {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return null;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($filePath);
        if ($mime === false || !in_array($mime, self::ALLOWED_MIMES, true)) {
            return null;
        }

        // Verifikasi tambahan dengan getimagesize agar payload non-gambar (seperti PHP terselubung) ditolak
        $info = @getimagesize($filePath);
        if ($info === false || empty($info[0]) || empty($info[1])) {
            return null;
        }

        return $mime;
    }

    /**
     * Memuat resource GdImage dari file sumber yang valid
     */
    public static function createImageResource(string $sourcePath, string $mime): ?GdImage {
        return match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($sourcePath) ?: null,
            'image/png'  => @imagecreatefrompng($sourcePath) ?: null,
            'image/webp' => @imagecreatefromwebp($sourcePath) ?: null,
            default      => null,
        };
    }

    /**
     * Mengonversi gambar ke format WebP, otomatis menghapus metadata EXIF karena re-encoding GD.
     * Mengembalikan array ['width' => int, 'height' => int, 'size' => int] atau null jika gagal.
     */
    public static function convertToWebp(string $sourcePath, string $destinationPath, int $quality = 82, ?int $maxWidth = null): ?array {
        $mime = self::validateMime($sourcePath);
        if ($mime === null) {
            return null;
        }

        $srcImage = self::createImageResource($sourcePath, $mime);
        if ($srcImage === null) {
            return null;
        }

        $origWidth = imagesx($srcImage);
        $origHeight = imagesy($srcImage);
        if ($origWidth <= 0 || $origHeight <= 0) {
            imagedestroy($srcImage);
            return null;
        }

        $targetWidth = $origWidth;
        $targetHeight = $origHeight;

        if ($maxWidth !== null && $origWidth > $maxWidth) {
            $targetWidth = $maxWidth;
            $targetHeight = (int)round(($origHeight / $origWidth) * $maxWidth);
        }

        $destDir = dirname($destinationPath);
        if (!is_dir($destDir) && !mkdir($destDir, 0755, true)) {
            imagedestroy($srcImage);
            return null;
        }

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($canvas === false) {
            imagedestroy($srcImage);
            return null;
        }

        // Pertahankan transparansi untuk PNG/WebP
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $transparent);

        imagecopyresampled(
            $canvas,
            $srcImage,
            0, 0, 0, 0,
            $targetWidth, $targetHeight,
            $origWidth, $origHeight
        );

        $saved = @imagewebp($canvas, $destinationPath, max(1, min(100, $quality)));
        imagedestroy($srcImage);
        imagedestroy($canvas);

        if (!$saved || !is_file($destinationPath)) {
            return null;
        }

        return [
            'width'  => $targetWidth,
            'height' => $targetHeight,
            'size'   => (int)filesize($destinationPath),
        ];
    }

    /**
     * Menghasilkan thumbnail WebP berukuran lebar maksimal (default 320px)
     */
    public static function createThumbnail(string $sourcePath, string $thumbPath, int $maxWidth = 320, int $quality = 78): ?array {
        return self::convertToWebp($sourcePath, $thumbPath, $quality, $maxWidth);
    }

    /**
     * Menghasilkan nama file acak yang aman (non-executable hash)
     */
    public static function generateSafeFilename(): string {
        return bin2hex(random_bytes(16)) . '.webp';
    }
}
