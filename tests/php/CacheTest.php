<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../src/Utils/Cache.php';

/** @var TestRunner $runner */

$makeTempCacheDir = function (): string {
    $dir = sys_get_temp_dir() . '/neoblog_cache_test_' . bin2hex(random_bytes(4));
    mkdir($dir, 0755, true);
    return $dir;
};

$runner->test('Cache: menyimpan (saveCache), mengambil (get/HIT), dan menghapus (invalidate)', function () use ($makeTempCacheDir, $runner) {
    $dir = $makeTempCacheDir();
    Cache::setCacheDir($dir);

    $runner->assertEqual(null, Cache::get('/post/test-cache'), 'Awalnya cache harus MISS (null)');

    $saved = Cache::saveCache('/post/test-cache', '<h1>Artikel Cached</h1>');
    $runner->assertTrue($saved, 'saveCache harus berhasil menulis berkas');

    $hit = Cache::get('/post/test-cache');
    $runner->assertTrue($hit !== null && str_contains($hit, '<h1>Artikel Cached</h1>'), 'Cache::get harus mengembalikan konten tersimpan');
    $runner->assertTrue(str_contains($hit, '<!-- Cached at'), 'Cache harus menyertakan komentar penanda waktu');

    Cache::invalidate('/post/test-cache');
    $runner->assertEqual(null, Cache::get('/post/test-cache'), 'Setelah invalidate, cache harus MISS');

    Cache::resetCacheDir();
    @rmdir($dir);
});

$runner->test('Cache: invalidatePost menghapus cache artikel dan beranda', function () use ($makeTempCacheDir, $runner) {
    $dir = $makeTempCacheDir();
    Cache::setCacheDir($dir);

    Cache::saveCache('/', '<h1>Beranda</h1>');
    Cache::saveCache('/post/artikel-a', '<h1>Artikel A</h1>');
    Cache::saveCache('/post/artikel-b', '<h1>Artikel B</h1>');

    Cache::invalidatePost('artikel-a');

    $runner->assertEqual(null, Cache::get('/'), 'Cache beranda harus terhapus');
    $runner->assertEqual(null, Cache::get('/post/artikel-a'), 'Cache artikel-a harus terhapus');
    $runner->assertTrue(Cache::get('/post/artikel-b') !== null, 'Cache artikel-b tidak boleh ikut terhapus');

    $deleted = Cache::flushAll();
    $runner->assertEqual(1, $deleted, 'flushAll harus menghapus 1 berkas tersisa');

    Cache::resetCacheDir();
    @rmdir($dir);
});

$runner->test('Cache: isCacheableRequest menolak admin, api, POST, dan sesi login', function () use ($runner) {
    $prevUser = $_SESSION['user'] ?? null;
    unset($_SESSION['user']);

    $runner->assertTrue(Cache::isCacheableRequest('GET', '/'), 'GET / harus cacheable untuk guest');
    $runner->assertTrue(Cache::isCacheableRequest('GET', '/post/hello'), 'GET /post/hello harus cacheable');
    $runner->assertFalse(Cache::isCacheableRequest('POST', '/'), 'POST tidak boleh di-cache');
    $runner->assertFalse(Cache::isCacheableRequest('GET', '/admin'), '/admin tidak boleh di-cache');
    $runner->assertFalse(Cache::isCacheableRequest('GET', '/api/search'), '/api/* tidak boleh di-cache');

    $_SESSION['user'] = ['id' => 1, 'role' => 'admin'];
    $runner->assertFalse(Cache::isCacheableRequest('GET', '/'), 'Pengguna login tidak boleh menerima cache publik');

    if ($prevUser !== null) {
        $_SESSION['user'] = $prevUser;
    } else {
        unset($_SESSION['user']);
    }
});

$runner->test('Cache: menghormati TTL kedaluwarsa', function () use ($makeTempCacheDir, $runner) {
    $dir = $makeTempCacheDir();
    Cache::setCacheDir($dir);

    Cache::saveCache('/post/ttl-test', '<p>Konten TTL</p>');
    $path = Cache::getFilePath('/post/ttl-test');
    // Simulasikan file berumur 2 jam yang lalu
    touch($path, time() - 7200);

    $runner->assertEqual(null, Cache::get('/post/ttl-test', 3600), 'Cache kedaluwarsa harus mengembalikan null');

    Cache::resetCacheDir();
    @rmdir($dir);
});
