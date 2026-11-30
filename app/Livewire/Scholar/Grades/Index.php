<?php

namespace App\Livewire\Scholar\Grades;

use App\Models\GradeReport;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

class Index extends Component
{
    use WithFileUploads;

    public $scholarship = null;

    public int $startMonth;

    public int $endMonth;

    public int $year;

    public $photo = null;

    public array $grades = [['subject' => '', 'grade' => '']];

    public ?int $editingId = null;

    public ?string $currentPhoto = null;

    public array $months = [];

    public bool $showDelete = false;

    public ?int $deletingId = null;

    public function mount(): void
    {
        $this->scholarship = auth()->user()?->scholarship;
        $current = (int) now()->month;
        $this->startMonth = $current;
        $this->endMonth = $current;
        $this->year = (int) now()->year;
        $this->months = collect(range(1, 12))
            ->mapWithKeys(function (int $month) {
                $name = now()->setDate((int) now()->year, $month, 1)->locale('es')->monthName;

                return [$month => ucfirst($name)];
            })
            ->all();
    }

    public function addGradeRow(): void
    {
        $this->grades[] = ['subject' => '', 'grade' => ''];
    }

    public function removeGradeRow(int $index): void
    {
        if (count($this->grades) <= 1) {
            return;
        }

        unset($this->grades[$index]);
        $this->grades = array_values($this->grades);
    }

    public function edit(int $reportId): void
    {
        if (! $this->scholarship) {
            return;
        }

        $report = $this->scholarship->gradeReports()
            ->with('notes')
            ->findOrFail($reportId);

        if (! $report->is_editable) {
            Flux::toast(
                heading: 'Papeleta bloqueada',
                text: 'El administrador debe habilitar la edición de esta papeleta.',
                variant: 'danger',
            );

            return;
        }

        $this->editingId = $report->id;
        $this->startMonth = $report->start_month;
        $this->endMonth = $report->end_month;
        $this->year = $report->year;
        $this->currentPhoto = $report->photo;
        $this->photo = null;
        $this->grades = $report->notes
            ->map(fn ($note) => [
                'subject' => $note->subject,
                'grade' => (string) $note->grade,
            ])
            ->values()
            ->all();

        if (count($this->grades) === 0) {
            $this->grades = [['subject' => '', 'grade' => '']];
        }

        $this->resetValidation();
    }

    public function cancelEdit(): void
    {
        $this->reset('editingId', 'currentPhoto', 'photo');
        $this->grades = [['subject' => '', 'grade' => '']];
        $this->resetValidation();
    }

    public function save(): void
    {
        if (! $this->scholarship) {
            Flux::toast(
                heading: 'Sin perfil de becado',
                text: 'No tienes un perfil de becado asociado a tu cuenta.',
                variant: 'danger',
            );

            return;
        }

        $editing = null;

        if ($this->editingId) {
            $editing = $this->scholarship->gradeReports()->findOrFail($this->editingId);

            if (! $editing->is_editable) {
                $this->cancelEdit();

                Flux::toast(
                    heading: 'Papeleta bloqueada',
                    text: 'El administrador debe habilitar la edición de esta papeleta.',
                    variant: 'danger',
                );

                return;
            }
        }

        $this->grades = array_values(array_filter(
            $this->grades,
            fn ($grade) => trim((string) ($grade['subject'] ?? '')) !== ''
                || (string) ($grade['grade'] ?? '') !== ''
        ));

        $validated = $this->validate([
            'startMonth' => ['required', 'integer', 'min:1', 'max:12'],
            'endMonth' => ['required', 'integer', 'min:1', 'max:12', 'gte:startMonth'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'photo' => [
                $editing ? 'nullable' : 'required',
                'image',
                'mimes:jpeg,png,jpg,gif,webp',
                'max:5120',
            ],
            'grades' => ['required', 'array', 'min:1'],
            'grades.*.subject' => ['required', 'string', 'max:255'],
            'grades.*.grade' => ['required', 'numeric', 'min:0', 'max:10'],
        ], [
            'startMonth.required' => 'Selecciona el mes inicial.',
            'endMonth.required' => 'Selecciona el mes final.',
            'endMonth.gte' => 'El mes final debe ser igual o posterior al mes inicial.',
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

        try {
            DB::beginTransaction();

            $data = [
                'start_month' => $validated['startMonth'],
                'end_month' => $validated['endMonth'],
                'year' => $validated['year'],
            ];

            if (! empty($validated['photo'])) {
                if ($editing?->photo) {
                    Storage::disk('public')->delete($editing->photo);
                }

                $fileName = 'papeleta-'.$validated['year'].'-'.$validated['startMonth'].'-'.$validated['endMonth'].'-'.now()->timestamp.'-'.Str::random(4).'.'.($validated['photo']->getClientOriginalExtension() ?: 'jpg');
                $data['photo'] = $validated['photo']->storeAs('grades/'.$this->scholarship->id, $fileName, 'public');
            }

            if ($editing) {
                $editing->update($data);
                $editing->notes()->delete();
                $report = $editing;
            } else {
                $report = $this->scholarship->gradeReports()->create($data);
            }

            foreach ($validated['grades'] as $grade) {
                $report->notes()->create([
                    'subject' => trim($grade['subject']),
                    'grade' => $grade['grade'],
                ]);
            }

            DB::commit();

            $this->reset('photo', 'editingId', 'currentPhoto');
            $this->grades = [['subject' => '', 'grade' => '']];
            $this->resetValidation();

            Flux::toast(
                heading: $editing ? 'Papeleta actualizada' : 'Papeleta registrada',
                text: $editing
                    ? 'Los cambios se guardaron correctamente.'
                    : 'Las notas se guardaron correctamente.',
                variant: 'success',
            );
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al guardar papeleta', ['error' => $e->getMessage()]);

            Flux::toast(
                heading: 'Error',
                text: 'No se pudo guardar la papeleta. Intenta de nuevo.',
                variant: 'danger',
            );
        }
    }

    public function confirmDelete(int $reportId): void
    {
        $this->deletingId = $reportId;
        $this->showDelete = true;
    }

    public function delete(): void
    {
        if (! $this->deletingId || ! $this->scholarship) {
            return;
        }

        $report = GradeReport::where('scholarship_id', $this->scholarship->id)
            ->findOrFail($this->deletingId);

        if (! $report->is_editable) {
            $this->showDelete = false;
            $this->deletingId = null;

            Flux::toast(
                heading: 'Papeleta bloqueada',
                text: 'El administrador debe habilitarla antes de eliminarla.',
                variant: 'danger',
            );

            return;
        }

        if ($report->photo) {
            Storage::disk('public')->delete($report->photo);
        }

        $report->delete();

        $this->showDelete = false;
        $this->deletingId = null;

        Flux::toast(
            heading: 'Papeleta eliminada',
            text: 'La papeleta y sus notas se eliminaron correctamente.',
            variant: 'success',
        );
    }

    #[Layout('components.layouts.scholar')]
    public function render()
    {
        $reports = $this->scholarship
            ? $this->scholarship->gradeReports()->with('notes')->latest()->get()
            : collect();

        $allGrades = $reports->flatMap(fn (GradeReport $report) => $report->notes->pluck('grade'));

        return view('livewire.scholar.grades.index', [
            'reports' => $reports,
            'average' => $allGrades->isEmpty() ? null : round((float) $allGrades->avg(), 2),
            'totalGrades' => $allGrades->count(),
        ]);
    }
}
