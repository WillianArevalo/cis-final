<?php

namespace App\Livewire\Admin\Reports;

use App\Models\Project;
use App\Models\Report;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Component;

class Index extends Component
{
    public $project = null;

    public array $months = [];

    public array $nonRequiredMonths = [];

    public $showDelete = false;

    public $reportToDelete = null;

    public function mount($projectId)
    {
        $this->project = Project::findOrFail($projectId);
        $this->months = collect(range(1, 12))
            ->mapWithKeys(function (int $month) {
                $name = now()->setDate((int) now()->year, $month, 1)->locale('es')->monthName;

                return [strtolower($name) => ucfirst($name)];
            })
            ->all();
        $this->nonRequiredMonths = array_values($this->project->non_required_months ?? []);
    }

    public function saveNonRequiredMonths(): void
    {
        $this->validate([
            'nonRequiredMonths' => ['array'],
            'nonRequiredMonths.*' => ['string', 'in:'.implode(',', array_keys($this->months))],
        ], [
            'nonRequiredMonths.*.in' => 'Uno de los meses seleccionados no es válido.',
        ]);

        $this->project->update([
            'non_required_months' => array_values(array_unique($this->nonRequiredMonths)),
        ]);

        Flux::toast(
            heading: 'Meses actualizados',
            text: 'Los meses sin reporte obligatorio se guardaron correctamente.',
            variant: 'success',
        );
    }

    public function makeEditable($reportId)
    {
        try {
            DB::beginTransaction();
            $report = Report::findOrFail($reportId);
            $report->is_editable = true;
            $report->save();
            DB::commit();
            Flux::toast(
                heading: 'Reporte editable',
                text: 'El reporte ahora es editable.',
                variant: 'success',
            );
        } catch (\Exception $e) {
            DB::rollBack();
            Flux::toast(
                heading: 'Error',
                text: 'No se pudo hacer el reporte editable.',
                variant: 'danger',
            );
        }
    }

    public function makeNonEditable($reportId)
    {
        try {
            DB::beginTransaction();
            $report = Report::findOrFail($reportId);
            $report->is_editable = false;
            $report->save();
            DB::commit();
            Flux::toast(
                heading: 'Reporte no editable',
                text: 'El reporte ya no es editable.',
                variant: 'success',
            );
        } catch (\Exception $e) {
            DB::rollBack();
            Flux::toast(
                heading: 'Error',
                text: 'No se pudo quitar la editabilidad del reporte.',
                variant: 'danger',
            );
        }
    }

    public function confirmDelete($reportId)
    {
        $this->reportToDelete = $reportId;
        $this->showDelete = true;
    }

    public function deleteReport()
    {
        try {
            DB::beginTransaction();
            $report = Report::findOrFail($this->reportToDelete);

            if ($report->images()->count() > 0) {
                foreach ($report->images as $image) {
                    if ($image->path && Storage::disk('public')->exists($image->path)) {
                        Storage::disk('public')->delete($image->path);
                    }
                }
            }

            $report->delete();
            DB::commit();
            Flux::toast(
                heading: 'Reporte eliminado',
                text: 'El reporte ha sido eliminado exitosamente.',
                variant: 'success',
            );
        } catch (\Exception $e) {
            DB::rollBack();
            Flux::toast(
                heading: 'Error',
                text: 'No se pudo eliminar el reporte.',
                variant: 'danger',
            );
        } finally {
            $this->showDelete = false;
            $this->reportToDelete = null;
        }
    }

    #[Layout('components.layouts.app')]
    public function render()
    {
        return view('livewire.admin.reports.index', [
            'project' => $this->project,
        ]);
    }
}
