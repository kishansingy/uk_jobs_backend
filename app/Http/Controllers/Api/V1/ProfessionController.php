<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\Profession;
use Illuminate\Http\JsonResponse;

class ProfessionController extends Controller
{
    use ApiResponse;

    /**
     * Return all active professions with their specialties.
     * Public endpoint — no authentication required.
     */
    public function index(): JsonResponse
    {
        $professions = Profession::where('active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->with(['specialties' => fn ($q) => $q->where('active', true)->orderBy('name')])
            ->get()
            ->map(fn ($p) => [
                'id'                => $p->id,
                'name'              => $p->name,
                'slug'              => $p->slug,
                'registration_body' => $p->registration_body,
                'specialties'       => $p->specialties->map(fn ($s) => [
                    'id'   => $s->id,
                    'name' => $s->name,
                    'slug' => $s->slug,
                ])->values(),
            ]);

        return $this->success($professions, 'Professions retrieved');
    }
}
