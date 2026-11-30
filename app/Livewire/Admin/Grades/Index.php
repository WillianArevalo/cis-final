<?php

namespace App\Livewire\Admin\Grades;

use App\Models\GradeNote;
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
        $query = GradeNote::query()
            ->with(['scholarship.community', 'scholarship.project'])
            ->when($this->search !== '', function ($query) {
                $search = trim($this->search);
                $query->where(function ($inner) use ($search) {
                    $inner->where('subject', 'like', "%{$search}%")
                        ->orWhereHas('scholarship', function ($scholarship) use ($search) {
                            $scholarship->where('name', 'like', "%{$search}%")
                                ->orWhere('institution', 'like', "%{$search}%");
                        });
                });
            })
            ->when($this->studyLevel !== '', fn ($query) => $query->whereHas(
                'scholarship',
                fn ($scholarship) => $scholarship->where('study_level', $this->studyLevel)
            ))
            ->latest();

        $notes = $query->paginate($this->perPage);

        $groups = $notes->getCollection()
            ->groupBy(fn (GradeNote $note) => $note->scholarship?->study_level ?: 'Sin nivel educativo');

        $summary = [
            'total_notes' => GradeNote::count(),
            'average' => GradeNote::avg('grade'),
            'scholars_with_notes' => GradeNote::query()->distinct()->count('scholarship_id'),
            'total_scholars' => Scholarship::count(),
        ];

        return view('livewire.admin.grades.index', [
            'notes' => $notes,
            'groups' => $groups,
            'summary' => $summary,
        ]);
    }
}
