<?php

use App\Enums\Gender;
use App\Enums\MemberStatus;
use App\Livewire\Concerns\WithSorting;
use App\Models\Member;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;
    use WithSorting;

    public string $search = '';

    public ?Member $member = null;

    public string $npk = '';

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $gender = '';

    public string $date_birth = '';

    public string $date_join = '';

    public string $status = '';

    public bool $showFormModal = false;

    public function mount(): void
    {
        $this->authorize('viewAny', Member::class);
    }

    /**
     * Daftar member dengan pencarian, pengurutan, dan pagination.
     */
    #[Computed]
    public function memberList()
    {
        return Member::query()
            ->when($this->search !== '', function ($query) {
                $search = '%' . trim($this->search) . '%';

                $query->where(function ($query) use ($search) {
                    $query->where('npk', 'like', $search)->orWhere('name', 'like', $search)->orWhere('email', 'like', $search)->orWhere('phone', 'like', $search);
                });
            })
            ->orderBy($this->sortField, $this->sortDirection)
            ->paginate(10);
    }

    /**
     * Reset pagination ketika pencarian berubah.
     */
    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Memperbarui daftar setelah member disimpan atau dihapus.
     */
    #[On('member-saved')]
    public function refreshMembers(): void
    {
        unset($this->memberList);

        $this->resetPage();
    }

    /**
     * Membuka modal untuk menambahkan member.
     */
    public function create(): void
    {
        $this->authorize('create', Member::class);

        $this->resetForm();

        $this->npk = Member::generateNpk();
        $this->date_join = now()->format('Y-m-d');
        $this->status = MemberStatus::Active->value;

        $this->showFormModal = true;
    }

    /**
     * Menjaga kompatibilitas dengan event pembukaan form lama.
     */
    #[On('open-member-form-create')]
    public function openCreateForm(): void
    {
        $this->create();
    }

    /**
     * Membuka modal untuk mengedit member.
     */
    public function edit(int $id): void
    {
        $member = Member::findOrFail($id);

        $this->authorize('update', $member);

        $this->resetForm();

        $this->member = $member;
        $this->npk = $member->npk;
        $this->name = $member->name;
        $this->email = $member->email;
        $this->phone = $member->phone;
        $this->gender = $member->gender?->value ?? '';
        $this->date_birth = $member->date_birth?->format('Y-m-d') ?? '';
        $this->date_join = $member->date_join?->format('Y-m-d') ?? '';
        $this->status = $member->status?->value ?? MemberStatus::Active->value;

        $this->showFormModal = true;
    }

    /**
     * Menjaga kompatibilitas dengan event edit dari komponen lama.
     */
    #[On('open-member-form-edit')]
    public function openEditForm(int $id): void
    {
        $this->edit($id);
    }

    /**
     * Aturan validasi untuk tambah dan edit.
     */
    protected function rules(): array
    {
        $memberId = $this->member?->id;

        return [
            'npk' => ['required', 'string', Rule::unique('members', 'npk')->ignore($memberId)],
            'name' => ['required', 'string', 'min:3', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('members', 'email')->ignore($memberId)],
            'phone' => ['required', 'string', 'max:20', Rule::unique('members', 'phone')->ignore($memberId)],
            'gender' => ['required', Rule::enum(Gender::class)],
            'date_birth' => ['required', 'date'],
            'date_join' => ['required', 'date'],
            'status' => ['required', Rule::enum(MemberStatus::class)],
        ];
    }

    /**
     * Menyimpan member baru atau perubahan member.
     */

    public function save(): void
    {
        if ($this->member) {
            $this->authorize('update', $this->member);
        } else {
            $this->authorize('create', Member::class);
        }

        $validated = $this->validate();

        if ($this->member) {
            $this->member->update($validated);

            $message = 'Data anggota berhasil diperbarui.';
        } else {
            Member::create($validated);

            $message = 'Anggota berhasil ditambahkan.';
        }

        $this->dispatch('swal', icon: 'success', title: 'Berhasil', text: $message);

        $this->dispatch('member-saved');

        $this->closeModal();
    }

    /**
     * Meminta konfirmasi sebelum menghapus member.
     */

    public function confirmDelete(int $id): void
    {
        $member = Member::findOrFail($id);

        $this->authorize('delete', $member);

        $this->dispatch('confirm-delete', title: 'Hapus Anggota?', text: "Apakah Anda yakin ingin menghapus anggota {$member->name}?", confirmButtonText: 'Ya, Hapus', action: 'delete-member', params: ['id' => $member->id]);
    }

    /**
     * Menghapus member setelah konfirmasi dari UI.
     */
    #[On('delete-member')]
    public function delete(int $id): void
    {
        $member = Member::findOrFail($id);

        $this->authorize('delete', $member);

        $member->delete();

        unset($this->memberList);

        $this->resetPage();

        $this->dispatch('swal', icon: 'success', title: 'Berhasil', text: 'Anggota berhasil dihapus.');

        $this->dispatch('member-saved');
    }

    /**
     * Menutup modal dan membersihkan data form.
     */
    public function closeModal(): void
    {
        $this->showFormModal = false;

        $this->resetForm();

        $this->resetValidation();
    }

    /**
     * Mengembalikan form ke nilai awal.
     */
    private function resetForm(): void
    {
        $this->reset(['member', 'npk', 'name', 'email', 'phone', 'gender', 'date_birth', 'date_join', 'status']);

        $this->resetValidation();
    }
};
?>

