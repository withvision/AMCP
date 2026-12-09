<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

/** Lightweight admin audit trail (who changed what). */
final class Audit
{
    public static function ensureSchema(): void
    {
        Schema::ensure();
    }

    public static function log(?int $actorId, string $action, ?string $targetType = null, ?int $targetId = null, ?string $detail = null): void
    {
        try {
            Schema::ensure();
            Db::insert('amcp_audit_log', [
                'actor_id' => $actorId,
                'action' => mb_substr($action, 0, 80),
                'target_type' => $targetType !== null ? mb_substr($targetType, 0, 40) : null,
                'target_id' => $targetId,
                'detail' => $detail !== null ? mb_substr($detail, 0, 500) : null,
                'created_at' => Util::now(),
            ]);
        } catch (\Throwable) {
            // never break the main action because audit failed
        }
    }
}
