<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Support\ApiPresenter;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommunityController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $search = trim($validated['search'] ?? '');
        $perPage = (int) ($validated['per_page'] ?? 15);

        $communities = Community::query()
            ->when($search !== '', fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->paginate($perPage);

        return response()->json([
            'data' => ApiPresenter::paginated($communities, fn (Community $community) => [
                ...ApiPresenter::community($community),
                'projects_count' => $community->projects()->count(),
                'scholarships_count' => $community->scholarships()->count(),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $community = Community::create(['name' => trim($validated['name'])]);

        return response()->json([
            'message' => 'Comunidad creada correctamente.',
            'data' => ApiPresenter::community($community),
        ], 201);
    }

    public function update(Request $request, Community $community): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $community->update(['name' => trim($validated['name'])]);

        return response()->json([
            'message' => 'Comunidad actualizada correctamente.',
            'data' => ApiPresenter::community($community->fresh()),
        ]);
    }

    public function destroy(Community $community): JsonResponse
    {
        try {
            $community->delete();
        } catch (QueryException) {
            return response()->json([
                'message' => 'No se puede eliminar la comunidad porque tiene proyectos o becados asociados.',
            ], 422);
        }

        return response()->json(['message' => 'Comunidad eliminada correctamente.']);
    }
}
