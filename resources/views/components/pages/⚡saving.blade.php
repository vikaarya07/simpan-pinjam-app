<?php

use App\Enums\SavingType;
use App\Models\Saving;
use App\Services\SavingService;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    public bool $showFormModal = false;

    public bool $isEdit = false;

    public ?Saving $saving = null;

    public string $transaction_date = '';

    public string $type = '';

    public string $amountFormatted = '';

    public float $amount = 0;

    public string $description = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Saving::class);
    }

    #[Computed]
    public function savings()
    {
        return Saving::query()->orderByDesc('transaction_date')->orderByDesc('created_at')->paginate(10);
    }

    public function create(): void
    {
        $this->authorize('create', Saving::class);

        $this->resetForm();

        $this->transaction_date = now()->format('Y-m-d');

        $this->showFormModal = true;
    }

    #[On('open-saving-form-create')]
    public function openCreateForm(): void
    {
        $this->create();
    }

    public function edit(int $id): void
    {
        $saving = Saving::findOrFail($id);

        $this->authorize('update', Saving::class);

        abort_unless(in_array($saving->type, [SavingType::Opening, SavingType::Assistance], true), 403);

        $this->resetForm();

        $this->saving = $saving;
        $this->isEdit = true;
        $this->transaction_date = $saving->transaction_date->format('Y-m-d');
        $this->type = $saving->type->value;
        $this->amount = (float) $saving->debit;
        $this->amountFormatted = number_format($this->amount, 0, ',', '.');
        $this->description = $saving->description ?? '';

        $this->showFormModal = true;
    }

    #[On('open-saving-form-edit')]
    public function openEditForm(int $id): void
    {
        $this->edit($id);
    }

    public function updatedAmountFormatted(string $value): void
    {
        $number = preg_replace('/[^0-9]/', '', $value);

        $this->amount = $number === '' ? 0 : (float) $number;

        $this->amountFormatted = number_format($this->amount, 0, ',', '.');
    }

    protected function rules(): array
    {
        return [
            'transaction_date' => ['required', 'date'],
            'type' => ['required', Rule::in([SavingType::Opening->value, SavingType::Assistance->value])],
            'amount' => ['required', 'integer', 'min:1000'],
            'description' => ['nullable', 'string'],
        ];
    }

    public function save(): void
    {
        if ($this->isEdit) {
            abort_unless($this->saving, 404);

            $this->authorize('update', $this->saving);
        } else {
            $this->authorize('create', Saving::class);
        }

        $validated = $this->validate();

        $type = SavingType::from($validated['type']);

        if ($this->isEdit) {
            abort_unless($this->saving, 404);

            app(SavingService::class)->updateManual(saving: $this->saving, date: $validated['transaction_date'], type: $type, amount: (float) $validated['amount'], description: $validated['description']);

            $message = 'Transaksi berhasil diperbarui.';
        } else {
            app(SavingService::class)->recordManual(date: $validated['transaction_date'], type: $type, amount: (float) $validated['amount'], description: $validated['description']);

            $message = 'Transaksi berhasil ditambahkan.';
        }

        $this->close();

        unset($this->savings);

        $this->dispatch('saving-saved');

        $this->dispatch('swal', icon: 'success', title: 'Berhasil', text: $message);
    }

    public function confirmDelete(int $id): void
    {
        $saving = Saving::findOrFail($id);

        $this->authorize('delete', $saving);

        abort_unless(in_array($saving->type, [SavingType::Opening, SavingType::Assistance], true), 403);

        $this->dispatch('confirm-delete', action: 'delete-saving', id: $saving->id, text: $saving->type->value . ' - ' . Str::limit($saving->description, 80));
    }

    #[On('delete-saving')]
    public function delete(int $id): void
    {
        $saving = Saving::findOrFail($id);

        $this->authorize('delete', $saving);

        abort_unless(in_array($saving->type, [SavingType::Opening, SavingType::Assistance], true), 403);

        $saving->delete();

        unset($this->savings);

        $this->resetPage();

        $this->dispatch('swal', icon: 'success', title: 'Berhasil', text: 'Transaksi kas berhasil dihapus.');

        $this->dispatch('saving-saved');
    }

    #[On('saving-saved')]
    public function refreshTable(): void
    {
        unset($this->savings);

        $this->resetPage();
    }

    public function close(): void
    {
        $this->showFormModal = false;

        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset(['saving', 'isEdit', 'transaction_date', 'type', 'amountFormatted', 'amount', 'description']);

        $this->resetValidation();
    }
};
?>

