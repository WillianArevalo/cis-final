@push('title', 'Mis notas')
<div class="flex flex-col gap-6">
    <div class="space-y-1">
        <flux:heading size="xl">Mis notas</flux:heading>
        <flux:text class="text-sm text-zinc-600 dark:text-zinc-300">
            Sube una foto de tu papeleta y registra las notas de ese rango de fechas.
        </flux:text>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <flux:card class="flex items-center gap-4">
            <span
                class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                <flux:icon name="files" class="size-6" />
            </span>
            <div>
                <flux:text class="text-xs uppercase text-zinc-400 dark:text-zinc-300">Papeletas</flux:text>
                <flux:heading size="lg">{{ $reports->count() }}</flux:heading>
            </div>
        </flux:card>
        <flux:card class="flex items-center gap-4">
            <span
                class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                <flux:icon name="book" class="size-6" />
            </span>
            <div>
                <flux:text class="text-xs uppercase text-zinc-400 dark:text-zinc-300">Materias</flux:text>
                <flux:heading size="lg">{{ $totalGrades }}</flux:heading>
            </div>
        </flux:card>
        <flux:card class="flex items-center gap-4">
            <span
                class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                <flux:icon name="award" class="size-6" />
            </span>
            <div>
                <flux:text class="text-xs uppercase text-zinc-400 dark:text-zinc-300">Promedio</flux:text>
                <flux:heading size="lg">{{ $average !== null ? number_format($average, 2) : '—' }}</flux:heading>
            </div>
        </flux:card>
    </div>

    <div class="grid gap-6 lg:grid-cols-5">
        <flux:card class="lg:col-span-2">
            <form wire:submit.prevent="save" class="flex flex-col gap-4">
                <div class="space-y-1">
                    <flux:heading size="lg">
                        {{ $editingId ? 'Editar papeleta' : 'Agregar papeleta' }}
                    </flux:heading>
                    <flux:text class="text-sm text-zinc-600 dark:text-zinc-300">
                        {{ $editingId
                            ? 'Actualiza el rango, la foto o las notas de esta papeleta.'
                            : 'Una sola foto para todo el rango. Luego agrega las materias y notas.' }}
                    </flux:text>
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <flux:select wire:model="startMonth" label="Desde">
                        @foreach ($months as $number => $label)
                            <flux:select.option value="{{ $number }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model="endMonth" label="Hasta">
                        @foreach ($months as $number => $label)
                            <flux:select.option value="{{ $number }}">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="year" label="Año" type="number" min="2000" max="2100" />
                </div>

                <flux:file-upload wire:model="photo"
                    label="{{ $editingId ? 'Reemplazar foto (opcional)' : 'Foto de la papeleta' }}"
                    accept="image/*" max-size="5120">
                    <flux:file-upload.dropzone heading="Sube la foto de la papeleta"
                        text="JPG, PNG o WEBP hasta 5MB" with-progress />
                </flux:file-upload>

                @if ($photo)
                    <img src="{{ $photo->temporaryUrl() }}" alt="Vista previa de la papeleta"
                        class="max-h-72 w-full rounded-xl object-contain" />
                @elseif ($editingId && $currentPhoto)
                    <img src="{{ Storage::url($currentPhoto) }}" alt="Foto actual de la papeleta"
                        class="max-h-72 w-full rounded-xl object-contain" />
                @endif

                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <flux:heading size="sm">Notas del rango</flux:heading>
                        <flux:button type="button" size="sm" variant="ghost" icon="plus" wire:click="addGradeRow">
                            Agregar materia
                        </flux:button>
                    </div>

                    @foreach ($grades as $index => $grade)
                        <div class="grid grid-cols-[1fr_7rem_2rem] items-end gap-2" wire:key="grade-row-{{ $index }}">
                            <flux:input wire:model="grades.{{ $index }}.subject" label="Materia"
                                placeholder="Ej. Matemáticas" />
                            <flux:input wire:model="grades.{{ $index }}.grade" label="Nota" type="number"
                                step="0.01" min="0" max="10" placeholder="8.5" />
                            <flux:button type="button" size="sm" variant="ghost" icon="trash"
                                wire:click="removeGradeRow({{ $index }})" />
                        </div>
                    @endforeach
                </div>

                <div class="flex flex-col gap-2 sm:flex-row">
                    @if ($editingId)
                        <flux:button type="button" variant="ghost" icon="x-mark" class="w-full sm:flex-1"
                            wire:click="cancelEdit">
                            Cancelar edición
                        </flux:button>
                    @endif
                    <flux:button variant="primary" type="submit" icon="{{ $editingId ? 'check' : 'plus' }}"
                        class="w-full sm:flex-1">
                        {{ $editingId ? 'Guardar cambios' : 'Guardar papeleta' }}
                    </flux:button>
                </div>
            </form>
        </flux:card>

        <div class="flex flex-col gap-3 lg:col-span-3">
            <flux:heading size="lg">Papeletas subidas</flux:heading>

            @forelse ($reports as $report)
                <flux:card class="flex flex-col gap-4">
                    <div class="flex items-start gap-4">
                        <a href="{{ Storage::url($report->photo) }}" target="_blank"
                            class="shrink-0 overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
                            <img src="{{ Storage::url($report->photo) }}" alt="Papeleta {{ $report->periodLabel() }}"
                                class="h-20 w-20 object-cover" />
                        </a>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <flux:heading size="sm">{{ $report->periodLabel() }}</flux:heading>
                                <flux:badge color="sky" size="sm">{{ $report->periodType() }}</flux:badge>
                                <flux:badge color="green" size="sm">
                                    {{ number_format((float) $report->notes->avg('grade'), 2) }}
                                </flux:badge>
                                @if ($report->is_editable)
                                    <flux:badge color="amber" size="sm" icon="pencil-square">Editable</flux:badge>
                                @else
                                    <flux:badge color="zinc" size="sm" icon="lock-closed">Bloqueada</flux:badge>
                                @endif
                            </div>
                            <flux:text class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $report->notes->count() }} materia(s)
                            </flux:text>
                        </div>
                        <div class="flex items-center gap-1">
                            @if ($report->is_editable)
                                <flux:button variant="ghost" size="sm" icon="pencil-square"
                                    wire:click="edit({{ $report->id }})" />
                                <flux:button variant="ghost" size="sm" icon="trash"
                                    wire:click="confirmDelete({{ $report->id }})" />
                            @endif
                        </div>
                    </div>

                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($report->notes as $note)
                            <div class="flex items-center justify-between gap-2 rounded-lg bg-zinc-50 px-3 py-2 dark:bg-zinc-800">
                                <span class="truncate text-sm text-zinc-700 dark:text-zinc-200">{{ $note->subject }}</span>
                                <flux:badge color="green" size="sm">{{ number_format((float) $note->grade, 2) }}</flux:badge>
                            </div>
                        @endforeach
                    </div>
                </flux:card>
            @empty
                <flux:card>
                    <div class="py-6 text-center">
                        <flux:icon name="book" class="mx-auto size-8 text-zinc-400" />
                        <flux:heading size="sm" class="mt-3">Aún no tienes papeletas</flux:heading>
                        <flux:text class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                            Sube tu primera papeleta con su rango de fechas y notas.
                        </flux:text>
                    </div>
                </flux:card>
            @endforelse
        </div>
    </div>

    <flux:modal wire:model="showDelete" class="w-full max-w-sm">
        <div class="flex flex-col gap-4">
            <div class="space-y-1">
                <flux:heading size="xl">Eliminar papeleta</flux:heading>
                <flux:text class="text-sm">
                    Se eliminarán la foto y todas las notas de esta papeleta. Esta acción es permanente.
                </flux:text>
            </div>
            <div class="flex items-center justify-end gap-2">
                <flux:button variant="ghost" type="button" wire:click="$set('showDelete', false)">
                    Cancelar
                </flux:button>
                <flux:button variant="danger" type="button" wire:click="delete">
                    Eliminar
                </flux:button>
            </div>
        </div>
    </flux:modal>
</div>
