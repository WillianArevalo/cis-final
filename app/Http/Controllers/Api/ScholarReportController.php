<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Support\ApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ScholarReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $scholarship = $request->user()->scholarship;
        $project = $scholarship?->project;

        if (! $project) {
            return response()->json([
                'data' => [
                    'scholarship' => $scholarship ? ApiPresenter::scholarship($scholarship->load(['community', 'project', 'user'])) : null,
                    'project' => null,
                    'accepted' => false,
                    'current_month' => ucfirst(now()->locale('es')->monthName),
                    'current_month_key' => Str::lower(now()->locale('es')->monthName),
                    'cards' => [],
                ],
            ]);
        }

        $project->load(['community', 'scholarships.community', 'scholarships.project']);

        $reports = $project->reports()
            ->get()
            ->keyBy(fn (Report $report) => Str::lower((string) $report->month));

        $currentMonth = (int) now()->month;
        $nonRequiredMonths = array_map('strtolower', $project->non_required_months ?? []);
        $cards = [];

        foreach ($this->months() as $monthNumber => $monthName) {
            $monthKey = Str::lower($monthName);
            $report = $reports->get($monthKey);
            $isNotRequired = in_array($monthKey, $nonRequiredMonths, true);

            if ($report) {
                $status = 'sent';
            } elseif ($isNotRequired) {
                $status = 'not_required';
            } elseif ($monthNumber < $currentMonth) {
                $status = 'overdue';
            } elseif ($monthNumber === $currentMonth) {
                $status = 'pending';
            } else {
                $status = 'future';
            }

            $cards[] = [
                'month' => Str::upper($monthName),
                'month_raw' => $monthName,
                'month_key' => $monthKey,
                'month_number' => $monthNumber,
                'status' => $status,
                'non_required' => $isNotRequired,
                'report' => $report ? ApiPresenter::reportSummary($report) : null,
                'date_text' => $report ? ApiPresenter::dateText($report) : null,
                'can_create' => (bool) $project->accept && in_array($status, ['pending', 'overdue'], true),
                'can_edit' => (bool) ($report?->is_editable),
            ];
        }

        return response()->json([
            'data' => [
                'scholarship' => ApiPresenter::scholarship($scholarship->load(['community', 'project', 'user'])),
                'project' => ApiPresenter::project($project),
                'accepted' => (bool) $project->accept,
                'current_month' => ucfirst(now()->locale('es')->monthName),
                'current_month_key' => Str::lower(now()->locale('es')->monthName),
                'cards' => $cards,
            ],
        ]);
    }

    public function show(Request $request, Report $report): JsonResponse
    {
        $scholarship = $request->user()->scholarship;

        if (! $scholarship?->project_id || (int) $report->project_id !== (int) $scholarship->project_id) {
            return response()->json(['message' => 'Reporte no encontrado.'], 404);
        }

        $report->load([
            'project.community',
            'project.scholarships.community',
            'user.scholarship',
            'images',
            'assists.scholarship',
        ]);

        return response()->json(['data' => ApiPresenter::report($report)]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'string', 'max:40'],
            'date' => ['required', 'date'],
            'theme' => ['required', 'string', 'max:255'],
            'number_participants' => ['required', 'integer', 'min:0'],
            'description' => ['required', 'string'],
            'obstacles' => ['required', 'string'],
            'assists' => ['nullable', 'array'],
            'assists.*' => ['integer', 'exists:scholarships,id'],
            'images' => ['nullable', 'array'],
            'images.*' => ['image', 'max:12288'],
        ], $this->messages());

        $scholarship = $request->user()->scholarship;
        $project = $scholarship?->project;

        if (! $project) {
            return response()->json(['message' => 'No tienes un proyecto asignado.'], 403);
        }

        if (! $project->accept) {
            return response()->json([
                'message' => 'Tu proyecto aún no ha sido aceptado por el comité.',
            ], 403);
        }

        $monthNumber = $this->monthNumber($validated['month']);
        if ($monthNumber === null) {
            throw ValidationException::withMessages(['month' => 'El mes indicado no es válido.']);
        }

        if ($monthNumber > (int) now()->month) {
            return response()->json(['message' => 'No puedes enviar un reporte para un mes futuro.'], 403);
        }

        $monthKey = Str::lower($this->months()[$monthNumber]);

        if (in_array($monthKey, array_map('strtolower', $project->non_required_months ?? []), true)) {
            return response()->json(['message' => 'Este mes no requiere reporte.'], 403);
        }

        if ($project->reports()->whereRaw('LOWER(month) = ?', [$monthKey])->exists()) {
            return response()->json(['message' => 'Ya has enviado un reporte para este mes.'], 403);
        }

        $report = DB::transaction(function () use ($request, $validated, $project, $monthKey) {
            $report = $project->reports()->create([
                'month' => $monthKey,
                'theme' => $validated['theme'],
                'number_participants' => $validated['number_participants'],
                'description' => $validated['description'],
                'obstacles' => $validated['obstacles'],
                'sent_by' => $request->user()->id,
                'date' => $validated['date'],
            ]);

            $this->syncAssists($report, $project, $validated['assists'] ?? []);
            $this->storeImages($request, $report, $project, $monthKey);

            return $report;
        });

        $report->load(['project.community', 'project.scholarships.community', 'user.scholarship', 'images', 'assists.scholarship']);

        return response()->json([
            'message' => 'Tu reporte ha sido enviado exitosamente.',
            'data' => ApiPresenter::report($report),
        ], 201);
    }

    public function update(Request $request, Report $report): JsonResponse
    {
        $scholarship = $request->user()->scholarship;

        if (! $scholarship?->project_id || (int) $report->project_id !== (int) $scholarship->project_id) {
            return response()->json(['message' => 'Reporte no encontrado.'], 404);
        }

        if (! $report->is_editable) {
            return response()->json(['message' => 'Este reporte no se puede editar.'], 403);
        }

        $validated = $request->validate([
            'date' => ['required', 'date'],
            'theme' => ['required', 'string', 'max:255'],
            'number_participants' => ['required', 'integer', 'min:0'],
            'description' => ['required', 'string'],
            'obstacles' => ['required', 'string'],
            'assists' => ['nullable', 'array'],
            'assists.*' => ['integer', 'exists:scholarships,id'],
            'new_images' => ['nullable', 'array'],
            'new_images.*' => ['image', 'max:12288'],
            'removed_image_ids' => ['nullable', 'array'],
            'removed_image_ids.*' => ['integer'],
        ], $this->messages());

        $project = $report->project;

        DB::transaction(function () use ($request, $validated, $report, $project) {
            $report->update([
                'theme' => $validated['theme'],
                'number_participants' => $validated['number_participants'],
                'description' => $validated['description'],
                'obstacles' => $validated['obstacles'],
                'date' => $validated['date'],
            ]);

            $this->syncAssists($report, $project, $validated['assists'] ?? []);

            if (! empty($validated['removed_image_ids'])) {
                $images = $report->images()->whereIn('id', $validated['removed_image_ids'])->get();
                foreach ($images as $image) {
                    if ($image->path) {
                        Storage::disk('public')->delete($image->path);
                    }
                    $image->delete();
                }
            }

            $this->storeImages($request, $report, $project, Str::lower((string) $report->month), 'new_images');
        });

        $report->load(['project.community', 'project.scholarships.community', 'user.scholarship', 'images', 'assists.scholarship']);

        return response()->json([
            'message' => 'Tu reporte se actualizó correctamente.',
            'data' => ApiPresenter::report($report),
        ]);
    }

    private function messages(): array
    {
        return [
            'date.required' => 'La fecha del reporte es obligatoria.',
            'theme.required' => 'El tema del reporte es obligatorio.',
            'number_participants.required' => 'El número de participantes es obligatorio.',
            'description.required' => 'La descripción del reporte es obligatoria.',
            'obstacles.required' => 'Los obstáculos son requeridos.',
            'images.*.image' => 'Solo se permiten imágenes (JPG, PNG, GIF, WEBP).',
            'imgages.*.max' => 'Una imagen es demasiado grande.',
            'new_images.*.image' => 'Solo se permiten imágenes (JPG, PNG, GIF, WEBP).',
        ];
    }

    private function syncAssists(Report $report, $project, array $assistIds): void
    {
        $report->assists()->delete();

        $validIds = $project->scholarships()->pluck('id')->all();

        foreach (array_unique(array_map('intval', $assistIds)) as $id) {
            if (in_array($id, $validIds, true)) {
                $report->assists()->create(['scholarship_id' => $id]);
            }
        }
    }

    private function storeImages(Request $request, Report $report, $project, string $monthKey, string $field = 'images'): void
    {
        if (! $request->hasFile($field)) {
            return;
        }

        $directory = Str::slug($project->name).'/'.$monthKey;

        foreach ($request->file($field) as $image) {
            $report->images()->create([
                'path' => $image->store($directory, 'public'),
            ]);
        }
    }

    /**
     * @return array<int, string>
     */
    private function months(): array
    {
        $months = [];

        for ($month = 1; $month <= 12; $month++) {
            $months[$month] = now()->setDate((int) now()->year, $month, 1)->locale('es')->monthName;
        }

        return $months;
    }

    private function monthNumber(string $month): ?int
    {
        $needle = Str::lower(trim($month));

        foreach ($this->months() as $number => $name) {
            if (Str::lower($name) === $needle) {
                return $number;
            }
        }

        return null;
    }
}
