<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Report;
use App\Models\Scholarship;
use App\Support\ApiPresenter;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'community_id' => ['nullable', 'integer', 'exists:communities,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $search = trim($validated['search'] ?? '');
        $perPage = (int) ($validated['per_page'] ?? 15);
        $monthKey = Str::lower(now()->locale('es')->monthName);

        $projects = Project::with([
            'community',
            'sentBy',
            'specificObjetives',
            'scholarships.community',
            'scholarships.user',
            'reports' => fn ($query) => $query->where('month', $monthKey),
        ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhereHas('community', fn ($community) => $community->where('name', 'like', "%{$search}%"))
                        ->orWhere('location', 'like', "%{$search}%");
                });
            })
            ->when(! empty($validated['community_id']), fn ($query) => $query->where('community_id', $validated['community_id']))
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return response()->json([
            'data' => ApiPresenter::paginated($projects, function (Project $project) {
                return ApiPresenter::project($project, $project->reports->first());
            }),
        ]);
    }

    public function show(Project $project): JsonResponse
    {
        $project->load([
            'community',
            'sentBy',
            'specificObjetives',
            'scholarships.community',
            'scholarships.user',
            'scholarships.project',
            'reports' => fn ($query) => $query->orderByDesc('date'),
        ]);

        $monthKey = Str::lower(now()->locale('es')->monthName);
        $reportOfMonth = $project->reports->first(fn (Report $report) => Str::lower($report->month) === $monthKey);

        $data = ApiPresenter::project($project, $reportOfMonth);
        $data['reports'] = $project->reports
            ->map(fn (Report $report) => [
                ...ApiPresenter::reportSummary($report),
                'sent_by' => $report->relationLoaded('user') && $report->user
                    ? ['id' => $report->user->id, 'name' => $report->user->name]
                    : null,
            ])
            ->values()
            ->all();

        return response()->json(['data' => $data]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request, true);

        $project = DB::transaction(function () use ($request, $validated) {
            $project = Project::create([
                'name' => trim($validated['name']),
                'slug' => $this->uniqueSlug($validated['name']),
                'community_id' => $validated['community_id'] ?? null,
                'accept' => $request->boolean('accept'),
                'sent_by' => $request->user()->id,
                'benefited_population' => $validated['benefited_population'] ?? null,
                'general_objective' => $validated['general_objective'] ?? null,
                'justification' => $validated['justification'] ?? null,
                'location' => $validated['location'] ?? null,
                'contextualization' => $validated['contextualization'] ?? null,
                'description_activities' => $validated['description_activities'] ?? null,
                'projections' => $validated['projections'] ?? null,
                'challenges' => $validated['challenges'] ?? null,
                'document' => $this->storeFile($request, 'document', 'projects/documents', $validated['name']),
                'map' => $this->storeFile($request, 'map', 'projects/maps', $validated['name']),
                'schedule' => $this->storeFile($request, 'schedule', 'projects/schedules', $validated['name']),
            ]);

            $this->syncObjectives($project, $validated['specific_objectives'] ?? []);

            return $project;
        });

        $project->load(['community', 'sentBy', 'specificObjetives', 'scholarships.community', 'scholarships.user']);

        return response()->json([
            'message' => 'Proyecto creado correctamente.',
            'data' => ApiPresenter::project($project),
        ], 201);
    }

    public function update(Request $request, Project $project): JsonResponse
    {
        $validated = $this->validatePayload($request, false);

        DB::transaction(function () use ($request, $validated, $project) {
            $data = [
                'name' => trim($validated['name']),
                'slug' => $this->uniqueSlug($validated['name'], $project->id),
                'community_id' => $validated['community_id'] ?? $project->community_id,
                'accept' => $request->boolean('accept'),
                'benefited_population' => $validated['benefited_population'] ?? null,
                'general_objective' => $validated['general_objective'] ?? null,
                'justification' => $validated['justification'] ?? null,
                'location' => $validated['location'] ?? null,
                'contextualization' => $validated['contextualization'] ?? null,
                'description_activities' => $validated['description_activities'] ?? null,
                'projections' => $validated['projections'] ?? null,
                'challenges' => $validated['challenges'] ?? null,
            ];

            foreach (['document' => 'projects/documents', 'map' => 'projects/maps', 'schedule' => 'projects/schedules'] as $field => $directory) {
                if ($request->boolean("remove_{$field}")) {
                    if ($project->{$field}) {
                        Storage::disk('public')->delete($project->{$field});
                    }
                    $data[$field] = null;
                }

                if ($request->hasFile($field)) {
                    if ($project->{$field}) {
                        Storage::disk('public')->delete($project->{$field});
                    }
                    $data[$field] = $this->storeFile($request, $field, $directory, $validated['name']);
                }
            }

            $project->update($data);
            $this->syncObjectives($project, $validated['specific_objectives'] ?? []);
        });

        $project->load([
            'community',
            'sentBy',
            'specificObjetives',
            'scholarships.community',
            'scholarships.user',
            'reports' => fn ($query) => $query->orderByDesc('date'),
        ]);

        return response()->json([
            'message' => 'Proyecto actualizado correctamente.',
            'data' => ApiPresenter::project($project, $project->reports->first()),
        ]);
    }

    public function destroy(Project $project): JsonResponse
    {
        try {
            DB::transaction(function () use ($project) {
                foreach (['document', 'map', 'schedule'] as $field) {
                    if ($project->{$field}) {
                        Storage::disk('public')->delete($project->{$field});
                    }
                }

                foreach ($project->reports as $report) {
                    foreach ($report->images as $image) {
                        if ($image->path) {
                            Storage::disk('public')->delete($image->path);
                        }
                    }
                }

                $project->delete();
            });
        } catch (QueryException) {
            return response()->json([
                'message' => 'No se pudo eliminar el proyecto porque tiene información relacionada.',
            ], 422);
        }

        return response()->json(['message' => 'Proyecto eliminado correctamente.']);
    }

    public function updateNonRequiredMonths(Request $request, Project $project): JsonResponse
    {
        $monthKeys = $this->monthKeys();

        $validated = $request->validate([
            'months' => ['present', 'array'],
            'months.*' => ['string', 'in:'.implode(',', $monthKeys)],
        ], [
            'months.present' => 'Debes enviar la lista de meses.',
            'months.array' => 'La lista de meses no es válida.',
            'months.*.in' => 'Uno de los meses seleccionados no es válido.',
        ]);

        $project->update([
            'non_required_months' => array_values(array_unique($validated['months'])),
        ]);

        $project->load([
            'community',
            'sentBy',
            'specificObjetives',
            'scholarships.community',
            'scholarships.user',
        ]);

        return response()->json([
            'message' => 'Los meses sin reporte obligatorio se actualizaron correctamente.',
            'data' => ApiPresenter::project($project),
        ]);
    }

    public function accept(Project $project): JsonResponse
    {
        $missing = ApiPresenter::missingProjectFields($project);

        if (count($missing) > 0) {
            return response()->json([
                'message' => 'No se puede aceptar el proyecto porque aún tiene campos incompletos.',
                'data' => ['missing_fields' => $missing],
            ], 422);
        }

        if (! $project->accept) {
            $project->update(['accept' => true]);
        }

        return response()->json([
            'message' => 'El proyecto social se marcó como aceptado.',
            'data' => ApiPresenter::project($project->fresh()->load(['community', 'sentBy', 'specificObjetives', 'scholarships.community', 'scholarships.user'])),
        ]);
    }

    public function assignScholars(Request $request, Project $project): JsonResponse
    {
        $validated = $request->validate([
            'scholarship_ids' => ['present', 'array'],
            'scholarship_ids.*' => ['integer', 'exists:scholarships,id'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['scholarship_ids'])));

        DB::transaction(function () use ($project, $ids) {
            Scholarship::where('project_id', $project->id)
                ->when(count($ids) > 0, fn ($query) => $query->whereNotIn('id', $ids))
                ->update(['project_id' => null]);

            if (count($ids) > 0) {
                Scholarship::whereIn('id', $ids)->update(['project_id' => $project->id]);
            }
        });

        $project->load(['community', 'sentBy', 'specificObjetives', 'scholarships.community', 'scholarships.user']);

        return response()->json([
            'message' => 'Los becados fueron asignados al proyecto correctamente.',
            'data' => ApiPresenter::project($project),
        ]);
    }

    private function validatePayload(Request $request, bool $creating): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'community_id' => [$creating ? 'required' : 'nullable', 'exists:communities,id'],
            'accept' => ['nullable', 'boolean'],
            'document' => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
            'map' => ['nullable', 'image', 'max:5120'],
            'schedule' => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
            'remove_document' => ['nullable', 'boolean'],
            'remove_map' => ['nullable', 'boolean'],
            'remove_schedule' => ['nullable', 'boolean'],
            'benefited_population' => ['nullable', 'string'],
            'general_objective' => ['nullable', 'string'],
            'justification' => ['nullable', 'string'],
            'location' => $creating ? ['nullable', 'url', 'max:255'] : ['nullable', 'string', 'max:255'],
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
            'community_id.exists' => 'La comunidad seleccionada no existe.',
        ]);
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

    private function storeFile(Request $request, string $field, string $directory, string $name): ?string
    {
        if (! $request->hasFile($field)) {
            return null;
        }

        $file = $request->file($field);
        $extension = $file->getClientOriginalExtension() ?: 'bin';
        $fileName = Str::slug($name).'-'.$field.'-'.now()->timestamp.'-'.Str::random(4).'.'.$extension;

        return $file->storeAs($directory, $fileName, 'public');
    }

    /**
     * @return array<int, string>
     */
    private function monthKeys(): array
    {
        $months = [];

        for ($month = 1; $month <= 12; $month++) {
            $months[] = Str::lower(now()->setDate((int) now()->year, $month, 1)->locale('es')->monthName);
        }

        return $months;
    }

    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'proyecto';
        $slug = $base;
        $counter = 2;

        while (Project::where('slug', $slug)->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}
