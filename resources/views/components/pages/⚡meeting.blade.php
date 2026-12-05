<?php

use App\Livewire\Concerns\WithSorting;
use App\Models\Meeting;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;
    use WithSorting;

    public string $search = '';

    public bool $showFormModal = false;

    public ?Meeting $meeting = null;

    public string $place = '';

    public string $meeting_date = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Meeting::class);
    }

    /**
     * Daftar meeting dengan pencarian, sorting, dan pagination.
     */
    #[Computed]
    public function meetings()
    {
        return Meeting::search($this->search)->orderBy($this->sortField, $this->sortDirection)->orderByDesc('meeting_date')->paginate(10);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Memperbarui daftar setelah meeting disimpan atau dihapus.
     */
    #[On('meeting-saved')]
    public function refreshMeetings(): void
    {
        unset($this->meetings);

        $this->resetPage();
    }

    /**
     * Membuka modal tambah meeting.
     */
    public function create(): void
    {
        $this->authorize('create', Meeting::class);

        $this->resetForm();

        $this->showFormModal = true;
    }

    /**
     * Kompatibilitas dengan event dari form lama.
     */
    #[On('open-meeting-form-create')]
    public function openCreateForm(): void
    {
        $this->create();
    }

    /**
     * Membuka modal edit meeting.
     */
    public function edit(int $id): void
    {
        $meeting = Meeting::findOrFail($id);

        $this->authorize('update', $meeting);

        $this->resetForm();

        $this->meeting = $meeting;
        $this->place = $meeting->place;
        $this->meeting_date = $meeting->meeting_date;

        $this->showFormModal = true;
    }

    /**
     * Kompatibilitas dengan event edit dari form lama.
     */
    #[On('open-meeting-form-edit')]
    public function openEditForm(int $id): void
    {
        $this->edit($id);
    }

    protected function rules(): array
    {
        return [
            'place' => ['required', 'string'],
            'meeting_date' => ['required', 'date', Rule::unique('meetings', 'meeting_date')->ignore($this->meeting?->id)],
        ];
    }

    /**
     * Menyimpan meeting baru atau perubahan meeting.
     */
    public function save(): void
    {
        if ($this->meeting) {
            $this->authorize('update', $this->meeting);
        } else {
            $this->authorize('create', Meeting::class);
        }

        $validated = $this->validate();

        $data = [
            'place' => $validated['place'],
            'meeting_date' => $validated['meeting_date'],
        ];

        if ($this->meeting) {
            $this->meeting->update($data);

            $message = 'Meeting berhasil diperbarui.';
        } else {
            Meeting::create($data);

            $message = 'Meeting berhasil ditambahkan.';
        }

        $this->dispatch('swal', icon: 'success', title: 'Berhasil', text: $message);

        $this->dispatch('meeting-saved');

        $this->closeModal();
    }

    /**
     * Meminta konfirmasi sebelum menghapus meeting.
     */
    public function confirmDelete(int $id): void
    {
        $meeting = Meeting::findOrFail($id);

        $this->authorize('delete', $meeting);

        $this->dispatch('confirm-delete', action: 'delete-meeting', id: $meeting->id, text: $meeting->place);
    }

    #[On('delete-meeting')]
    public function delete(int $id): void
    {
        $meeting = Meeting::findOrFail($id);

        $this->authorize('delete', $meeting);

        $meeting->delete();

        unset($this->meetings);

        $this->resetPage();

        $this->dispatch('swal', icon: 'success', title: 'Berhasil', text: 'Meeting berhasil dihapus.');

        $this->dispatch('meeting-saved');
    }

    /**
     * Menutup modal dan membersihkan form.
     */
    public function closeModal(): void
    {
        $this->showFormModal = false;

        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset(['meeting', 'place']);

        $this->meeting_date = now()->format('Y-m-d\TH:i');

        $this->resetValidation();
    }
};
?>

