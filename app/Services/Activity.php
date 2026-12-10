<?php

namespace App\Services;

/** activity_logs (erd.md §5): ditulis untuk create, update, ubah status, hapus, login, ekspor. Tidak pernah diubah/dihapus. */
class Activity
{
    public static function log(?int $userId, string $action, string $entityType, ?int $entityId, ?array $before = null, ?array $after = null, ?int $farmId = null): void
    {
        $req = service('request');
        db_connect()->query('INSERT INTO activity_logs (user_id, farm_id, action, entity_type, entity_id, before_data, after_data, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            $userId, $farmId, $action, $entityType, $entityId,
            $before === null ? null : json_encode($before), $after === null ? null : json_encode($after),
            method_exists($req, 'getIPAddress') ? $req->getIPAddress() : null,
            method_exists($req, 'getUserAgent') ? mb_substr((string) $req->getUserAgent(), 0, 300) : null,
        ]);
    }
}
