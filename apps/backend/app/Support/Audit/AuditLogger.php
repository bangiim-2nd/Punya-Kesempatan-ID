<?php

namespace App\Support\Audit;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Audit log aksi berwenang (§9, §16): perubahan status, verifikasi, stempel, role.
 * `safe_metadata` hanya menerima kunci allowlist bernilai skalar pendek — tanpa
 * email/token/free text (review privacy E01 #21).
 */
final class AuditLogger
{
    private const ALLOWED_KEYS = [
        'mission', 'session_key', 'status', 'previous_status', 'confirm_connect',
        'reason_code', 'source_type', 'role', 'scope_type', 'view', 'count', 'field', 'capacity', 'cutoff', 'checkpoint',
    ];

    /** @param  array<string, scalar|null>  $metadata */
    public function record(?string $actorId, string $action, string $resourceType, ?string $resourceId, array $metadata = []): void
    {
        foreach ($metadata as $key => $value) {
            if (! in_array($key, self::ALLOWED_KEYS, true)) {
                throw new InvalidArgumentException("Kunci audit tidak diizinkan: {$key}");
            }
            if (! is_scalar($value) && $value !== null || (is_string($value) && (strlen($value) > 40 || str_contains($value, '@')))) {
                throw new InvalidArgumentException("Nilai audit tidak aman untuk kunci {$key}");
            }
        }

        DB::table('audit_logs')->insert([
            'id' => (string) Str::ulid(),
            'actor_id' => $actorId,
            'action' => $action,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'timestamp' => now(),
            'request_id' => Context::get('request_id'),
            'safe_metadata' => $metadata === [] ? null : json_encode($metadata),
        ]);
    }
}
