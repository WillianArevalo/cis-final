<?php

namespace App\Livewire\Admin\Grades;

use App\Models\GradeNote;
use App\Models\GradeReport;
use App\Models\Scholarship;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $studyLevel = '';

    public int $perPage = 20;

    public array $levels = [];

    public function mount(): void
    {
        $this->levels = Scholarship::query()
            ->whereNotNull('study_level')
            ->where('study_level', '!=', '')
            ->distinct()
            ->orderBy('study_level')
            ->pluck('study_level')
            ->values()
            ->all();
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
