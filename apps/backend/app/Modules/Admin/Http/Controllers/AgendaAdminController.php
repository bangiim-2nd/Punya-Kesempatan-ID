<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Modules\Admin\Support\StaffScope;
use App\Modules\Catalog\Models\AgendaItem;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Agenda program (§14 "Program & Lab: draft/publish, agenda") untuk program manager ter-scope.
 * Waktu diinput dalam WIB, disimpan UTC. Status "tentative" tetap tampil sebagai jadwal usulan
 * di portal sampai dikonfirmasi (label demo/usulan tidak dihapus diam-diam).
 */
class AgendaAdminController extends Controller
{
    public function store(Request $request, string $programId, AuditLogger $audit): RedirectResponse
    {
        $program = StaffScope::programs($request->user('staff'), 'program_manager')->whereKey($programId)->firstOrFail();
        $item = AgendaItem::query()->create(['program_id' => $program->id, ...$this->validated($request)]);
        $audit->record($request->user('staff')->id, 'agenda.created', 'agenda_item', $item->id, ['status' => $item->confirmation_status]);

        return back()->with('success', 'Agenda ditambahkan. Portal diperbarui dalam beberapa menit.');
    }

    public function update(Request $request, string $id, AuditLogger $audit): RedirectResponse
    {
        $item = $this->item($request, $id);
        $item->fill($this->validated($request));
        $fields = array_keys($item->getDirty());
        $item->save();
        foreach ($fields as $field) {
            $audit->record($request->user('staff')->id, 'agenda.updated', 'agenda_item', $item->id, ['field' => $field]);
        }

        return back()->with('success', 'Agenda diperbarui.');
    }

    public function destroy(Request $request, string $id, AuditLogger $audit): RedirectResponse
    {
        $item = $this->item($request, $id);
        $item->delete();
        $audit->record($request->user('staff')->id, 'agenda.deleted', 'agenda_item', $item->id);

        return back()->with('success', 'Agenda dihapus.');
    }

    private function item(Request $request, string $id): AgendaItem
    {
        $item = AgendaItem::query()->findOrFail($id);
        StaffScope::programs($request->user('staff'), 'program_manager')->whereKey($item->program_id)->firstOrFail();

        return $item;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:500'],
            'starts_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:480'],
            'confirmation_status' => ['required', Rule::in(['tentative', 'confirmed'])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ]);

        return [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'starts_at' => isset($data['starts_at']) ? Carbon::parse($data['starts_at'], 'Asia/Jakarta')->utc() : null,
            'duration_minutes' => $data['duration_minutes'] ?? null,
            'confirmation_status' => $data['confirmation_status'],
            'sort_order' => $data['sort_order'] ?? 0,
        ];
    }
}
