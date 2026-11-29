<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\Project;
use App\Support\ApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ScholarProjectController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $scholarship = $request->user()->scholarship;
        $project = $scholarship?->project;

        return response()->json([
            'data' => [
                'communities' => Community::orderBy('name')->get()
                    ->map(fn (Community $community) => ApiPresenter::community($community))
                    ->values()
                    ->all(),
                'scholarship' => ApiPresenter::scholarship($scholarship->load(['community', 'project', 'user'])),
                'project' => $project ? $this->projectPayload($project) : null,
            ],
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $scholarship = $request->user()->scholarship;
        $project = $scholarship->project;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'community_id' => ['nullable', 'exists:communities,id'],
            'document' => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
            'map' => ['nullable', 'image', 'max:5120'],
            'schedule' => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
            'remove_document' => ['nullable', 'boolean'],
            'remove_map' => ['nullable', 'boolean'],
            'remove_schedule' => ['nullable', 'boolean'],
            'benefited_population' => ['nullable', 'string'],
            'general_objective' => ['nullable', 'string'],
            'justification' => ['nullable', 'string'],
            'location' => ['nullable', 'url', 'max:255'],
            'contextualization' => ['nullable', 'string'],
            'description_activities' => ['nullable', 'string'],
            'projections' => ['nullable', 'string'],
            'challenges' => ['nullable', 'string'],
            'specific_objectives' => ['nullable', 'array'],
            'specific_objectives.*' => ['nullable', 'string', 'max:255'],
        ], [
            'name.required' => 'El nombre del proyecto es obligatorio.',
            'document.mimes' => 'El documento debe ser un PDF.',
            'document.max' => 'El documento no puede exceder los 5MB.',
            'map.image' => 'El mapa debe ser una imagen válida.',
            'map.max' => 'El mapa no puede exceder los 5MB.',
            'schedule.mimes' => 'El cronograma debe ser un PDF.',
            'schedule.max' => 'El cronograma no puede exceder los 5MB.',
            'location.url' => 'La ubicación debe ser un enlace válido.',
        ]);

        $isUpdate = (bool) $project;

        $project = DB::transaction(function () use ($request, $validated, $scholarship, $project, $isUpdate) {
            $data = [
                'name' => trim($validated['name']),
                'slug' => $this->uniqueSlug($validated['name'], $project?->id),
                'community_id' => $validated['community_id'] ?? $scholarship->community_id,
                'sent_by' => $project?->sent_by ?? $request->user()->id,
                'benefited_population' => $validated['benefited_population'] ?? null,
                'general_objective' => $validated['general_objective'] ?? null,
                'justification' => $validated['justification'] ?? null,
                'location' => $validated['location'] ?? null,
                'contextualization' => $validated['contextualization'] ?? null,
                'description_activities' => $validated['description_activities'] ?? null,
                'projections' => $validated['projections'] ?? null,
                'challenges' => $validated['challenges'] ?? null,
            ];

            if (!$isUpdate) {
                $data['accept'] = false;
            }

            foreach (['document' => 'projects/documents', 'map' => 'projects/maps', 'schedule' => 'projects/schedules'] as $field => $directory) {
                if ($project && $request->boolean("remove_{$field}")) {
                    if ($project->{$field}) {
                        Storage::disk('public')->delete($project->{$field});
                    }
                    $data[$field] = null;
                }

                if ($request->hasFile($field)) {
                    if ($project && $project->{$field}) {
                        Storage::disk('public')->delete($project->{$field});
                    }
                    $data[$field] = $this->storeFile($request, $field, $directory);
                }
            }

            if ($isUpdate) {
                $project->update($data);
            } else {
                $project = Project::create($data);
                $scholarship->update(['project_id' => $project->id]);
            }

            $this->syncObjectives($project, $validated['specific_objectives'] ?? []);

            return $project;
        });

        return response()->json([
            'message' => $isUpdate
                ? 'El proyecto se actualizó exitosamente.'
                : 'El proyecto fue creado y queda pendiente de aprobación.',
            'data' => [
                'project' => $this->projectPayload($project),
            ],
        ], $isUpdate ? 200 : 201);
    }

    private function projectPayload(Project $project): array
    {
        $project->load([
            'community',
            'sentBy',
            'specificObjetives',
            'scholarships.community',
            'scholarships.project',
        ]);

        return ApiPresenter::project($project);
    }

    private function syncObjectives(Project $project, array $objectives): void
    {
        $clean = collect($objectives)
            ->map(fn ($objective) => trim((string) $objective))
            ->filter()
            ->unique()
            ->values();

        $project->specificObjetives()->delete();

        if ($clean->count() > 0) {
            $project->specificObjetives()->createMany(
                $clean->map(fn (string $objective) => ['specific_objective' => $objective])->all()
            );
        }
    }

    private function storeFile(Request $request, string $field, string $directory): ?string
    {
        if (!$request->hasFile($field)) {
            return null;
        }

        $file = $request->file($field);
        $extension = $file->getClientOriginalExtension() ?: 'bin';
        $fileName = $field . '-proyecto-' . now()->timestamp . '-' . Str::random(4) . '.' . $extension;

        return $file->storeAs($directory, $fileName, 'public');
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'proyecto';
        $slug = $base;
        $counter = 2;

        while (Project::where('slug', $slug)->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base . '-' . $counter;
            $counter++;
        }

        return $slug;
    }
}
