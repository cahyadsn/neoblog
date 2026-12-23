<?php
require_once __DIR__ . '/../Models/Post.php';
require_once __DIR__ . '/../Models/Comment.php';
require_once __DIR__ . '/../Utils/Sanitizer.php';
require_once __DIR__ . '/../Utils/CSRF.php';
require_once __DIR__ . '/../Utils/Response.php';
require_once __DIR__ . '/../Utils/Cache.php';

/**
 * PostController untuk menampilkan daftar artikel dan halaman baca
 */
class PostController {
    public function index(): void {
        if (Cache::isCacheableRequest('GET', '/') && Cache::serveIfCached('/')) {
            return;
        }

        if (!headers_sent()) {
            header('X-NeoBlog-Cache: MISS');
        }

        $dbError = null;
        try {
            $posts = Post::getAllPublished();
        } catch (Throwable $e) {
            $posts = [];
            $dbError = $e->getMessage();
        }

        $shouldCache = $dbError === null && Cache::isCacheableRequest('GET', '/');
        if ($shouldCache) {
            ob_start();
        }

        Response::render('posts/index', [
            'posts'     => $posts,
            'dbError'   => $dbError,
            'pageTitle' => 'Beranda - NeoBlog',
        ], 'layouts/main');

        if ($shouldCache) {
            $html = (string)ob_get_clean();
            Cache::saveCache('/', $html);
            echo $html;
        }
    }

    public function detail(string $slug): void {
        $slug = Sanitizer::clean($slug);
        $cacheKey = '/post/' . $slug;

        if (Cache::isCacheableRequest('GET', $cacheKey) && Cache::serveIfCached($cacheKey)) {
            return;
        }

        if (!headers_sent()) {
            header('X-NeoBlog-Cache: MISS');
        }
        
        try {
            $post = Post::findBySlug($slug);
            if (!$post) {
                Response::setStatus(404);
                echo "<h1>Artikel Tidak Ditemukan</h1><p>Maaf, artikel dengan tautan tersebut tidak tersedia.</p><a href='/'>Kembali</a>";
                return;
            }
            $comments = Comment::getByPostId((int)$post['id']);
        } catch (Throwable $e) {
            Response::setStatus(500);
            echo "<h1>Terjadi Gangguan Server</h1><p>" . htmlspecialchars($e->getMessage()) . "</p>";
            return;
        }

        $shouldCache = Cache::isCacheableRequest('GET', $cacheKey);
        if ($shouldCache) {
            ob_start();
        }

        Response::render('posts/detail', [
            'post'      => $post,
            'comments'  => $comments,
            'pageTitle' => $post['title'] . ' - NeoBlog',
        ], 'layouts/main');

        if ($shouldCache) {
            $html = (string)ob_get_clean();
            Cache::saveCache($cacheKey, $html);
            echo $html;
        }
    }

    /**
     * Endpoint ringan untuk mengambil CSRF token secara dinamis (mendukung halaman static cache)
     * GET /api/csrf-token
     */
    public function apiCsrfToken(): void {
        Response::json([
            'success' => true,
            'token'   => CSRF::getToken(),
        ]);
    }

    /**
     * API Pencarian Artikel Asinkron
     * GET /api/search?q={query}&limit=10
     */
    public function apiSearch(): void {
        $rawQuery = $_GET['q'] ?? '';
        $query = Sanitizer::clean(is_string($rawQuery) ? $rawQuery : '');
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 8;

        if ($query === '') {
            Response::json([
                'success' => true,
                'query'   => '',
                'total'   => 0,
                'data'    => [],
            ]);
            return;
        }

        try {
            $results = Post::search($query, $limit);
            Response::json([
                'success' => true,
                'query'   => $query,
                'total'   => count($results),
                'data'    => $results,
            ]);
        } catch (Throwable $e) {
            Response::json([
                'success' => false,
                'error'   => 'Gagal memproses pencarian: ' . $e->getMessage(),
                'data'    => [],
            ], 500);
        }
    }
}
