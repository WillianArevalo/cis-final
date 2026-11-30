<?php

namespace App\Livewire\Admin\Grades;

use App\Models\GradeNote;
use App\Models\GradeReport;
use App\Models\Scholarship;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class Index extends Component
{
    use WithFileUploads, WithPagination;

    public string $search = '';

    public string $studyLevel = '';

    public int $perPage = 20;

    public array $levels = [];

    public array $scholars = [];

    public array $months = [];

    public bool $showCreate = false;

    public ?int $editingId = null;

    public ?string $editingScholarName = null;

    public ?string $currentPhoto = null;

    public ?int $scholarshipId = null;

    public int $startMonth = 1;

    public int $endMonth = 1;

    public int $year;

    public $photo = null;

    public array $grades = [['subject' => '', 'grade' => '']];

    public function mount(): void
    {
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
        $this->levels = Scholarship::query()
            ->whereNotNull('study_level')
            ->where('study_level', '!=', '')
            ->distinct()
            ->orderBy('study_level')
            ->pluck('study_level')
            ->values()
            ->all();
        $this->scholars = Scholarship::query()
            ->orderBy('name')
            ->get(['id', 'name', 'institution', 'study_level'])
            ->map(fn (Scholarship $scholar) => [
                'id' => $scholar->id,
                'name' => $scholar->name,
                'institution' => $scholar->institution,
                'study_level' => $scholar->study_level,
            ])
            ->all();
    }

    public function openCreate(): void
    {
        $this->reset(
            'scholarshipId',
            'photo',
            'grades',
            'editingId',
            'editingScholarName',
            'currentPhoto'
        );
        $this->startMonth = (int) now()->month;
        $this->endMonth = (int) now()->month;
        $this->year = (int) now()->year;
        $this->grades = [['subject' => '', 'grade' => '']];
        $this->resetValidation();
        $this->showCreate = true;
    }

    public function edit(int $reportId): void
    {
        $report = GradeReport::with(['scholarship', 'notes'])->findOrFail($reportId);

        $this->editingId = $report->id;
        $this->editingScholarName = $report->scholarship?->name;
        $this->scholarshipId = $report->scholarship_id;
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
        $this->showCreate = true;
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

    public function create(): void
    {
        $this->grades = array_values(array_filter(
            $this->grades,
            fn ($grade) => trim((string) ($grade['subject'] ?? '')) !== ''
                || (string) ($grade['grade'] ?? '') !== ''
        ));

        $validated = $this->validate([
            'scholarshipId' => ['required', 'integer', 'exists:scholarships,id'],
            'startMonth' => ['required', 'integer', 'min:1', 'max:12'],
            'endMonth' => ['required', 'integer', 'min:1', 'max:12', 'gte:startMonth'],
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'photo' => [
                $this->editingId ? 'nullable' : 'required',
                'image',
                'mimes:jpeg,png,jpg,gif,webp',
                'max:5120',
            ],
            'grades' => ['required', 'array', 'min:1'],
            'grades.*.subject' => ['required', 'string', 'max:255'],
            'grades.*.grade' => ['required', 'numeric', 'min:0', 'max:10'],
        ], [
            'scholarshipId.required' => 'Selecciona un becado.',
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

            if ($this->editingId) {
                $report = GradeReport::findOrFail($this->editingId);
                $data = [
                    'start_month' => $validated['startMonth'],
                    'end_month' => $validated['endMonth'],
                    'year' => $validated['year'],
                ];

                if (! empty($validated['photo'])) {
                    if ($report->photo) {
                        Storage::disk('public')->delete($report->photo);
                    }

                    $fileName = 'papeleta-'.$validated['year'].'-'.$validated['startMonth'].'-'.$validated['endMonth'].'-'.now()->timestamp.'-'.Str::random(4).'.'.($validated['photo']->getClientOriginalExtension() ?: 'jpg');
                    $data['photo'] = $validated['photo']->storeAs('grades/'.$report->scholarship_id, $fileName, 'public');
                }

                $report->update($data);
                $report->notes()->delete();
            } else {
                $scholarship = Scholarship::findOrFail($validated['scholarshipId']);
                $fileName = 'papeleta-'.$validated['year'].'-'.$validated['startMonth'].'-'.$validated['endMonth'].'-'.now()->timestamp.'-'.Str::random(4).'.'.($validated['photo']->getClientOriginalExtension() ?: 'jpg');
                $path = $validated['photo']->storeAs('grades/'.$scholarship->id, $fileName, 'public');

                $report = $scholarship->gradeReports()->create([
                    'start_month' => $validated['startMonth'],
                    'end_month' => $validated['endMonth'],
                    'year' => $validated['year'],
                    'photo' => $path,
                ]);
            }

            foreach ($validated['grades'] as $grade) {
                $report->notes()->create([
                    'subject' => trim($grade['subject']),
                    'grade' => $grade['grade'],
                ]);
            }

            DB::commit();

            $editing = (bool) $this->editingId;

            $this->showCreate = false;
            $this->reset(
                'photo',
                'scholarshipId',
                'editingId',
                'editingScholarName',
                'currentPhoto'
            );
            $this->grades = [['subject' => '', 'grade' => '']];
            $this->resetValidation();

            Flux::toast(
                heading: $editing ? 'Papeleta actualizada' : 'Papeleta registrada',
                text: $editing
                    ? 'Los cambios se guardaron correctamente.'
                    : 'La papeleta se agregó al becado correctamente.',
                variant: 'success',
            );
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al crear papeleta desde admin', ['error' => $e->getMessage()]);

            Flux::toast(
                heading: 'Error',
                text: 'No se pudo guardar la papeleta.',
                variant: 'danger',
            );
        }
    }

    public function toggleEditable(int $reportId): void
    {
        $report = GradeReport::findOrFail($reportId);
        $report->update(['is_editable' => ! $report->is_editable]);

        Flux::toast(
            heading: $report->is_editable ? 'Papeleta editable' : 'Papeleta bloqueada',
            text: $report->is_editable
                ? 'El becado ya puede editar esta papeleta.'
                : 'El becado ya no puede editar esta papeleta.',
            variant: 'success',
        );
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStudyLevel(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    #[Layout('components.layouts.app')]
    public function render()
    {
        $query = GradeReport::query()
            ->with(['scholarship.community', 'scholarship.project', 'notes'])
            ->when($this->search !== '', function ($query) {
                $search = trim($this->search);
                $query->where(function ($inner) use ($search) {
                    $inner->whereHas('scholarship', function ($scholarship) use ($search) {
                        $scholarship->where('name', 'like', "%{$search}%")
                            ->orWhere('institution', 'like', "%{$search}%");
                    })->orWhereHas('notes', fn ($notes) => $notes->where('subject', 'like', "%{$search}%"));
                });
            })
            ->when($this->studyLevel !== '', fn ($query) => $query->whereHas(
                'scholarship',
                fn ($scholarship) => $scholarship->where('study_level', $this->studyLevel)
            ))
            ->latest();

        $reports = $query->paginate($this->perPage);

        $groups = $reports->getCollection()
            ->groupBy(fn (GradeReport $report) => $report->scholarship?->study_level ?: 'Sin nivel educativo');

        $allReports = GradeReport::with('notes')->get();
        $allNotes = GradeNote::query()->get(['grade']);

        $summary = [
            'total_reports' => $allReports->count(),
            'total_notes' => $allNotes->count(),
            'average' => $allNotes->isEmpty() ? null : round((float) $allNotes->avg('grade'), 2),
            'scholars_with_reports' => $allReports->pluck('scholarship_id')->unique()->count(),
            'total_scholars' => Scholarship::count(),
        ];

        return view('livewire.admin.grades.index', [
            'reports' => $reports,
            'groups' => $groups,
            'summary' => $summary,
        ]);
    }
}
