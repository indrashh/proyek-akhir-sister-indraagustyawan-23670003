<?php
declare(strict_types=1);

final class AuditLog
{
    public static function catat(string $requestId, string $aksi, ?int $id, string $aktor, string $status, int $http, array $ringkasan): void
    {
        Database::koneksi()->prepare(
            'INSERT INTO audit_log (waktu, request_id, aksi, resource, resource_id, aktor, status, http_status, ringkasan)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([gmdate('Y-m-d\TH:i:s\Z'), $requestId, $aksi, 'artikel', $id, $aktor, $status, $http, Http::encode($ringkasan)]);
    }

    public static function daftar(?int $resourceId, int $limit): array
    {
        $sql = 'SELECT * FROM audit_log' . ($resourceId === null ? '' : ' WHERE resource_id = :id') . ' ORDER BY id DESC LIMIT :limit';
        $q = Database::koneksi()->prepare($sql);
        if ($resourceId !== null) {
            $q->bindValue(':id', $resourceId, PDO::PARAM_INT);
        }
        $q->bindValue(':limit', $limit, PDO::PARAM_INT);
        $q->execute();
        return array_map(function (array $baris): array {
            $baris['ringkasan'] = json_decode($baris['ringkasan'], true, 32, JSON_THROW_ON_ERROR);
            return $baris;
        }, $q->fetchAll());
    }
}
