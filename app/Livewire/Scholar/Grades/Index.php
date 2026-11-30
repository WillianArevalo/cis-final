<?php

namespace App\Livewire\Scholar\Grades;

use App\Models\GradeNote;
use Flux\Flux;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

class Index extends Component
{
    use WithFileUploads;

    public $scholarship = null;

    public string $subject = '';

    public $grade = null;

    public $photo = null;

    public bool $showDelete = false;

    public ?int $deletingId = null;

    public function mount(): void
    {
        $this->scholarship = auth()->user()?->scholarship;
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

        $validated = $this->validate([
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

        try {
            $fileName = Str::slug($validated['subject']).'-'.now()->timestamp.'.'.($validated['photo']->getClientOriginalExtension() ?: 'jpg');
            $path = $validated['photo']->storeAs('grades/'.$this->scholarship->id, $fileName, 'public');

            $this->scholarship->gradeNotes()->create([
                'subject' => trim($validated['subject']),
                'grade' => $validated['grade'],
                'photo' => $path,
            ]);

            $this->reset('subject', 'grade', 'photo');
            $this->resetValidation();

            Flux::toast(
                heading: 'Nota registrada',
                text: 'Tu nota se guardó correctamente.',
                variant: 'success',
            );
        } catch (\Exception $e) {
            Log::error('Error al guardar nota', ['error' => $e->getMessage()]);

            Flux::toast(
                heading: 'Error',
                text: 'No se pudo guardar la nota. Intenta de nuevo.',
                variant: 'danger',
            );
        }
    }

    public function confirmDelete(int $noteId): void
    {
        $this->deletingId = $noteId;
        $this->showDelete = true;
    }

    public function delete(): void
    {
        if (! $this->deletingId || ! $this->scholarship) {
            return;
        }

        $note = GradeNote::where('scholarship_id', $this->scholarship->id)
            ->findOrFail($this->deletingId);

        if ($note->photo) {
            Storage::disk('public')->delete($note->photo);
        }

        $note->delete();

        $this->showDelete = false;
        $this->deletingId = null;

        Flux::toast(
            heading: 'Nota eliminada',
            text: 'La nota se eliminó correctamente.',
            variant: 'success',
        );
    }

    #[Layout('components.layouts.scholar')]
    public function render()
    {
        $notes = $this->scholarship
            ? $this->scholarship->gradeNotes()->latest()->get()
            : collect();

        return view('livewire.scholar.grades.index', [
            'notes' => $notes,
            'average' => $notes->isEmpty() ? null : round((float) $notes->avg('grade'), 2),
        ]);
    }
}
