<?php
// The audit trail: a permanent record of important admin actions.

class AuditLog
{
    // Never lets a logging problem break the action itself
    public static function record(
        ?int $adminId,
        string $action,
        ?string $objectType = null,
        ?int $objectId = null,
        ?string $description = null
    ): void {
        try {
            $stmt = Database::getConnection()->prepare(
                'INSERT INTO admin_logs (admin_id, action, object_type, object_id, description, ip_address)
                 VALUES (:admin_id, :action, :object_type, :object_id, :description, :ip)'
            );
            $stmt->execute([
                ':admin_id'    => $adminId,
                ':action'      => mb_substr($action, 0, 80, 'UTF-8'),
                ':object_type' => $objectType !== null ? mb_substr($objectType, 0, 50, 'UTF-8') : null,
                ':object_id'   => $objectId,
                ':description' => $description !== null ? mb_substr($description, 0, 500, 'UTF-8') : null,
                ':ip'          => client_ip(),
            ]);
        } catch (Throwable $e) {
            error_log('Audit log failed: ' . $e->getMessage());
        }
    }

    // Newest entries first, with the admin's name
    public static function recent(int $limit = 10): array
    {
        $stmt = Database::getConnection()->query(
            'SELECT l.id, l.action, l.description, l.ip_address, l.created_at, a.full_name
             FROM admin_logs l
             LEFT JOIN admins a ON a.id = l.admin_id
             ORDER BY l.id DESC
             LIMIT ' . max(1, min(100, $limit))
        );

        return $stmt->fetchAll();
    }
}