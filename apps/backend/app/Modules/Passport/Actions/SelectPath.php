<?php

namespace App\Modules\Passport\Actions;

use App\Modules\Passport\Events\PathSelected;
use App\Modules\Passport\Models\Passport;
use App\Modules\Passport\Models\PathHistory;
use App\Modules\Passport\Support\PassportPaths;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Peserta menyimpan jalur (Explore, §8.3).
 * - Perubahan jalur DICATAT di path_history; stempel Explore tidak dihapus.
 * - Jalur sama dengan yang aktif = no-op (tidak menambah riwayat).
 * - Stempel diterbitkan listener PathSelected setelah commit (sekali, idempoten).
 */
final class SelectPath
{
    public function __invoke(Passport $passport, string $path): Passport
    {
        if (! in_array($path, PassportPaths::codes(), true)) {
            throw new InvalidArgumentException('Jalur tidak sah.');
        }

        return DB::transaction(function () use ($passport, $path) {
            $locked = Passport::query()->whereKey($passport->id)->where('status', 'active')->lockForUpdate()->firstOrFail();

            if ($locked->selected_path === $path) {
                return $locked;
            }

            $history = PathHistory::query()->create([
                'passport_id' => $locked->id,
                'previous_path' => $locked->selected_path,
                'new_path' => $path,
                'changed_at' => now(),
            ]);

            $locked->forceFill(['selected_path' => $path, 'path_updated_at' => now()])->save();

            DB::afterCommit(fn () => event(new PathSelected($locked->id, $history->id)));

            return $locked;
        });
    }
}