<div class="space-y-5">
    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">
                {{ __('app.saving.title') }}
            </flux:heading>

            <flux:text class="mt-1">
                {{ __('app.saving.subtitle') }}
            </flux:text>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="create">
            {{ __('app.actions.add') }} {{ __('app.saving.singular') }}
        </flux:button>
    </div>

    {{-- Table --}}
    <flux:card class="overflow-hidden border-none!">
        <flux:table>
            <flux:table.columns>
                <flux:table.column class="w-12">#</flux:table.column>
                <flux:table.column>{{ __('app.saving.transaction_date') }}</flux:table.column>
                <flux:table.column>{{ __('app.saving.type') }}</flux:table.column>
                <flux:table.column align="center">{{ __('app.saving.debit') }}</flux:table.column>
                <flux:table.column align="center">{{ __('app.saving.credit') }}</flux:table.column>
                <flux:table.column align="center">{{ __('app.saving.interest') }}</flux:table.column>
                <flux:table.column align="center">{{ __('app.saving.balance') }}</flux:table.column>
                <flux:table.column align="center">{{ __('app.saving.receivable') }}</flux:table.column>
                <flux:table.column align="center">{{ __('app.saving.amount') }}</flux:table.column>
                <flux:table.column>{{ __('app.saving.description') }}</flux:table.column>
                <flux:table.column align="center">{{ __('app.actions.action') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->savings as $saving)
                    <flux:table.row wire:key="saving-{{ $saving->id }}"
                        class="transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                        <flux:table.cell class="text-zinc-500">
                            {{ $this->savings->firstItem() + $loop->index }}
                        </flux:table.cell>

                        <flux:table.cell>
                            <span class="whitespace-nowrap font-medium">
                                {{ $saving->waktu }}
                            </span>
                        </flux:table.cell>

                        <flux:table.cell>
                            <flux:badge :color="$saving->type->color()" size="sm">
                                {{ $saving->type->label() }}
                            </flux:badge>
                        </flux:table.cell>

                        <flux:table.cell class="text-right">
                            @if ($saving->debit > 0)
                                <span class="font-medium tabular-nums">
                                    {{ idr($saving->debit) }}
                                </span>
                            @else
                                <span class="text-zinc-400">-</span>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell class="text-right">
                            @if ($saving->credit > 0)
                                <span class="font-medium tabular-nums">
                                    {{ idr($saving->credit) }}
                                </span>
                            @else
                                <span class="text-zinc-400">-</span>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell class="text-right">
                            @if (in_array($saving->type, [SavingType::Loan, SavingType::LoanOverdue], true) && $saving->interest_amount > 0)
                                <div class="flex items-center justify-end gap-1">
                                    <span class="font-medium tabular-nums">
                                        {{ idr($saving->interest_amount) }}
                                    </span>

                                    <flux:text as="span" size="xs">
                                        ({{ $saving->interest_percent }}%)
                                    </flux:text>
                                </div>
                            @else
                                <span class="text-zinc-400">-</span>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell class="text-right">
                            <span class="font-medium tabular-nums">
                                {{ idr($saving->balance) }}
                            </span>
                        </flux:table.cell>

                        <flux:table.cell class="text-right">
                            <span class="font-medium tabular-nums">
                                {{ idr($saving->receivable) }}
                            </span>
                        </flux:table.cell>

                        <flux:table.cell class="text-right">
                            <span class="font-semibold tabular-nums">
                                {{ idr($saving->amount) }}
                            </span>
                        </flux:table.cell>

                        <flux:table.cell>
                            @if ($saving->description)
                                <flux:modal.trigger name="description-{{ $saving->id }}">
                                    <flux:button variant="ghost" size="sm"
                                        class="max-w-48 justify-start text-left">
                                        <span class="line-clamp-2">
                                            {{ $saving->description }}
                                        </span>
                                    </flux:button>
                                </flux:modal.trigger>

                                <flux:modal name="description-{{ $saving->id }}" class="md:w-lg">
                                    <div class="space-y-6">
                                        <div>
                                            <flux:heading size="lg">
                                                {{ __('app.saving.modal_title') }}
                                            </flux:heading>

                                            <flux:text class="mt-1">
                                                {{ __('app.saving.modal_subtitle') }}
                                            </flux:text>
                                        </div>

                                        <flux:separator />

                                        <div class="rounded-lg bg-zinc-50 p-4 dark:bg-zinc-800">
                                            <flux:text class="leading-relaxed">
                                                {{ $saving->description }}
                                            </flux:text>
                                        </div>

                                        <div class="flex justify-end">
                                            <flux:modal.close>
                                                <flux:button variant="ghost">
                                                    {{ __('app.actions.close') }}
                                                </flux:button>
                                            </flux:modal.close>
                                        </div>
                                    </div>
                                </flux:modal>
                            @else
                                <span class="text-zinc-400">-</span>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell>
                            <div class="flex justify-center">
                                @if (in_array($saving->type, [SavingType::Opening, SavingType::Assistance], true))
                                    <div class="flex gap-1">
                                        <flux:button size="sm" variant="ghost" icon="pencil-square"
                                            wire:click="edit({{ $saving->id }})"
                                            :tooltip="__('app.saving.tooltip_edit', [
                                                'name' => __('app.saving.singular'),
                                            ])" />

                                        <flux:button size="sm" variant="ghost" icon="trash"
                                            class="text-red-500 hover:text-red-600"
                                            wire:click="confirmDelete({{ $saving->id }})"
                                            :tooltip="__('app.saving.tooltip_delete', [
                                                'name' => __('app.saving.singular'),
                                            ])" />
                                    </div>
                                @else
                                    <flux:badge color="slate" size="sm">
                                        {{ __('app.saving.automatic') }}
                                    </flux:badge>
                                @endif
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="11">
                            <div class="flex flex-col items-center justify-center py-12 text-center">
                                <flux:icon name="banknotes" class="size-10 text-zinc-400" />

                                <flux:heading size="sm" class="mt-3">
                                    {{ __('app.saving.empty') }}
                                </flux:heading>

                                <flux:text class="mt-1">
                                    {{ __('app.saving.empty_description') }}
                                </flux:text>

                                <flux:button class="mt-4" variant="primary" icon="plus" wire:click="create">
                                    {{ __('app.actions.create') }}
                                    {{ __('app.saving.singular') }}
                                </flux:button>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    {{-- Pagination --}}
    <div>
        {{ $this->savings->links() }}
    </div>

    {{-- Form tambah/edit --}}
    <flux:modal wire:model="showFormModal" class="w-sm md:w-3xl" :dismissible="false">
        <form wire:submit="save">
            <div class="space-y-5">
                <div>
                    <flux:heading size="lg">
                        {{ $isEdit
                            ? __('app.actions.edit') . ' ' . __('app.saving.singular')
                            : __('app.actions.add') . ' ' . __('app.saving.singular') }}
                    </flux:heading>

                    <flux:text class="mt-1">
                        {{ $isEdit ? __('app.saving.form_edit_description') : __('app.saving.form_create_description') }}
                    </flux:text>
                </div>

                <div class="space-y-4">
                    <div>
                        <flux:heading size="sm">
                            {{ __('app.saving.information') }}
                        </flux:heading>

                        <flux:text size="sm" class="mt-1">
                            {{ __('app.saving.information_description') }}
                        </flux:text>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <flux:field>
                            <flux:input :label="__('app.saving.transaction_date')" type="date"
                                wire:model="transaction_date" />

                            <flux:error name="transaction_date" />
                        </flux:field>

                        <flux:field>
                            <flux:select :label="__('app.saving.type')" wire:model="type">
                                <option value="" disabled>
                                    -- {{ __('app.saving.form_select') }} --
                                </option>

                                @foreach ([SavingType::Opening, SavingType::Assistance] as $typeOption)
                                    <option value="{{ $typeOption->value }}">
                                        {{ $typeOption->label() }}
                                    </option>
                                @endforeach
                            </flux:select>

                            <flux:error name="type" />
                        </flux:field>

                        <flux:field class="sm:col-span-2">
                            <flux:input :label="__('app.saving.amount_input')" wire:model.live="amountFormatted"
                                inputmode="numeric" placeholder="0" />

                            <flux:error name="amount" />
                        </flux:field>
                    </div>
                </div>

                <flux:separator />

                <div class="space-y-4">
                    <div>
                        <flux:heading size="sm">
                            {{ __('app.saving.description') }}
                        </flux:heading>

                        <flux:text size="sm" class="mt-1">
                            {{ __('app.saving.information_value_description') }}
                        </flux:text>
                    </div>

                    <flux:field>
                        <flux:textarea :label="__('app.saving.description')" wire:model="description" rows="auto"
                            :placeholder="__('app.saving.description_placeholder')" />

                        <flux:error name="description" />
                    </flux:field>
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <flux:button type="button" variant="ghost" wire:click="close">
                        {{ __('app.actions.cancel') }}
                    </flux:button>

                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">
                        <span wire:loading.remove wire:target="save">
                            {{ $isEdit ? __('app.actions.update') : __('app.actions.save') }}
                        </span>

                        <span wire:loading wire:target="save">
                            {{ __('app.actions.saving') }}
                        </span>
                    </flux:button>
                </div>
            </div>
        </form>
    </flux:modal>
</div>
