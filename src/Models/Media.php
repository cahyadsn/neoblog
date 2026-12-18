<?php
require_once __DIR__ . '/../../config/database.php';

/**
 * Model Media untuk manajemen aset gambar di Media Library
 */
class Media {
    public static function getAll(int $limit = 60, int $offset = 0): array {
        $pdo = Database::getConnection();
        $sql = "SELECT m.*, u.full_name as uploader_name
                FROM media m
                LEFT JOIN users u ON m.user_id = u.id
                ORDER BY m.created_at DESC, m.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':limit', max(1, min($limit, 100)), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function findById(int $id): ?array {
        $pdo = Database::getConnection();
        $sql = "SELECT * FROM media WHERE id = :id LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(array $data): int {
        $pdo = Database::getConnection();
        $sql = "INSERT INTO media (user_id, filename, original_name, mime_type, file_size, width, height)
                VALUES (:user_id, :filename, :original_name, :mime_type, :file_size, :width, :height)";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':user_id'       => (int)$data['user_id'],
            ':filename'      => (string)$data['filename'],
            ':original_name' => (string)$data['original_name'],
            ':mime_type'     => (string)$data['mime_type'],
            ':file_size'     => (int)$data['file_size'],
            ':width'         => isset($data['width']) ? (int)$data['width'] : null,
            ':height'        => isset($data['height']) ? (int)$data['height'] : null,
        ]);

        return (int)$pdo->lastInsertId();
    }

    public static function delete(int $id): bool {
        $pdo = Database::getConnection();
        $sql = "DELETE FROM media WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        return (bool)$stmt->execute();
    }
}
