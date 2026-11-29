<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Scholarship;
use App\Support\ApiPresenter;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ScholarshipController extends Controller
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

        $scholars = Scholarship::with(['community', 'project', 'user'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('institution', 'like', "%{$search}%")
                        ->orWhereHas('community', fn ($community) => $community->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'data' => ApiPresenter::paginated($scholars, fn (Scholarship $scholarship) => ApiPresenter::scholarship($scholarship)),
        ]);
    }

    public function show(Scholarship $scholarship): JsonResponse
    {
        return response()->json([
            'data' => [
                ...ApiPresenter::scholarship($scholarship->load(['community', 'project', 'user'])),
                'reports_count' => DB::table('report_assits')->where('scholarship_id', $scholarship->id)->count(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request, true);

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $this->storePhoto($request, $validated['name']);
        }

        $scholarship = Scholarship::create([
            'name' => trim($validated['name']),
            'photo' => $photoPath,
            'institution' => $validated['institution'] ?? null,
            'academic_level' => $validated['academic_level'] ?? null,
            'career' => $validated['career'] ?? null,
            'study_level' => $validated['study_level'] ?? null,
            'community_id' => $validated['community_id'] ?? null,
            'project_id' => $validated['project_id'] ?? null,
            'type' => $validated['type'] ?? 'new_entry',
            'phone' => $validated['phone'] ?? null,
            'user_id' => $validated['user_id'],
        ]);

        return response()->json([
            'message' => 'Becado creado correctamente.',
            'data' => ApiPresenter::scholarship($scholarship->load(['community', 'project', 'user'])),
        ], 201);
    }

    public function update(Request $request, Scholarship $scholarship): JsonResponse
    {
        $validated = $this->validatePayload($request, false);

        $data = [
            'name' => trim($validated['name']),
            'institution' => $validated['institution'] ?? null,
            'academic_level' => $validated['academic_level'] ?? null,
            'career' => $validated['career'] ?? null,
            'study_level' => $validated['study_level'] ?? null,
            'community_id' => $validated['community_id'] ?? $scholarship->community_id,
            'project_id' => $validated['project_id'] ?? null,
            'type' => $validated['type'] ?? $scholarship->type,
            'phone' => $validated['phone'] ?? null,
            'user_id' => $validated['user_id'] ?? $scholarship->user_id,
        ];

        if ($request->boolean('remove_photo')) {
            if ($scholarship->photo) {
                Storage::disk('public')->delete($scholarship->photo);
            }
            $data['photo'] = null;
        }

        if ($request->hasFile('photo')) {
            if ($scholarship->photo) {
                Storage::disk('public')->delete($scholarship->photo);
            }
            $data['photo'] = $this->storePhoto($request, $validated['name']);
        }

        $scholarship->update($data);

        return response()->json([
            'message' => 'Becado actualizado correctamente.',
            'data' => ApiPresenter::scholarship($scholarship->fresh()->load(['community', 'project', 'user'])),
        ]);
    }

    public function destroy(Scholarship $scholarship): JsonResponse
    {
        try {
            DB::transaction(function () use ($scholarship) {
                if ($scholarship->photo) {
                    Storage::disk('public')->delete($scholarship->photo);
                }
                $scholarship->delete();
            });
        } catch (QueryException) {
            return response()->json([
                'message' => 'No se puede eliminar el becado porque tiene información asociada.',
            ], 422);
        }

        return response()->json(['message' => 'Becado eliminado correctamente.']);
    }

    public function bulkDestroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:scholarships,id'],
        ]);

        $deleted = 0;

        try {
            DB::transaction(function () use ($validated, &$deleted) {
                $scholarships = Scholarship::whereIn('id', $validated['ids'])->get();

                foreach ($scholarships as $scholarship) {
                    if ($scholarship->photo) {
                        Storage::disk('public')->delete($scholarship->photo);
                    }
                    $scholarship->delete();
                    $deleted++;
                }
            });
        } catch (QueryException) {
            return response()->json([
                'message' => 'No se pudieron eliminar todos los becados porque tienen información asociada.',
            ], 422);
        }

        return response()->json([
            'message' => "Se eliminaron {$deleted} becado(s) correctamente.",
            'data' => ['deleted' => $deleted],
        ]);
    }

    private function validatePayload(Request $request, bool $creating): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:4096'],
            'remove_photo' => ['nullable', 'boolean'],
            'institution' => ['nullable', 'string', 'max:255'],
            'academic_level' => ['nullable', 'string', 'max:255'],
            'career' => ['nullable', 'string', 'max:255'],
            'study_level' => ['nullable', 'string', 'max:255'],
            'community_id' => [$creating ? 'required' : 'nullable', 'exists:communities,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'phone' => ['nullable', 'string', 'max:20'],
            'type' => ['nullable', 'in:new_entry,old_entrance'],
            'user_id' => [$creating ? 'required' : 'nullable', 'integer', 'exists:users,id'],
        ], [
            'name.required' => 'El nombre es obligatorio.',
            'photo.image' => 'La foto debe ser una imagen válida.',
            'photo.max' => 'La foto no puede exceder los 4MB.',
            'community_id.exists' => 'La comunidad seleccionada no existe.',
            'project_id.exists' => 'El proyecto seleccionado no existe.',
            'user_id.required' => 'Debes asociar un usuario al becado.',
            'user_id.exists' => 'El usuario seleccionado no existe.',
        ]);
    }

    private function storePhoto(Request $request, string $name): string
    {
        $file = $request->file('photo');
        $extension = $file->getClientOriginalExtension() ?: 'jpg';
        $fileName = Str::slug($name) . '-' . now()->timestamp . '.' . $extension;

        return $file->storeAs('scholars', $fileName, 'public');
    }
}
