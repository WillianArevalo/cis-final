<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Report;
use App\Support\ApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AdminReportController extends Controller
{
    public function index(Project $project): JsonResponse
    {
        $project->load(['community', 'scholarships.community', 'scholarships.user']);

        $reports = $project->reports()
            ->with(['user.scholarship'])
            ->orderByDesc('date')
            ->get()
            ->map(fn (Report $report) => [
                ...ApiPresenter::reportSummary($report),
                'sent_by' => [
                    'id' => $report->user?->id,
                    'name' => $report->user?->name,
                    'photo' => $report->user?->scholarship
                        ? ApiPresenter::media($report->user->scholarship->photo)
                        : null,
                ],
            ])
            ->values()
            ->all();

        return response()->json([
            'data' => [
                'project' => ApiPresenter::project($project),
                'reports' => $reports,
            ],
        ]);
    }

    public function show(Report $report): JsonResponse
    {
        $report->load([
            'project.community',
            'project.scholarships.community',
            'project.scholarships.user',
            'user.scholarship',
            'images',
            'assists.scholarship',
        ]);

        return response()->json(['data' => ApiPresenter::report($report)]);
    }

    public function toggleEditable(Request $request, Report $report): JsonResponse
    {
        $validated = $request->validate([
            'editable' => ['required', 'boolean'],
        ]);

        $report->update(['is_editable' => (bool) $validated['editable']]);

        return response()->json([
            'message' => $report->is_editable
                ? 'El reporte ahora es editable.'
                : 'El reporte ya no es editable.',
            'data' => ApiPresenter::reportSummary($report->fresh()),
        ]);
    }

    public function destroy(Report $report): JsonResponse
    {
        DB::transaction(function () use ($report) {
            foreach ($report->images as $image) {
                if ($image->path) {
                    Storage::disk('public')->delete($image->path);
                }
            }

            $report->delete();
        });

        return response()->json(['message' => 'Reporte eliminado correctamente.']);
    }
}
