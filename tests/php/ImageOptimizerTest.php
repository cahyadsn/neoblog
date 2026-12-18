<?php
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/helpers/FakePDO.php';
require_once __DIR__ . '/../../src/Utils/ImageOptimizer.php';
require_once __DIR__ . '/../../src/Models/Media.php';

/** @var TestRunner $runner */

$runner->test('ImageOptimizer::validateMime menolak berkas PHP berbahaya dengan ekstensi palsu .jpg', function () use ($runner) {
    $tmpFile = sys_get_temp_dir() . '/fake_shell_' . bin2hex(random_bytes(4)) . '.jpg';
    file_put_contents($tmpFile, "<?php system(\$_GET['cmd']); ?>");

    $mime = ImageOptimizer::validateMime($tmpFile);
    @unlink($tmpFile);

    $runner->assertEqual(null, $mime, 'Payload PHP terselubung harus ditolak');
});

$runner->test('ImageOptimizer::convertToWebp mengonversi PNG ke WebP dan menghasilkan thumbnail 320px', function () use ($runner) {
    $srcPng = sys_get_temp_dir() . '/test_src_' . bin2hex(random_bytes(4)) . '.png';
    $destWebp = sys_get_temp_dir() . '/test_dest_' . bin2hex(random_bytes(4)) . '.webp';
    $thumbWebp = sys_get_temp_dir() . '/test_thumb_' . bin2hex(random_bytes(4)) . '.webp';

    // Buat gambar PNG 800x600 menggunakan GD
    $img = imagecreatetruecolor(800, 600);
    $blue = imagecolorallocate($img, 37, 99, 235);
    imagefilledrectangle($img, 0, 0, 800, 600, $blue);
    imagepng($img, $srcPng);
    imagedestroy($img);

    $mime = ImageOptimizer::validateMime($srcPng);
    $runner->assertEqual('image/png', $mime, 'PNG valid harus terdeteksi sebagai image/png');

    $res = ImageOptimizer::convertToWebp($srcPng, $destWebp, 82);
    $runner->assertTrue(is_array($res), 'Konversi ke WebP harus mengembalikan array metadata');
    $runner->assertEqual(800, $res['width']);
    $runner->assertEqual(600, $res['height']);
    $runner->assertTrue(is_file($destWebp), 'File WebP hasil konversi harus ada');

    $thumbRes = ImageOptimizer::createThumbnail($destWebp, $thumbWebp, 320, 78);
    $runner->assertTrue(is_array($thumbRes), 'Pembuatan thumbnail harus berhasil');
    $runner->assertEqual(320, $thumbRes['width'], 'Lebar thumbnail harus 320px');
    $runner->assertEqual(240, $thumbRes['height'], 'Tinggi thumbnail harus proporsional 240px');

    @unlink($srcPng);
    @unlink($destWebp);
    @unlink($thumbWebp);
});

$runner->test('ImageOptimizer::generateSafeFilename menghasilkan nama file acak berakhiran .webp', function () use ($runner) {
    $name1 = ImageOptimizer::generateSafeFilename();
    $name2 = ImageOptimizer::generateSafeFilename();

    $runner->assertTrue(str_ends_with($name1, '.webp'), 'Nama file harus berakhiran .webp');
    $runner->assertTrue($name1 !== $name2, 'Nama file acak harus unik');
    $runner->assertEqual(37, strlen($name1), 'Panjang 32 hex + 5 (.webp) = 37 karakter');
});

$runner->test('Media model dapat menyimpan dan mengambil daftar media melalui FakePDO', function () use ($runner) {
    $fake = new FakePDO();
    $mediaStore = [];
    $nextId = 1;

    $fake->setResponder(function (string $sql, array $params) use (&$mediaStore, &$nextId): array {
        if (stripos($sql, 'INSERT INTO media') !== false) {
            $id = $nextId++;
            $mediaStore[$id] = [
                'id'            => $id,
                'user_id'       => $params[':user_id'],
                'filename'      => $params[':filename'],
                'original_name' => $params[':original_name'],
                'mime_type'     => $params[':mime_type'],
                'file_size'     => $params[':file_size'],
                'width'         => $params[':width'],
                'height'        => $params[':height'],
                'created_at'    => date('Y-m-d H:i:s'),
            ];
            return ['rows' => [], 'rowCount' => 1, 'lastInsertId' => (string)$id];
        }

        if (stripos($sql, 'SELECT m.*') !== false) {
            return ['rows' => array_values($mediaStore), 'rowCount' => count($mediaStore)];
        }

        return ['rows' => [], 'rowCount' => 0];
    });

    Database::setCustomConnection($fake);

    $id = Media::create([
        'user_id'       => 1,
        'filename'      => '2026/12/sample.webp',
        'original_name' => 'sample.png',
        'mime_type'     => 'image/webp',
        'file_size'     => 12345,
        'width'         => 800,
        'height'        => 600,
    ]);

    $runner->assertEqual(1, $id);
    $list = Media::getAll();
    $runner->assertEqual(1, count($list));
    $runner->assertEqual('sample.png', $list[0]['original_name']);
});
