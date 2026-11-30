@push('title', 'Notas de becados')
<div class="flex flex-col gap-6">
    <div class="space-y-1">
        <flux:heading size="xl">Notas de becados</flux:heading>
        <flux:text class="text-sm text-zinc-600 dark:text-zinc-300">
            Papeletas de notas subidas por los becados, agrupadas por nivel educativo.
        </flux:text>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <flux:card class="flex items-center gap-4">
            <span
                class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                <flux:icon name="files" class="size-6" />
            </span>
            <div>
                <flux:text class="text-xs uppercase text-zinc-400 dark:text-zinc-300">Papeletas</flux:text>
                <flux:heading size="lg">{{ $summary['total_reports'] }}</flux:heading>
            </div>
        </flux:card>
        <flux:card class="flex items-center gap-4">
            <span
                class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                <flux:icon name="book" class="size-6" />
            </span>
            <div>
                <flux:text class="text-xs uppercase text-zinc-400 dark:text-zinc-300">Notas registradas</flux:text>
                <flux:heading size="lg">{{ $summary['total_notes'] }}</flux:heading>
            </div>
        </flux:card>
        <flux:card class="flex items-center gap-4">
            <span
                class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                <flux:icon name="award" class="size-6" />
            </span>
            <div>
                <flux:text class="text-xs uppercase text-zinc-400 dark:text-zinc-300">Promedio general</flux:text>
                <flux:heading size="lg">
                    {{ $summary['average'] !== null ? number_format((float) $summary['average'], 2) : '—' }}
                </flux:heading>
            </div>
        </flux:card>
        <flux:card class="flex items-center gap-4">
            <span
                class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                <flux:icon name="users" class="size-6" />
            </span>
            <div>
                <flux:text class="text-xs uppercase text-zinc-400 dark:text-zinc-300">Becados con notas</flux:text>
                <flux:heading size="lg">
                    {{ $summary['scholars_with_reports'] }} / {{ $summary['total_scholars'] }}
                </flux:heading>
            </div>
        </flux:card>
    </div>

    <flux:card>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <flux:input wire:model.live.debounce.500ms="search" label="Buscar" icon="magnifying-glass"
                placeholder="Becado, institución o materia" />
            <flux:select wire:model.live="studyLevel" label="Nivel educativo">
                <flux:select.option value="">Todos los niveles</flux:select.option>
                @foreach ($levels as $level)
                    <flux:select.option value="{{ $level }}">{{ $level }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="perPage" label="Por página">
                <flux:select.option value="10">10</flux:select.option>
                <flux:select.option value="20">20</flux:select.option>
                <flux:select.option value="50">50</flux:select.option>
            </flux:select>
        </div>
    </flux:card>

    @forelse ($groups as $level => $levelReports)
        <div class="flex flex-col gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="lg">{{ $level }}</flux:heading>
                <flux:badge size="sm" color="zinc">{{ $levelReports->count() }} papeleta(s)</flux:badge>
            </div>

            <div class="grid gap-4 xl:grid-cols-2">
                @foreach ($levelReports as $report)
                    <flux:card class="flex flex-col gap-4">
                        <div class="flex items-start gap-4">
                            <a href="{{ Storage::url($report->photo) }}" target="_blank"
                                class="shrink-0 overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
                                <img src="{{ Storage::url($report->photo) }}"
                                    alt="Papeleta de {{ $report->scholarship?->name }}"
                                    class="h-20 w-20 object-cover" />
                            </a>
                            <div class="min-w-0 flex-1">
                                <p class="truncate font-medium text-zinc-900 dark:text-zinc-100">
                                    {{ $report->scholarship?->name ?? 'Becado eliminado' }}
                                </p>
                                <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $report->scholarship?->institution ?? 'Sin institución' }}
                                    @if ($report->scholarship?->community)
                                        · {{ $report->scholarship->community->name }}
                                    @endif
                                </p>
                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    <flux:badge color="sky" size="sm">{{ $report->periodLabel() }}</flux:badge>
                                    <flux:badge color="zinc" size="sm">{{ $report->periodType() }}</flux:badge>
                                    <flux:badge color="green" size="sm">
                                        {{ number_format((float) $report->notes->avg('grade'), 2) }}
                                    </flux:badge>
                                </div>
                            </div>
                        </div>

                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($report->notes as $note)
                                <div
                                    class="flex items-center justify-between gap-2 rounded-lg bg-zinc-50 px-3 py-2 dark:bg-zinc-800">
                                    <span class="truncate text-sm text-zinc-700 dark:text-zinc-200">
                                        {{ $note->subject }}
                                    </span>
                                    <flux:badge color="green" size="sm">
                                        {{ number_format((float) $note->grade, 2) }}
                                    </flux:badge>
                                </div>
                            @endforeach
                        </div>
                    </flux:card>
                @endforeach
            </div>
        </div>
    @empty
        <flux:card>
            <div class="py-8 text-center">
                <flux:icon name="book" class="mx-auto size-8 text-zinc-400" />
                <flux:heading size="sm" class="mt-3">Sin papeletas registradas</flux:heading>
                <flux:text class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                    Cuando los becados suban sus notas aparecerán aquí.
                </flux:text>
            </div>
        </flux:card>
    @endforelse

    <div>
        {{ $reports->links() }}
    </div>
</div>
