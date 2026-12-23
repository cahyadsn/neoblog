<?php
/**
 * File-Based Static Cache Layer (Zero-Overhead Native PHP)
 * Menyimpan output HTML halaman publik ke storage/cache/pages/{sha1}.html
 */
class Cache {
    private static ?string $cacheDir = null;
    public const DEFAULT_TTL = 3600; // 1 jam

    public static function getCacheDir(): string {
        if (self::$cacheDir !== null) {
            return self::$cacheDir;
        }
        $base = defined('ROOT_PATH') ? ROOT_PATH : dirname(__DIR__, 2);
        return $base . '/storage/cache/pages';
    }

    public static function setCacheDir(string $dir): void {
        self::$cacheDir = rtrim($dir, '/\\');
    }

    public static function resetCacheDir(): void {
        self::$cacheDir = null;
    }

    public static function getFilePath(string $key): string {
        $normalized = '/' . ltrim(rtrim($key, '/'), '/');
        if ($normalized === '//') {
            $normalized = '/';
        }
        return self::getCacheDir() . '/' . sha1($normalized) . '.html';
    }

    /**
     * Memeriksa apakah request saat ini boleh di-cache.
     */
    public static function isCacheableRequest(string $method = 'GET', string $path = '/'): bool {
        if (strtoupper($method) !== 'GET') {
            return false;
        }
        // Jangan cache rute admin, auth, atau api
        if (
            str_starts_with($path, '/admin') ||
            str_starts_with($path, '/login') ||
            str_starts_with($path, '/logout') ||
            str_starts_with($path, '/auth') ||
            str_starts_with($path, '/api')
        ) {
            return false;
        }
        // Jangan cache jika pengguna sedang login (admin/editor/author)
        if (!empty($_SESSION['user']) || !empty($_SESSION['user_id'])) {
            return false;
        }
        return true;
    }

    /**
     * Mengambil konten cache jika masih valid (belum kedaluwarsa), atau null jika MISS.
     */
    public static function get(string $key, int $ttl = self::DEFAULT_TTL): ?string {
        $path = self::getFilePath($key);
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        $mtime = @filemtime($path);
        if ($mtime === false || (time() - $mtime) > $ttl) {
            @unlink($path);
            return null;
        }

        $content = @file_get_contents($path);
        return $content !== false ? $content : null;
    }

    /**
     * Melayani halaman langsung dari cache jika tersedia.
     */
    public static function serveIfCached(string $key, int $ttl = self::DEFAULT_TTL): bool {
        $content = self::get($key, $ttl);
        if ($content === null) {
            return false;
        }

        if (!headers_sent()) {
            header('X-NeoBlog-Cache: HIT');
        }
        echo $content;
        return true;
    }

    /**
     * Menyimpan output HTML ke berkas cache.
     */
    public static function saveCache(string $key, string $htmlContent): bool {
        $dir = self::getCacheDir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            return false;
        }

        $path = self::getFilePath($key);
        $stamp = "\n<!-- Cached at " . date('Y-m-d H:i:s') . " -->";
        return @file_put_contents($path, $htmlContent . $stamp, LOCK_EX) !== false;
    }

    /**
     * Menghapus cache satu key tertentu.
     */
    public static function invalidate(string $key): bool {
        $path = self::getFilePath($key);
        if (is_file($path)) {
            return @unlink($path);
        }
        return true;
    }

    /**
     * Menghapus cache halaman artikel dan beranda.
     */
    public static function invalidatePost(string $slug): void {
        self::invalidate('/');
        if ($slug !== '') {
            self::invalidate('/post/' . $slug);
        }
    }

    /**
     * Menghapus seluruh berkas cache HTML di storage/cache/pages/.
     * Mengembalikan jumlah berkas yang dihapus.
     */
    public static function flushAll(): int {
        $dir = self::getCacheDir();
        if (!is_dir($dir)) {
            return 0;
        }

        $files = glob($dir . '/*.html') ?: [];
        $count = 0;
        foreach ($files as $file) {
            if (is_file($file) && @unlink($file)) {
                $count++;
            }
        }
        return $count;
    }
}
