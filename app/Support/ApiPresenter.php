<?php

namespace App\Support;

use App\Models\Community;
use App\Models\GradeReport;
use App\Models\Project;
use App\Models\Report;
use App\Models\Scholarship;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;

class ApiPresenter
{
    public const REQUIRED_PROJECT_FIELDS = [
        'name' => 'Nombre del proyecto social',
        'slug' => 'Identificador del proyecto',
        'community_id' => 'Comunidad',
        'document' => 'Documento del proyecto',
        'sent_by' => 'Usuario que registró el proyecto',
        'benefited_population' => 'Población beneficiada',
        'general_objective' => 'Objetivo general',
        'justification' => 'Justificación',
        'location' => 'Enlace de ubicación',
        'map' => 'Imagen del mapa',
        'contextualization' => 'Contextualización',
        'description_activities' => 'Descripción de actividades',
        'projections' => 'Proyecciones',
        'challenges' => 'Desafíos',
        'schedule' => 'Cronograma',
    ];

    public static function media(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        $encoded = implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));

        return request()->getSchemeAndHttpHost().'/storage/'.$encoded;
    }

    public static function user(User $user): array
    {
        $scholarship = $user->relationLoaded('scholarship') ? $user->scholarship : null;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'initials' => $user->initials(),
            'email_verified' => (bool) $user->email_verified_at,
            'scholarship' => $scholarship ? self::scholarship($scholarship) : null,
            'created_at' => optional($user->created_at)?->toIso8601String(),
        ];
    }

    public static function community(Community $community): array
    {
        return [
            'id' => $community->id,
            'name' => $community->name,
        ];
    }

    public static function scholarship(Scholarship $scholarship): array
    {
        return [
            'id' => $scholarship->id,
            'name' => $scholarship->name,
            'photo' => self::media($scholarship->photo),
            'institution' => $scholarship->institution,
            'academic_level' => $scholarship->academic_level,
            'career' => $scholarship->career,
            'study_level' => $scholarship->study_level,
            'phone' => $scholarship->phone,
            'type' => $scholarship->type,
            'community_id' => $scholarship->community_id,
            'community' => $scholarship->relationLoaded('community') && $scholarship->community
                ? self::community($scholarship->community)
                : null,
            'project_id' => $scholarship->project_id,
            'project' => $scholarship->relationLoaded('project') && $scholarship->project
                ? [
                    'id' => $scholarship->project->id,
                    'name' => $scholarship->project->name,
                    'accept' => (bool) $scholarship->project->accept,
                ]
                : null,
            'user_id' => $scholarship->user_id,
            'user' => $scholarship->relationLoaded('user') && $scholarship->user
                ? [
                    'id' => $scholarship->user->id,
                    'name' => $scholarship->user->name,
                    'email' => $scholarship->user->email,
                ]
                : null,
            'created_at' => optional($scholarship->created_at)?->toIso8601String(),
        ];
    }

    public static function project(Project $project, ?Report $reportOfMonth = null): array
    {
        $missing = self::missingProjectFields($project);

        $data = [
            'id' => $project->id,
            'name' => $project->name,
            'slug' => $project->slug,
            'community_id' => $project->community_id,
            'community' => $project->relationLoaded('community') && $project->community
                ? self::community($project->community)
                : null,
            'accept' => (bool) $project->accept,
            'non_required_months' => array_values($project->non_required_months ?? []),
            'sent_by' => $project->relationLoaded('sentBy') && $project->sentBy
                ? [
                    'id' => $project->sentBy->id,
                    'name' => $project->sentBy->name,
                ]
                : null,
            'benefited_population' => $project->benefited_population,
            'general_objective' => $project->general_objective,
            'justification' => $project->justification,
            'location' => $project->location,
            'contextualization' => $project->contextualization,
            'description_activities' => $project->description_activities,
            'projections' => $project->projections,
            'challenges' => $project->challenges,
            'files' => [
                'document' => self::media($project->document),
                'map' => self::media($project->map),
                'schedule' => self::media($project->schedule),
            ],
            'specific_objectives' => $project->relationLoaded('specificObjetives')
                ? $project->specificObjetives->map(fn ($objective) => [
                    'id' => $objective->id,
                    'text' => $objective->specific_objective,
                ])->values()->all()
                : [],
            'missing_fields' => $missing,
            'is_complete' => count($missing) === 0,
            'created_at' => optional($project->created_at)?->toIso8601String(),
            'updated_at' => optional($project->updated_at)?->toIso8601String(),
        ];

        if ($project->relationLoaded('scholarships')) {
            $data['scholarships_count'] = $project->scholarships->count();
            $data['scholarships'] = $project->scholarships
                ->map(fn (Scholarship $scholarship) => self::scholarship($scholarship))
                ->values()
                ->all();
        }

        if ($project->relationLoaded('reports')) {
            $data['reports'] = $project->reports
                ->map(fn (Report $report) => self::reportSummary($report))
                ->values()
                ->all();
        }

        if ($reportOfMonth) {
            $data['report_of_month'] = self::reportSummary($reportOfMonth);
        }

        return $data;
    }

    public static function reportSummary(Report $report): array
    {
        return [
            'id' => $report->id,
            'month' => $report->month,
            'month_label' => ucfirst((string) $report->month),
            'theme' => $report->theme,
            'number_participants' => (int) $report->number_participants,
            'is_editable' => (bool) $report->is_editable,
            'date' => optional($report->date)?->format('Y-m-d'),
            'date_text' => self::dateText($report),
            'created_at' => optional($report->created_at)?->toIso8601String(),
        ];
    }

    public static function report(Report $report): array
    {
        $data = self::reportSummary($report);

        $data['description'] = $report->description;
        $data['obstacles'] = $report->obstacles;
        $data['project_id'] = $report->project_id;
        $data['project'] = $report->relationLoaded('project') && $report->project
            ? self::project($report->project)
            : null;
        $data['sent_by'] = $report->relationLoaded('user') && $report->user
            ? [
                'id' => $report->user->id,
                'name' => $report->user->name,
                'email' => $report->user->email,
                'photo' => $report->user->relationLoaded('scholarship') && $report->user->scholarship
                    ? self::media($report->user->scholarship->photo)
                    : null,
            ]
            : null;
        $data['images'] = $report->relationLoaded('images')
            ? $report->images->map(fn ($image) => [
                'id' => $image->id,
                'path' => $image->path,
                'url' => self::media($image->path),
            ])->values()->all()
            : [];
        $data['assists'] = $report->relationLoaded('assists')
            ? $report->assists->map(fn ($assist) => [
                'id' => $assist->id,
                'scholarship_id' => $assist->scholarship_id,
                'name' => $assist->relationLoaded('scholarship') && $assist->scholarship
                    ? $assist->scholarship->name
                    : null,
            ])->values()->all()
            : [];

        return $data;
    }

    public static function gradeReport(GradeReport $report): array
    {
        $report->loadMissing([
            'scholarship.community',
            'scholarship.project',
            'scholarship.user',
            'notes',
        ]);

        $notes = $report->notes;
        $average = $notes->isEmpty() ? null : round((float) $notes->avg('grade'), 2);

        return [
            'id' => $report->id,
            'scholarship_id' => $report->scholarship_id,
            'start_month' => (int) $report->start_month,
            'end_month' => (int) $report->end_month,
            'year' => (int) $report->year,
            'period_type' => self::gradePeriodType((int) $report->start_month, (int) $report->end_month),
            'period_label' => self::gradePeriodLabel((int) $report->start_month, (int) $report->end_month, (int) $report->year),
            'photo' => self::media($report->photo),
            'is_editable' => (bool) $report->is_editable,
            'average' => $average,
            'grades_count' => $notes->count(),
            'grades' => $notes->map(fn ($note) => [
                'id' => $note->id,
                'subject' => $note->subject,
                'grade' => (float) $note->grade,
            ])->values()->all(),
            'created_at' => optional($report->created_at)?->toIso8601String(),
            'scholarship' => $report->scholarship
                ? self::scholarship($report->scholarship)
                : null,
        ];
    }

    public static function gradePeriodType(int $startMonth, int $endMonth): string
    {
        return match ($endMonth - $startMonth + 1) {
            1 => 'Mensual',
            2 => 'Bimestral',
            3 => 'Trimestral',
            4 => 'Cuatrimestral',
            5 => 'Quinquemestral',
            6 => 'Semestral',
            12 => 'Anual',
            default => 'Personalizado',
        };
    }

    public static function gradePeriodLabel(int $startMonth, int $endMonth, int $year): string
    {
        $start = ucfirst((string) now()->setDate($year, $startMonth, 1)->locale('es')->monthName);
        $end = ucfirst((string) now()->setDate($year, $endMonth, 1)->locale('es')->monthName);

        return $start === $end
            ? $start.' '.$year
            : $start.' – '.$end.' '.$year;
    }

    public static function paginated(LengthAwarePaginator $paginator, callable $mapper): array
    {
        return [
            'items' => collect($paginator->items())->map($mapper)->values()->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
        ];
    }

    public static function missingProjectFields(Project $project): array
    {
        $missing = [];
        $fileFields = ['document', 'schedule', 'map'];

        foreach (self::REQUIRED_PROJECT_FIELDS as $field => $label) {
            $value = $project->{$field};

            if (in_array($field, $fileFields, true)) {
                if (blank($value) || ! Storage::disk('public')->exists($value)) {
                    $missing[] = $label;
                }

                continue;
            }

            if ($field === 'location') {
                if (blank($value) || ! filter_var($value, FILTER_VALIDATE_URL)) {
                    $missing[] = $label;
                }

                continue;
            }

            if (is_null($value) || (is_string($value) && trim($value) === '')) {
                $missing[] = $label;
            }
        }

        return $missing;
    }

    public static function dateText(Report $report): ?string
    {
        if (! $report->date) {
            return null;
        }

        return $report->date->copy()->locale('es')->translatedFormat('d \d\e F \d\e Y h:i a');
    }
}
