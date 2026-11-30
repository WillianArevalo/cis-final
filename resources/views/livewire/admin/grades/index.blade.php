@push('title', 'Notas de becados')
<div class="flex flex-col gap-6">
    <div class="space-y-1">
        <flux:heading size="xl">Notas de becados</flux:heading>
        <flux:text class="text-sm text-zinc-600 dark:text-zinc-300">
            Resumen global de las notas subidas por los becados, agrupadas por nivel educativo.
        </flux:text>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <flux:card class="flex items-center gap-4">
            <span
                class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                <flux:icon name="book" class="size-6" />
            </span>
            <div>
                <flux:text class="text-xs uppercase text-zinc-400 dark:text-zinc-300">Notas</flux:text>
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
                <flux:heading size="lg">{{ $summary['scholars_with_notes'] }}</flux:heading>
            </div>
        </flux:card>
        <flux:card class="flex items-center gap-4">
            <span
                class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                <flux:icon name="school" class="size-6" />
            </span>
            <div>
                <flux:text class="text-xs uppercase text-zinc-400 dark:text-zinc-300">Becados registrados</flux:text>
                <flux:heading size="lg">{{ $summary['total_scholars'] }}</flux:heading>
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

    @forelse ($groups as $level => $levelNotes)
        <div class="flex flex-col gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="lg">{{ $level }}</flux:heading>
                <flux:badge size="sm" color="zinc">{{ $levelNotes->count() }} nota(s) en esta página</flux:badge>
            </div>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Becado</flux:table.column>
                    <flux:table.column>Materia</flux:table.column>
                    <flux:table.column>Nota</flux:table.column>
                    <flux:table.column>Foto</flux:table.column>
                    <flux:table.column>Fecha</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($levelNotes as $note)
                        <flux:table.row>
                            <flux:table.cell>
                                <div class="flex flex-col">
                                    <span class="font-medium text-zinc-900 dark:text-zinc-100">
                                        {{ $note->scholarship?->name ?? 'Becado eliminado' }}
                                    </span>
                                    <span class="text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ $note->scholarship?->institution ?? 'Sin institución' }}
                                        @if ($note->scholarship?->community)
                                            · {{ $note->scholarship->community->name }}
                                        @endif
                                    </span>
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>{{ $note->subject }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge color="green" size="sm">{{ number_format((float) $note->grade, 2) }}</flux:badge>
                            </flux:table.cell>
                            <flux:table.cell>
                                <a href="{{ Storage::url($note->photo) }}" target="_blank"
                                    class="inline-flex items-center gap-2 text-sm text-sky-600 hover:underline dark:text-sky-400">
                                    <img src="{{ Storage::url($note->photo) }}" alt="{{ $note->subject }}"
                                        class="h-10 w-10 rounded-lg object-cover" />
                                    Ver foto
                                </a>
                            </flux:table.cell>
                            <flux:table.cell>
                                {{ $note->created_at->locale('es')->translatedFormat('d \d\e F \d\e Y') }}
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </div>
    @empty
        <flux:card>
            <div class="py-8 text-center">
                <flux:icon name="book" class="mx-auto size-8 text-zinc-400" />
                <flux:heading size="sm" class="mt-3">Sin notas registradas</flux:heading>
                <flux:text class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                    Cuando los becados suban sus notas aparecerán aquí.
                </flux:text>
            </div>
        </flux:card>
    @endforelse

    <div>
        {{ $notes->links() }}
    </div>
</div>