<div>
    <div class="space-y-5">
        {{-- Header --}}
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <flux:heading size="xl">
                    {{ __('app.member.title') }}
                </flux:heading>

                <flux:text class="mt-1">
                    {{ __('app.member.subtitle') }}
                </flux:text>
            </div>

            <flux:button variant="primary" icon="plus" wire:click="create">
                {{ __('app.actions.add') }} {{ __('app.member.singular') }}
            </flux:button>
        </div>

        {{-- Pencarian --}}
        <flux:card class="border-none! p-4">
            <div class="max-w-xl">
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass"
                    :placeholder="__('app.member.search')" />
            </div>
        </flux:card>

        {{-- Tabel member --}}
        <flux:card variant="soft" class="border-none! overflow-hidden bg-white">
            <div class="overflow-x-auto">
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>
                            #
                        </flux:table.column>

                        <flux:table.column>
                            <button type="button" wire:click="sortBy('npk')" class="inline-flex items-center gap-1">
                                {{ __('app.member.npk') }}

                                @if ($sortField === 'npk')
                                    <flux:icon :name="$sortDirection === 'asc' ? 'chevron-up' : 'chevron-down'"
                                        class="size-4" />
                                @endif
                            </button>
                        </flux:table.column>

                        <flux:table.column>
                            <button type="button" wire:click="sortBy('name')" class="inline-flex items-center gap-1">
                                {{ __('app.member.name') }}

                                @if ($sortField === 'name')
                                    <flux:icon :name="$sortDirection === 'asc' ? 'chevron-up' : 'chevron-down'"
                                        class="size-4" />
                                @endif
                            </button>
                        </flux:table.column>

                        <flux:table.column>
                            {{ __('app.member.email') }}
                        </flux:table.column>

                        <flux:table.column>
                            {{ __('app.member.phone') }}
                        </flux:table.column>

                        <flux:table.column>
                            {{ __('app.member.gender') }}
                        </flux:table.column>

                        <flux:table.column>
                            {{ __('app.member.date_birth') }}
                        </flux:table.column>

                        <flux:table.column>
                            {{ __('app.member.date_join') }}
                        </flux:table.column>

                        <flux:table.column>
                            {{ __('app.member.status') }}
                        </flux:table.column>

                        <flux:table.column align="center">
                            {{ __('app.actions.action') }}
                        </flux:table.column>
                    </flux:table.columns>

                    <flux:table.rows>
                        @forelse ($this->memberList as $item)
                            <flux:table.row :key="$item->id">
                                <flux:table.cell class="text-zinc-500">
                                    {{ $this->memberList->firstItem() + $loop->index }}
                                </flux:table.cell>

                                <flux:table.cell>
                                    <span class="font-medium">
                                        {{ $item->npk }}
                                    </span>
                                </flux:table.cell>

                                <flux:table.cell>
                                    <div class="flex items-center gap-3">

                                        <flux:avatar size="sm" :name="$item->name" circle color="auto" />

                                        <span class="truncate font-medium">
                                            {{ $item->name }}
                                        </span>

                                    </div>
                                </flux:table.cell>

                                <flux:table.cell>
                                    {{ $item->email }}
                                </flux:table.cell>

                                <flux:table.cell>
                                    {{ $item->phone }}
                                </flux:table.cell>

                                <flux:table.cell>
                                    @if ($item->gender)
                                        <flux:badge :color="$item->gender->color()" size="sm">
                                            {{ $item->gender->label() }}
                                        </flux:badge>
                                    @else
                                        —
                                    @endif
                                </flux:table.cell>

                                <flux:table.cell>
                                    {{ $item->date_birth?->translatedFormat('d F Y') ?? '-' }}
                                </flux:table.cell>

                                <flux:table.cell>
                                    {{ $item->date_join?->translatedFormat('d F Y') ?? '-' }}
                                </flux:table.cell>

                                <flux:table.cell>
                                    @if ($item->status)
                                        <flux:badge :color="$item->status->color()" size="sm">
                                            {{ $item->status->label() }}
                                        </flux:badge>
                                    @else
                                        —
                                    @endif
                                </flux:table.cell>

                                <flux:table.cell>
                                    <div class="flex justify-center gap-1">
                                        <flux:button variant="ghost" size="sm" icon="pencil-square"
                                            wire:click="edit({{ $item->id }})" :aria-label="__('app.member.edit')"
                                            :tooltip="__('app.member.tooltip_edit', [
                                                'name' => __('app.member.singular'),
                                            ])" />

                                        <flux:button variant="ghost" size="sm" icon="trash" color="red"
                                            wire:click="confirmDelete({{ $item->id }})"
                                            :aria-label="__('app.member.delete')"
                                            :tooltip="__('app.member.tooltip_delete', [
                                                'name' => __('app.member.singular'),
                                            ])" />
                                    </div>
                                </flux:table.cell>

                            </flux:table.row>
                        @empty
                            <flux:table.row>
                                <flux:table.cell colspan="9">
                                    <div class="py-8 text-center text-sm text-zinc-500">
                                        {{ __('app.member.empty') }}
                                    </div>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforelse
                    </flux:table.rows>
                </flux:table>
            </div>

            {{-- Pagination --}}
            @if ($this->memberList->hasPages())
                <div class="border-t border-zinc-200 px-4 py-3 dark:border-zinc-700">
                    {{ $this->memberList->links() }}
                </div>
            @endif
        </flux:card>
    </div>

    {{-- Modal form tambah/edit member --}}
    <flux:modal wire:model="showFormModal" name="member-form" class="w-full max-w-2xl">
        <form wire:submit="save" class="space-y-6">
            <div>

                <flux:heading size="lg">
                    {{ $member
                        ? __('app.actions.edit') . ' ' . __('app.member.singular')
                        : __('app.actions.add') . ' ' . __('app.member.singular') }}
                </flux:heading>


                <flux:subheading>
                    {{ $member ? __('app.member.form_edit_description') : __('app.member.form_create_description') }}
                </flux:subheading>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                {{-- NPK --}}
                <flux:field>
                    <flux:label>
                        {{ __('app.member.npk') }}
                    </flux:label>

                    <flux:input wire:model="npk" readonly />

                    <flux:error name="npk" />
                </flux:field>

                {{-- Email --}}
                <flux:field>
                    <flux:label>
                        {{ __('app.member.email') }}
                    </flux:label>

                    <flux:input wire:model="email" type="email"
                        placeholder="{{ __('app.member.email_placeholder') }}" autocomplete="email" />

                    <flux:error name="email" />
                </flux:field>

                {{-- Nama --}}
                <flux:field>
                    <flux:label>
                        {{ __('app.member.full_name') }}
                    </flux:label>

                    <flux:input wire:model="name" placeholder="{{ __('app.member.name') }}" autocomplete="name" />

                    <flux:error name="name" />
                </flux:field>

                {{-- Jenis kelamin --}}
                <flux:field>
                    <flux:label>
                        {{ __('app.member.gender') }}
                    </flux:label>

                    <flux:select wire:model="gender">
                        <flux:select.option value="">
                            {{ __('app.member.form_select') }}
                        </flux:select.option>

                        @foreach (\App\Enums\Gender::cases() as $genderOption)
                            <flux:select.option value="{{ $genderOption->value }}">
                                {{ $genderOption->label() }}
                            </flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:error name="gender" />
                </flux:field>

                {{-- Telepon --}}
                <flux:field>
                    <flux:label>
                        {{ __('app.member.phone') }}
                    </flux:label>

                    <flux:input wire:model="phone" type="tel"
                        placeholder="{{ __('app.member.phone_placeholder') }}" autocomplete="tel" />

                    <flux:error name="phone" />
                </flux:field>

                {{-- Tanggal lahir --}}
                <flux:field>
                    <flux:label>
                        {{ __('app.member.date_birth') }}
                    </flux:label>

                    <flux:input wire:model="date_birth" type="date" />

                    <flux:error name="date_birth" />
                </flux:field>

                {{-- Tanggal bergabung --}}
                <flux:field>
                    <flux:label>
                        {{ __('app.member.date_join') }}
                    </flux:label>

                    <flux:input wire:model="date_join" type="date" />

                    <flux:error name="date_join" />
                </flux:field>

                {{-- Status --}}
                <flux:field>
                    <flux:label>
                        {{ __('app.member.status') }}
                    </flux:label>

                    <flux:select wire:model="status">
                        <flux:select.option value="">
                            {{ __('app.member.form_select') }}
                        </flux:select.option>

                        @foreach (\App\Enums\MemberStatus::cases() as $statusOption)
                            <flux:select.option value="{{ $statusOption->value }}">
                                {{ $statusOption->label() }}
                            </flux:select.option>
                        @endforeach
                    </flux:select>

                    <flux:error name="status" />
                </flux:field>
            </div>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:button type="button" variant="ghost" wire:click="closeModal">
                    {{ __('app.actions.cancel') }}
                </flux:button>

                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">
                        {{ $member ? __('app.actions.save') : __('app.actions.save') }}
                    </span>

                    <span wire:loading wire:target="save">
                        {{ __('app.actions.saving') }}
                    </span>
                </flux:button>
            </div>
        </form>
    </flux:modal>
</div>