<div class="space-y-5">
    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">
                {{ __('app.meeting.title') }}
            </flux:heading>

            <flux:text class="mt-1">
                {{ __('app.meeting.subtitle') }}
            </flux:text>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="create">
            {{ __('app.actions.add') }}
            {{ __('app.meeting.singular') }}
        </flux:button>
    </div>

    {{-- Search --}}
    <flux:card class="border-none! p-4">
        <div class="max-w-xl">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass"
                :placeholder="__('app.meeting.search')" />
        </div>
    </flux:card>

    {{-- Table --}}
    <flux:card class="overflow-hidden border-none!">
        <flux:table>
            <flux:table.columns>
                <flux:table.column class="w-12">
                    #
                </flux:table.column>

                <flux:table.column class="cursor-pointer" wire:click="sortBy('place')">
                    <div class="flex items-center gap-1">
                        {{ __('app.meeting.place') }}

                        @include('components.sort-icon', [
                            'field' => 'place',
                        ])
                    </div>
                </flux:table.column>

                <flux:table.column class="cursor-pointer" wire:click="sortBy('meeting_date')">
                    <div class="flex items-center gap-1">
                        {{ __('app.meeting.date') }}

                        @include('components.sort-icon', [
                            'field' => 'meeting_date',
                        ])
                    </div>
                </flux:table.column>

                <flux:table.column align="center">
                    {{ __('app.actions.action') }}
                </flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->meetings as $item)
                    <flux:table.row wire:key="meeting-{{ $item->id }}"
                        class="transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                        <flux:table.cell class="text-zinc-500">
                            {{ $this->meetings->firstItem() + $loop->index }}
                        </flux:table.cell>

                        <flux:table.cell>
                            <span class="font-medium">
                                {{ $item->place }}
                            </span>
                        </flux:table.cell>

                        <flux:table.cell>
                            <span class="whitespace-nowrap tabular-nums">
                                {{ $item->waktulengkap }}
                            </span>
                        </flux:table.cell>

                        <flux:table.cell>
                            <div class="flex justify-center gap-1">
                                <flux:button size="sm" variant="ghost" icon="pencil-square"
                                    wire:click="edit({{ $item->id }})" :tooltip="__('app.actions.edit')" />

                                <flux:button size="sm" variant="ghost" icon="trash"
                                    class="text-red-500 hover:text-red-600"
                                    wire:click="confirmDelete({{ $item->id }})"
                                    :tooltip="__('app.actions.delete')" />
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="4">
                            <div class="flex flex-col items-center justify-center py-12 text-center">
                                <flux:icon name="calendar-days" class="size-10 text-zinc-400" />

                                <flux:heading size="sm" class="mt-3">
                                    {{ __('app.meeting.empty') }}
                                </flux:heading>

                                <flux:text class="mt-1">
                                    {{ __('app.meeting.empty_description') }}
                                </flux:text>

                                <flux:button class="mt-4" variant="primary" icon="plus" wire:click="create">
                                    {{ __('app.actions.add') }}
                                    {{ __('app.meeting.singular') }}
                                </flux:button>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    {{-- Pagination --}}
    {{ $this->meetings->links() }}

    {{-- Modal Form --}}
    <flux:modal wire:model="showFormModal" class="w-sm md:w-2xl" :dismissible="false">
        <form wire:submit="save">
            <div class="flex max-h-[85vh] flex-col">
                {{-- Header --}}
                <header class="shrink-0 border-b border-zinc-200 pb-4 dark:border-zinc-700">
                    <flux:heading size="lg">
                        {{ $meeting
                            ? __('app.actions.edit') . ' ' . __('app.meeting.singular')
                            : __('app.actions.add') . ' ' . __('app.meeting.singular') }}
                    </flux:heading>

                    <flux:text class="mt-1">
                        {{ $meeting ? __('app.meeting.form_edit_description') : __('app.meeting.form_create_description') }}
                    </flux:text>
                </header>

                {{-- Form Fields --}}
                <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-1 py-5">
                    <flux:field>
                        <flux:label>
                            {{ __('app.meeting.place') }}
                        </flux:label>

                        <flux:input wire:model="place" :placeholder="__('app.meeting.place_placeholder')" />

                        <flux:error name="place" />
                    </flux:field>

                    <flux:field>
                        <flux:label>
                            {{ __('app.meeting.date') }}
                        </flux:label>

                        <flux:input type="datetime-local" wire:model="meeting_date" />

                        <flux:error name="meeting_date" />
                    </flux:field>
                </div>

                {{-- Footer --}}
                <footer class="shrink-0 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                    <div class="flex justify-end gap-2">
                        <flux:button type="button" variant="ghost" wire:click="closeModal">
                            {{ __('app.actions.cancel') }}
                        </flux:button>

                        <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">
                            <span wire:loading.remove wire:target="save">
                                {{ $meeting ? __('app.actions.update') : __('app.actions.save') }}
                            </span>

                            <span wire:loading wire:target="save">
                                {{ __('app.actions.saving') }}
                            </span>
                        </flux:button>
                    </div>
                </footer>
            </div>
        </form>
    </flux:modal>
</div>
