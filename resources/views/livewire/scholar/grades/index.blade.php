@push('title', 'Mis notas')
<div class="flex flex-col gap-6">
    <div class="space-y-1">
        <flux:heading size="xl">Mis notas</flux:heading>
        <flux:text class="text-sm text-zinc-600 dark:text-zinc-300">
            Registra las notas de tus materias con una foto de respaldo.
        </flux:text>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <flux:card class="flex items-center gap-4">
            <span
                class="flex size-12 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">
                <flux:icon name="book" class="size-6" />
            </span>
            <div>
                <flux:text class="text-xs uppercase text-zinc-400 dark:text-zinc-300">Notas registradas</flux:text>
                <flux:heading size="lg">{{ $notes->count() }}</flux:heading>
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
                    <flux:heading size="lg">Agregar nota</flux:heading>
                    <flux:text class="text-sm text-zinc-600 dark:text-zinc-300">
                        La materia, la nota y la foto son obligatorias.
                    </flux:text>
                </div>

                <flux:input wire:model="subject" label="Materia" icon="book"
                    placeholder="Ej. Matemáticas" required />

                <flux:input wire:model="grade" label="Nota (0 a 10)" type="number" step="0.01" min="0"
                    max="10" icon="award" placeholder="Ej. 8.5" required />

                <flux:file-upload wire:model="photo" label="Foto de la nota" accept="image/*" max-size="5120">
                    <flux:file-upload.dropzone heading="Sube una foto" text="JPG, PNG o WEBP hasta 5MB"
                        with-progress />
                </flux:file-upload>

                @if ($photo)
                    <img src="{{ $photo->temporaryUrl() }}" alt="Vista previa de la nota"
                        class="max-h-64 w-full rounded-xl object-contain" />
                @endif

                <flux:button variant="primary" type="submit" icon="plus" class="w-full">
                    Guardar nota
                </flux:button>
            </form>
        </flux:card>

        <div class="flex flex-col gap-3 lg:col-span-3">
            <flux:heading size="lg">Notas subidas</flux:heading>

            @forelse ($notes as $note)
                <flux:card class="flex items-start gap-4">
                    <a href="{{ Storage::url($note->photo) }}" target="_blank"
                        class="shrink-0 overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700">
                        <img src="{{ Storage::url($note->photo) }}" alt="{{ $note->subject }}"
                            class="h-20 w-20 object-cover" />
                    </a>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:heading size="sm" class="truncate">{{ $note->subject }}</flux:heading>
                            <flux:badge color="green" size="sm">{{ number_format((float) $note->grade, 2) }}</flux:badge>
                        </div>
                        <flux:text class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $note->created_at->locale('es')->translatedFormat('d \d\e F \d\e Y') }}
                        </flux:text>
                    </div>
                    <flux:button variant="ghost" size="sm" icon="trash"
                        wire:click="confirmDelete({{ $note->id }})" />
                </flux:card>
            @empty
                <flux:card>
                    <div class="py-6 text-center">
                        <flux:icon name="book" class="mx-auto size-8 text-zinc-400" />
                        <flux:heading size="sm" class="mt-3">Aún no tienes notas</flux:heading>
                        <flux:text class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                            Agrega tu primera nota con su foto.
                        </flux:text>
                    </div>
                </flux:card>
            @endforelse
        </div>
    </div>

    <flux:modal wire:model="showDelete" class="w-full max-w-sm">
        <div class="flex flex-col gap-4">
            <div class="space-y-1">
                <flux:heading size="xl">Eliminar nota</flux:heading>
                <flux:text class="text-sm">Esta acción es permanente. Confirma para continuar.</flux:text>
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
