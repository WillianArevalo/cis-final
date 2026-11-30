<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GradeReport;
use App\Models\Scholarship;
use App\Support\ApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class GradeReportController extends Controller
{
    public function scholarIndex(Request $request): JsonResponse
    {
        $scholarship = $request->user()->scholarship;

        if (! $scholarship) {
            return response()->json([
                'data' => [
                    'scholarship' => null,
                    'summary' => [
                        'total_reports' => 0,
                        'total_grades' => 0,
                        'average' => null,
                    ],
                    'items' => [],
                ],
            ]);
        }

        $reports = $scholarship->gradeReports()
            ->with('notes')
            ->latest()
            ->get();

        return response()->json([
            'data' => [
                'scholarship' => ApiPresenter::scholarship($scholarship->load(['community', 'project', 'user'])),
                'summary' => [
                    'total_reports' => $reports->count(),
                    'total_grades' => $reports->sum(fn (GradeReport $report) => $report->notes->count()),
                    'average' => $this->averageGrade($reports),
                ],
                'items' => $reports->map(fn (GradeReport $report) => ApiPresenter::gradeReport($report))->values()->all(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $scholarship = $request->user()->scholarship;

        if (! $scholarship) {
            return response()->json(['message' => 'No tienes un perfil de becado asignado.'], 403);
        }

        return $this->createForScholarship($request, $scholarship);
    }

    public function adminStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'scholarship_id' => ['required', 'integer', 'exists:scholarships,id'],
        ]);

        $scholarship = Scholarship::findOrFail($validated['scholarship_id']);

        return $this->createForScholarship($request, $scholarship);
    }

    private function createForScholarship(Request $request, Scholarship $scholarship): JsonResponse
    {
        $grades = $request->input('grades');

        if (is_string($grades)) {
            $decoded = json_decode($grades, true);
            $grades = is_array($decoded) ? $decoded : null;
        }

        if (is_array($grades)) {
            $request->merge(['grades' => $grades]);
        }

        $validated = $request->validate([
            'start_month' => ['required', 'integer', 'min:1', 'max:12'],
            'end_month' => ['required', 'integer', 'min:1', 'max:12', 'gte:start_month'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'photo' => ['required', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:5120'],
            'grades' => ['required', 'array', 'min:1'],
            'grades.*.subject' => ['required', 'string', 'max:255'],
            'grades.*.grade' => ['required', 'numeric', 'min:0', 'max:10'],
        ], [
            'start_month.required' => 'Selecciona el mes inicial.',
            'end_month.required' => 'Selecciona el mes final.',
            'end_month.gte' => 'El mes final debe ser igual o posterior al mes inicial.',
            'year.required' => 'Indica el año de la papeleta.',
            'photo.required' => 'La foto de la papeleta es obligatoria.',
            'photo.image' => 'La foto debe ser una imagen válida.',
            'photo.max' => 'La foto no puede exceder los 5MB.',
            'grades.required' => 'Agrega al menos una nota.',
            'grades.min' => 'Agrega al menos una nota.',
            'grades.*.subject.required' => 'El nombre de la materia es obligatorio.',
            'grades.*.grade.required' => 'La nota es obligatoria.',
            'grades.*.grade.numeric' => 'La nota debe ser un número entre 0 y 10.',
            'grades.*.grade.min' => 'La nota debe estar entre 0 y 10.',
            'grades.*.grade.max' => 'La nota debe estar entre 0 y 10.',
        ]);

        $path = $this->storePhoto(
            $request->file('photo'),
            $scholarship->id,
            $validated['start_month'],
            $validated['end_month'],
            $validated['year']
        );

        $report = DB::transaction(function () use ($scholarship, $validated, $path) {
            $report = $scholarship->gradeReports()->create([
                'start_month' => $validated['start_month'],
                'end_month' => $validated['end_month'],
                'year' => $validated['year'],
                'photo' => $path,
            ]);

            foreach ($validated['grades'] as $grade) {
                $report->notes()->create([
                    'subject' => trim($grade['subject']),
                    'grade' => $grade['grade'],
                ]);
            }

            return $report;
        });

        return response()->json([
            'message' => 'Papeleta registrada correctamente.',
            'data' => ApiPresenter::gradeReport($report->load('notes')),
        ], 201);
    }

    public function update(Request $request, GradeReport $gradeReport): JsonResponse
    {
        $scholarship = $request->user()->scholarship;

        if (! $scholarship || (int) $gradeReport->scholarship_id !== (int) $scholarship->id) {
            return response()->json(['message' => 'Papeleta no encontrada.'], 404);
        }

        if (! $gradeReport->is_editable) {
            return response()->json([
                'message' => 'Esta papeleta no se puede editar. El administrador debe habilitarla.',
            ], 403);
        }

        return $this->performUpdate($request, $gradeReport);
    }

    public function adminUpdate(Request $request, GradeReport $gradeReport): JsonResponse
    {
        return $this->performUpdate($request, $gradeReport);
    }

    private function performUpdate(Request $request, GradeReport $gradeReport): JsonResponse
    {
        $grades = $request->input('grades');

        if (is_string($grades)) {
            $decoded = json_decode($grades, true);
            $grades = is_array($decoded) ? $decoded : null;
        }

        if (is_array($grades)) {
            $request->merge(['grades' => $grades]);
        }

        $validated = $request->validate([
            'start_month' => ['required', 'integer', 'min:1', 'max:12'],
            'end_month' => ['required', 'integer', 'min:1', 'max:12', 'gte:start_month'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:5120'],
            'grades' => ['required', 'array', 'min:1'],
            'grades.*.subject' => ['required', 'string', 'max:255'],
            'grades.*.grade' => ['required', 'numeric', 'min:0', 'max:10'],
        ], [
            'start_month.required' => 'Selecciona el mes inicial.',
            'end_month.required' => 'Selecciona el mes final.',
            'end_month.gte' => 'El mes final debe ser igual o posterior al mes inicial.',
            'year.required' => 'Indica el año de la papeleta.',
            'photo.image' => 'La foto debe ser una imagen válida.',
            'photo.max' => 'La foto no puede exceder los 5MB.',
            'grades.required' => 'Agrega al menos una nota.',
            'grades.min' => 'Agrega al menos una nota.',
            'grades.*.subject.required' => 'El nombre de la materia es obligatorio.',
            'grades.*.grade.required' => 'La nota es obligatoria.',
            'grades.*.grade.numeric' => 'La nota debe ser un número entre 0 y 10.',
            'grades.*.grade.min' => 'La nota debe estar entre 0 y 10.',
            'grades.*.grade.max' => 'La nota debe estar entre 0 y 10.',
        ]);

        DB::transaction(function () use ($request, $validated, $gradeReport) {
            $data = [
                'start_month' => $validated['start_month'],
                'end_month' => $validated['end_month'],
                'year' => $validated['year'],
            ];

            if ($request->hasFile('photo')) {
                if ($gradeReport->photo) {
                    Storage::disk('public')->delete($gradeReport->photo);
                }
                $data['photo'] = $this->storePhoto(
                    $request->file('photo'),
                    $gradeReport->scholarship_id,
                    $validated['start_month'],
                    $validated['end_month'],
                    $validated['year']
                );
            }

            $gradeReport->update($data);
            $gradeReport->notes()->delete();

            foreach ($validated['grades'] as $grade) {
                $gradeReport->notes()->create([
                    'subject' => trim($grade['subject']),
                    'grade' => $grade['grade'],
                ]);
            }
        });

        return response()->json([
            'message' => 'Papeleta actualizada correctamente.',
            'data' => ApiPresenter::gradeReport($gradeReport->fresh()->load('notes')),
        ]);
    }

    public function destroy(Request $request, GradeReport $gradeReport): JsonResponse
    {
        $scholarship = $request->user()->scholarship;

        if (! $scholarship || (int) $gradeReport->scholarship_id !== (int) $scholarship->id) {
            return response()->json(['message' => 'Papeleta no encontrada.'], 404);
        }

        if (! $gradeReport->is_editable) {
            return response()->json([
                'message' => 'Esta papeleta no se puede eliminar. El administrador debe habilitarla.',
            ], 403);
        }

        if ($gradeReport->photo) {
            Storage::disk('public')->delete($gradeReport->photo);
        }

        $gradeReport->delete();

        return response()->json(['message' => 'Papeleta eliminada correctamente.']);
    }

    public function toggleEditable(Request $request, GradeReport $gradeReport): JsonResponse
    {
        $validated = $request->validate([
            'editable' => ['required', 'boolean'],
        ]);

        $gradeReport->update(['is_editable' => (bool) $validated['editable']]);

        return response()->json([
            'message' => $gradeReport->is_editable
                ? 'La papeleta ahora es editable.'
                : 'La papeleta ya no es editable.',
            'data' => ApiPresenter::gradeReport($gradeReport->fresh()->load(['notes', 'scholarship'])),
        ]);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'study_level' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $search = trim($validated['search'] ?? '');
        $studyLevel = trim($validated['study_level'] ?? '');
        $perPage = (int) ($validated['per_page'] ?? 20);

        $query = GradeReport::query()
            ->with(['scholarship.community', 'scholarship.project', 'scholarship.user', 'notes'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->whereHas('scholarship', function ($scholarship) use ($search) {
                        $scholarship->where('name', 'like', "%{$search}%")
                            ->orWhere('institution', 'like', "%{$search}%");
                    })->orWhereHas('notes', fn ($notes) => $notes->where('subject', 'like', "%{$search}%"));
                });
            })
            ->when($studyLevel !== '', fn ($query) => $query->whereHas(
                'scholarship',
                fn ($scholarship) => $scholarship->where('study_level', $studyLevel)
            ))
            ->latest();

        $reports = $query->paginate($perPage);

        $levels = Scholarship::query()
            ->whereNotNull('study_level')
            ->where('study_level', '!=', '')
            ->distinct()
            ->orderBy('study_level')
            ->pluck('study_level')
            ->values()
            ->all();

        $allReports = GradeReport::with('notes')->get();

        return response()->json([
            'data' => [
                'summary' => [
                    'total_reports' => $allReports->count(),
                    'total_notes' => $allReports->sum(fn (GradeReport $report) => $report->notes->count()),
                    'average' => $this->averageGrade($allReports),
                    'scholars_with_reports' => $allReports->pluck('scholarship_id')->unique()->count(),
                    'total_scholars' => Scholarship::count(),
                ],
                'study_levels' => $levels,
                'items' => $reports->getCollection()
                    ->map(fn (GradeReport $report) => ApiPresenter::gradeReport($report))
                    ->values()
                    ->all(),
                'meta' => [
                    'current_page' => $reports->currentPage(),
                    'last_page' => $reports->lastPage(),
                    'per_page' => $reports->perPage(),
                    'total' => $reports->total(),
                ],
            ],
        ]);
    }

    private function storePhoto($photo, int $scholarshipId, int $startMonth, int $endMonth, int $year): string
    {
        $fileName = 'papeleta-'
            .$year
            .'-'
            .$startMonth
            .'-'
            .$endMonth
            .'-'
            .now()->timestamp
            .'-'
            .Str::random(4)
            .'.'
            .($photo->getClientOriginalExtension() ?: 'jpg');

        return $photo->storeAs('grades/'.$scholarshipId, $fileName, 'public');
    }

    private function averageGrade($reports): ?float
    {
        $grades = $reports->flatMap(fn (GradeReport $report) => $report->notes->pluck('grade'));

        return $grades->isEmpty() ? null : round((float) $grades->avg(), 2);
    }
}
