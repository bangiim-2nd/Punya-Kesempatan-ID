<?php

namespace App\Modules\Catalog\Http\Controllers;

use App\Modules\Catalog\Http\Resources\AgendaItemResource;
use App\Modules\Catalog\Http\Resources\LabResource;
use App\Modules\Catalog\Http\Resources\ProgramResource;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Program;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Routing\Controller;

/**
 * Endpoint publik read-only (Blueprint §12): hanya konten published (AC01).
 * Program draft/closed/archived → 404 generik, tidak membedakan "ada tapi draft".
 */
class PublicCatalogController extends Controller
{
    public function product(string $slug): JsonResponse
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->where('slug', Product::SLUG)
            ->where('status', 'active')
            ->firstOrFail();

        return response()->json(['data' => [
            'slug' => $product->slug,
            'name' => $product->name,
        ]]);
    }

    public function program(string $slug): ProgramResource
    {
        return new ProgramResource($this->findPublished($slug));
    }

    public function labs(string $slug): AnonymousResourceCollection
    {
        $program = $this->findPublished($slug);

        return LabResource::collection(
            $program->labs()->publiclyVisible()->orderBy('sort_order')->orderBy('code')->get()
        );
    }

    public function agenda(string $slug): AnonymousResourceCollection
    {
        $program = $this->findPublished($slug);

        return AgendaItemResource::collection(
            $program->agendaItems()->orderBy('sort_order')->orderBy('starts_at')->get()
        );
    }

    private function findPublished(string $slug): Program
    {
        return Program::query()->publiclyVisible()->where('slug', $slug)->firstOrFail();
    }
}
