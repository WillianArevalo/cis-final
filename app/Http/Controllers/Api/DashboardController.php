<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\Project;
use App\Models\Report;
use App\Models\Scholarship;
use App\Support\ApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    public function index(): JsonResponse
    {
        $now = now()->locale('es');
        $monthName = $now->monthName;
        $monthKey = Str::lower($monthName);

        $projects = Project::with([
            'community',
            'sentBy',
            'specificObjetives',
            'scholarships.community',
            'scholarships.user',
            'reports' => fn ($query) => $query->where('month', $monthKey),
        ])->orderBy('name')->get();

        $projectsWithReport = $projects
            ->filter(fn (Project $project) => $project->reports->isNotEmpty())
            ->count();

        $projectsWithoutReport = $projects
            ->filter(function (Project $project) use ($monthKey) {
                return $project->reports->isEmpty()
                    && ! in_array($monthKey, array_map('strtolower', $project->non_required_months ?? []), true);
            })
            ->count();

        $stats = [
            'projects' => $projects->count(),
            'communities' => Community::count(),
            'scholarships' => Scholarship::count(),
            'reports_this_month' => Report::where('month', $monthKey)->count(),
            'projects_with_report' => $projectsWithReport,
            'projects_without_report' => $projectsWithoutReport,
        ];

        return response()->json([
            'data' => [
                'current_month' => ucfirst($monthName),
                'month_key' => $monthKey,
                'year' => (int) $now->year,
                'stats' => $stats,
                'projects' => $projects->map(function (Project $project) {
                    $report = $project->reports->first();

                    return ApiPresenter::project($project, $report);
                })->values()->all(),
            ],
        ]);
    }
}
