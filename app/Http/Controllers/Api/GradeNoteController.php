<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GradeNote;
use App\Models\Scholarship;
use App\Support\ApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class GradeNoteController extends Controller
{
    public function scholarIndex(Request $request): JsonResponse
    {
        $scholarship = $request->user()->scholarship;

        if (! $scholarship) {
            return response()->json([
                'data' => [
                    'scholarship' => null,
                    'summary' => [
                        'total' => 0,
                        'average' => null,
                    ],
                    'items' => [],
                ],
            ]);
        }

        $notes = $scholarship->gradeNotes()->latest()->get();

        return response()->json([
            'data' => [
                'scholarship' => ApiPresenter::scholarship($scholarship->load(['community', 'project', 'user'])),
                'summary' => [
                    'total' => $notes->count(),
                    'average' => $notes->isEmpty() ? null : round((float) $notes->avg('grade'), 2),
                ],
                'items' => $notes->map(fn (GradeNote $note) => ApiPresenter::gradeNote($note))->values()->all(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $scholarship = $request->user()->scholarship;

        if (! $scholarship) {
            return response()->json(['message' => 'No tienes un perfil de becado asignado.'], 403);
        }

        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'grade' => ['required', 'numeric', 'min:0', 'max:10'],
            'photo' => ['required', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:5120'],
        ], [
            'subject.required' => 'El nombre de la materia es obligatorio.',
            'grade.required' => 'La nota es obligatoria.',
            'grade.numeric' => 'La nota debe ser un número entre 0 y 10.',
            'grade.min' => 'La nota debe estar entre 0 y 10.',
            'grade.max' => 'La nota debe estar entre 0 y 10.',
            'photo.required' => 'La foto de la nota es obligatoria.',
            'photo.image' => 'La foto debe ser una imagen válida.',
            'photo.max' => 'La foto no puede exceder los 5MB.',
        ]);

        $photo = $request->file('photo');
        $fileName = Str::slug($validated['subject']).'-'.now()->timestamp.'-'.Str::random(4).'.'.($photo->getClientOriginalExtension() ?: 'jpg');
        $path = $photo->storeAs('grades/'.$scholarship->id, $fileName, 'public');

        $note = $scholarship->gradeNotes()->create([
            'subject' => trim($validated['subject']),
            'grade' => $validated['grade'],
            'photo' => $path,
        ]);

        return response()->json([
            'message' => 'Nota registrada correctamente.',
            'data' => ApiPresenter::gradeNote($note),
        ], 201);
    }

    public function destroy(Request $request, GradeNote $gradeNote): JsonResponse
    {
        $scholarship = $request->user()->scholarship;

        if (! $scholarship || (int) $gradeNote->scholarship_id !== (int) $scholarship->id) {
            return response()->json(['message' => 'Nota no encontrada.'], 404);
        }

        if ($gradeNote->photo) {
            Storage::disk('public')->delete($gradeNote->photo);
        }

        $gradeNote->delete();

        return response()->json(['message' => 'Nota eliminada correctamente.']);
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

        $query = GradeNote::query()
            ->with(['scholarship.community', 'scholarship.project', 'scholarship.user'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('subject', 'like', "%{$search}%")
                        ->orWhereHas('scholarship', function ($scholarship) use ($search) {
                            $scholarship->where('name', 'like', "%{$search}%")
                                ->orWhere('institution', 'like', "%{$search}%");
                        });
                });
            })
            ->when($studyLevel !== '', fn ($query) => $query->whereHas(
                'scholarship',
                fn ($scholarship) => $scholarship->where('study_level', $studyLevel)
            ))
            ->latest();

        $notes = $query->paginate($perPage);

        $allNotes = GradeNote::query();
        $summaryNotes = $allNotes->get(['grade', 'scholarship_id']);

        $levels = Scholarship::query()
            ->whereNotNull('study_level')
            ->where('study_level', '!=', '')
            ->distinct()
            ->orderBy('study_level')
            ->pluck('study_level')
            ->values()
            ->all();

        return response()->json([
            'data' => [
                'summary' => [
                    'total_notes' => $summaryNotes->count(),
                    'average' => $summaryNotes->isEmpty() ? null : round((float) $summaryNotes->avg('grade'), 2),
                    'scholars_with_notes' => $summaryNotes->pluck('scholarship_id')->unique()->count(),
                    'total_scholars' => Scholarship::count(),
                ],
                'study_levels' => $levels,
                'items' => $notes->getCollection()
                    ->map(fn (GradeNote $note) => ApiPresenter::gradeNote($note))
                    ->values()
                    ->all(),
                'meta' => [
                    'current_page' => $notes->currentPage(),
                    'last_page' => $notes->lastPage(),
                    'per_page' => $notes->perPage(),
                    'total' => $notes->total(),
                ],
            ],
        ]);
    }
}
