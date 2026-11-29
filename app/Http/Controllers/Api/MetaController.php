<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\Project;
use App\Models\Scholarship;
use App\Models\User;
use App\Support\ApiPresenter;
use Illuminate\Http\JsonResponse;

class MetaController extends Controller
{
    public function bootstrap(): JsonResponse
    {
        $user = request()->user();

        $communities = Community::orderBy('name')->get()
            ->map(fn (Community $community) => ApiPresenter::community($community))
            ->values()
            ->all();

        $projects = Project::orderBy('name')->get(['id', 'name', 'community_id', 'accept'])
            ->map(fn (Project $project) => [
                'id' => $project->id,
                'name' => $project->name,
                'community_id' => $project->community_id,
                'accept' => (bool) $project->accept,
            ])->values()->all();

        $scholars = Scholarship::with(['community', 'project', 'user'])
            ->orderBy('name')
            ->get()
            ->map(fn (Scholarship $scholarship) => ApiPresenter::scholarship($scholarship))
            ->values()
            ->all();

        $users = User::orderBy('name')
            ->get(['id', 'name', 'email', 'role'])
            ->map(fn (User $model) => [
                'id' => $model->id,
                'name' => $model->name,
                'email' => $model->email,
                'role' => $model->role,
            ])->values()->all();

        $months = collect(range(1, 12))->map(function (int $month) {
            $date = now()->setDate((int) now()->year, $month, 1)->locale('es');

            return [
                'number' => $month,
                'name' => $date->monthName,
                'label' => ucfirst($date->monthName),
                'key' => \Illuminate\Support\Str::lower($date->monthName),
            ];
        })->all();

        return response()->json([
            'data' => [
                'communities' => $communities,
                'projects' => $projects,
                'scholars' => $scholars,
                'users' => $user?->role === 'admin' ? $users : [],
                'months' => $months,
                'current_month' => ucfirst(now()->locale('es')->monthName),
                'current_month_key' => \Illuminate\Support\Str::lower(now()->locale('es')->monthName),
                'institutions' => AuthController::institutions(),
                'study_levels' => AuthController::studyLevels(),
                'academic_levels' => AuthController::academicLevels(),
            ],
        ]);
    }

    public function scholar(): JsonResponse
    {
        $user = request()->user();
        $scholarship = $user?->scholarship;

        return response()->json([
            'data' => [
                'communities' => Community::orderBy('name')->get()
                    ->map(fn (Community $community) => ApiPresenter::community($community))
                    ->values()
                    ->all(),
                'scholarship' => $scholarship
                    ? ApiPresenter::scholarship($scholarship->load(['community', 'project', 'user']))
                    : null,
                'current_month' => ucfirst(now()->locale('es')->monthName),
                'current_month_key' => \Illuminate\Support\Str::lower(now()->locale('es')->monthName),
                'institutions' => AuthController::institutions(),
                'study_levels' => AuthController::studyLevels(),
                'academic_levels' => AuthController::academicLevels(),
            ],
        ]);
    }
}
