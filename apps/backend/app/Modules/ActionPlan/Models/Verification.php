<?php

namespace App\Modules\ActionPlan\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Keputusan review petugas — APPEND-ONLY (§8.4, AC08, AC12). Pencabutan = baris baru
 * `decision = revoked`, bukan UPDATE/DELETE. Dijaga di model (review QA E01 P2;
 * trigger DB ditunda — butuh SUPER di shared hosting, ADR-009).
 *
 * @property string $id
 * @property string $progress_update_id
 * @property string $reviewer_id
 * @property string $decision verified|needs_revision|revoked
 * @property CarbonImmutable $verified_at
 */
class Verification extends Model
{
    use HasUlids;

    public const DECISIONS = ['verified', 'needs_revision', 'revoked'];

    public $timestamps = false;

    /** Simpan mikrodetik — kolom TIMESTAMP(6); urutan keputusan dalam detik yang sama (AC12). */
    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['verified_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Verifikasi bersifat append-only; buat keputusan baru.'));
        static::deleting(fn () => throw new LogicException('Verifikasi tidak boleh dihapus.'));
    }
}
