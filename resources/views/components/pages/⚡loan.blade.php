<?php

use App\Enums\LoanStatus;
use App\Enums\LoanType;
use App\Enums\SavingType;
use App\Livewire\Concerns\WithSorting;
use App\Models\Loan;
use App\Models\Member;
use App\Models\Saving;
use App\Services\NotificationService;
use App\Services\SavingService;
use Illuminate\Support\Facades\DB;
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

    public bool $isEdit = false;

    public ?Loan $loan = null;

    public ?Loan $previousLoan = null;

    public int|string $member_id = '';

    public string $loan_number = '';

    public string $loan_date = '';

    public string $type = LoanType::Loan->value;

    public float $principal = 0;

    public string $principalFormatted = '0';

    public float $interest_percent = 5;

    public float $interest_amount = 0;

    public float $amount = 0;

    public float $remaining = 0;

    public float $disbursement = 0;

    public string $status = LoanStatus::Running->value;

    protected function rules(): array
    {
        $rules = [
            'member_id' => ['required', 'exists:members,id'],
            'loan_number' => ['required', 'string'],
            'loan_date' => ['required', 'date'],
            'type' => ['required', Rule::enum(LoanType::class)],
            'principal' => ['required', 'integer', 'min:10000'],
        ];

        if (!$this->isEdit && $this->type === LoanType::LoanOverdue->value && $this->previousLoan) {
            $rules['principal'][] = 'max:' . $this->previousLoan->remaining;
        }

        return $rules;
    }

    #[Computed]
    public function loans()
    {
        $this->authorize('viewAny', Loan::class);
        return Loan::query()
            ->with(['member', 'creator'])
            ->search($this->search)
            ->orderBy($this->sortField, $this->sortDirection)
            ->paginate(10);
    }

    #[Computed]
    public function members()
    {
        return Member::active()->orderBy('name')->get();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorize('create', Loan::class);

        $this->resetForm();

        $this->loan_date = now()->format('Y-m-d');

        $this->loan_number = Loan::generateLoanNumber($this->loan_date);

        $this->showFormModal = true;
    }

    public function edit(int $id): void
    {
        $loan = Loan::query()->findOrFail($id);

        $this->authorize('update', $loan);

        $this->resetForm();

        $this->loan = $loan;
        $this->isEdit = true;

        $this->member_id = $loan->member_id;
        $this->loan_number = $loan->loan_number;
        $this->loan_date = $loan->loan_date->format('Y-m-d');
        $this->type = $loan->type->value;

        $this->principal = (float) $loan->principal;

        $this->principalFormatted = number_format($this->principal, 0, ',', '.');

        $this->interest_percent = (float) $loan->interest_percent;
        $this->interest_amount = (float) $loan->interest_amount;
        $this->amount = (float) $loan->amount;
        $this->remaining = (float) $loan->remaining;
        $this->disbursement = (float) $loan->disbursement;
        $this->status = $loan->status->value;
        $this->previousLoan = $loan->previousLoan;

        $this->showFormModal = true;
    }

    #[On('loan-saved')]
    public function refreshTable(): void
    {
        unset($this->loans);
    }

    #[On('open-loan-form-create')]
    public function openCreate(): void
    {
        $this->create();
    }

    #[On('open-loan-form-edit')]
    public function openEdit(int $id): void
    {
        $this->edit($id);
    }

    public function updatedLoanDate(?string $value): void
    {
        if (!$value) {
            return;
        }

        $this->loan_number = $this->type === LoanType::LoanOverdue->value ? Loan::generateOverdueLoanNumber($value) : Loan::generateLoanNumber($value);
    }

    public function updatedMemberId(): void
    {
        if ($this->isEdit || blank($this->member_id)) {
            $this->previousLoan = null;

            $this->calculateLoan();

            return;
        }

        $this->previousLoan = Loan::query()->where('member_id', $this->member_id)->where('status', LoanStatus::Running)->latest()->first();

        $this->calculateLoan();
    }

    public function updatedPrincipalFormatted(string $value): void
    {
        $number = preg_replace('/[^0-9]/', '', $value) ?? '';

        $this->principal = (float) $number;

        $this->principalFormatted = $number === '' ? '' : number_format((float) $number, 0, ',', '.');

        $this->resetValidation(['principal', 'principalFormatted']);

        $this->calculateLoan();
    }

    public function updatedType(): void
    {
        if (!$this->isEdit && filled($this->loan_date)) {
            $this->loan_number = $this->type === LoanType::LoanOverdue->value ? Loan::generateOverdueLoanNumber(Loan::generateLoanNumber($this->loan_date)) : Loan::generateLoanNumber($this->loan_date);
        }

        $this->calculateLoan();
    }

    protected function calculateLoan(): void
    {
        $loanType = LoanType::from($this->type);

        $this->interest_percent = match ($loanType) {
            LoanType::Loan => 5,
            LoanType::LoanOverdue => 10,
        };

        if ($this->principal <= 0) {
            $this->interest_amount = 0;
            $this->amount = 0;
            $this->remaining = 0;
            $this->disbursement = 0;

            return;
        }

        $this->interest_amount = ($this->principal * $this->interest_percent) / 100;

        $this->amount = $this->principal + $this->interest_amount;

        if (!$this->isEdit) {
            $this->remaining = $this->amount;

            $this->disbursement = $loanType === LoanType::Loan && $this->previousLoan ? max(0, $this->principal - $this->previousLoan->remaining) : $this->principal;
        }
    }

    public function save(): void
    {
        if ($this->isEdit) {
            $loanId = $this->loan?->id;

            abort_if(!$loanId, 404);

            $loan = Loan::query()->findOrFail($loanId);

            $this->authorize('update', $loan);

            // Gunakan ulang model yang diambil dari database.
            $this->loan = $loan;
        } else {
            $this->authorize('create', Loan::class);
        }

        $this->validate();

        $this->calculateLoan();

        if ($this->principal <= 0) {
            $this->addError('principalFormatted', 'Nominal pinjaman harus lebih besar dari nol.');

            return;
        }

        if (!$this->isEdit && $this->type === LoanType::Loan->value && $this->previousLoan && $this->principal <= $this->previousLoan->remaining) {
            $this->addError('principalFormatted', 'Nominal pinjaman harus lebih besar dari sisa hutang (' . idr($this->previousLoan->remaining) . ').');

            return;
        }

        $wasEdit = $this->isEdit;

        $loan = DB::transaction(function () {
            /*
             * Periksa saldo terbaru di dalam transaksi.
             */
            $latestSaving = Saving::query()->orderByDesc('transaction_date')->orderByDesc('id')->lockForUpdate()->first();

            $savingBalance = (float) ($latestSaving?->balance ?? 0);

            if (!$this->isEdit) {
                if ($this->principal > $savingBalance) {
                    $this->addError('principalFormatted', 'Nominal pinjaman tidak boleh melebihi saldo simpanan. ' . 'Saldo tersedia: ' . idr($savingBalance));

                    return null;
                }
            } else {
                $oldPrincipal = (float) $this->loan->principal;

                $additionalPrincipal = max(0, $this->principal - $oldPrincipal);

                if ($additionalPrincipal > $savingBalance) {
                    $this->addError('principalFormatted', 'Penambahan pinjaman tidak boleh melebihi saldo simpanan. ' . 'Saldo tersedia: ' . idr($savingBalance));

                    return null;
                }
            }

            $data = [
                'member_id' => $this->member_id,
                ...!$this->isEdit ? ['user_id' => auth()->id()] : [],
                'loan_number' => $this->loan_number,
                'loan_date' => $this->loan_date,
                'type' => LoanType::from($this->type),
                'principal' => $this->principal,
                'interest_percent' => $this->interest_percent,
                'interest_amount' => $this->interest_amount,
                'amount' => $this->amount,
                'remaining' => $this->remaining,
                'disbursement' => $this->disbursement,
                'status' => $this->remaining <= 0 ? LoanStatus::Finish : LoanStatus::Running,
            ];

            if ($this->isEdit) {
                $oldLoanDate = $this->loan->loan_date->format('Y-m-d');
                $oldLoanType = $this->loan->type;

                $totalPaid = (float) $this->loan->payments()->sum('amount');

                $remaining = max(0, $this->amount - $totalPaid);

                $data['remaining'] = $remaining;
                $data['status'] = $remaining <= 0 ? LoanStatus::Finish : LoanStatus::Running;

                $this->loan->update($data);

                $loan = $this->loan->fresh();

                $savingService = app(SavingService::class);

                $savingService->syncAutomaticLoanByDate(date: $oldLoanDate, type: $oldLoanType === LoanType::LoanOverdue ? SavingType::LoanOverdue : SavingType::Loan);

                $savingService->syncAutomaticLoanByDate(date: $loan->loan_date->format('Y-m-d'), type: $loan->type === LoanType::LoanOverdue ? SavingType::LoanOverdue : SavingType::Loan);

                $savingService->rebuild();

                return $loan;
            }

            if ($this->previousLoan) {
                $data['previous_loan_id'] = $this->previousLoan->id;

                if ($this->type === LoanType::Loan->value) {
                    $this->previousLoan->update([
                        'remaining' => 0,
                        'status' => LoanStatus::Finish,
                    ]);
                }
            }

            $loan = Loan::create($data);

            app(SavingService::class)->recordLoan($loan);

            // Hapus notifikasi pinjaman sebelumnya yang sudah digantikan.
            if ($this->previousLoan) {
                $this->previousLoan->notifications()->delete();
            }

            return $loan->fresh();
        });

        if (!$loan) {
            return;
        }

        if (!$wasEdit) {
            app(NotificationService::class)->loanCreated($loan);
        }

        $this->dispatch('loan-saved');

        $this->dispatch('swal', icon: 'success', title: 'Berhasil', text: $wasEdit ? 'Pinjaman berhasil diperbarui.' : 'Pinjaman berhasil ditambahkan.');

        $this->closeModal();
    }

    public function closeModal(): void
    {
        $this->showFormModal = false;

        $this->resetForm();
    }

    public function resetForm(): void
    {
        $this->reset(['loan', 'previousLoan', 'member_id', 'loan_number', 'loan_date']);

        $this->type = LoanType::Loan->value;
        $this->principal = 0;
        $this->principalFormatted = '0';
        $this->interest_percent = 5;
        $this->interest_amount = 0;
        $this->amount = 0;
        $this->remaining = 0;
        $this->disbursement = 0;
        $this->status = LoanStatus::Running->value;
        $this->isEdit = false;

        $this->resetValidation();
    }

    public function confirmDelete(int $id): void
    {
        $loan = Loan::query()->with('member')->findOrFail($id);

        $this->authorize('delete', $loan);

        $this->dispatch('confirm-delete', action: 'delete-loan', id: $loan->id, text: "{$loan->loan_number} - {$loan->member->name}");
    }

    #[On('delete-loan')]
    public function delete(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $loan = Loan::query()->with('payments')->lockForUpdate()->findOrFail($id);

            $this->authorize('delete', $loan);

            $paymentDates = $loan->payments->pluck('payment_date')->filter()->map(fn($date) => $date->format('Y-m-d'))->unique()->values();

            $loan->payments()->delete();

            $savingService = app(SavingService::class);

            $savingService->removeLoan($loan);

            foreach ($paymentDates as $date) {
                $savingService->syncInstallmentByDate($date);
            }

            $loan->delete();
        });

        $this->dispatch('loan-saved');

        $this->dispatch('swal', icon: 'success', title: 'Berhasil', text: 'Pinjaman, pembayaran, dan transaksi simpanan berhasil dihapus.');
    }
};
?>

<div class="space-y-5">

    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">
                {{ __('app.loan.title') }}
            </flux:heading>

            <flux:text class="mt-1">
                {{ __('app.loan.subtitle') }}
            </flux:text>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="create">
            {{ __('app.actions.create') }}
            {{ __('app.loan.singular') }}
        </flux:button>
    </div>

    {{-- Search --}}
    <flux:card class="border-none! p-4">
        <div class="max-w-xl">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass"
                :placeholder="__('app.loan.search')" />
        </div>
    </flux:card>

    {{-- Table --}}
    <flux:card class="overflow-hidden border-none!">
        <flux:table>
            <flux:table.columns>
                <flux:table.column class="w-12">#</flux:table.column>

                <flux:table.column class="cursor-pointer" wire:click="sortBy('loan_number')">
                    <div class="flex items-center gap-1">
                        {{ __('app.loan.loan_number') }}

                        @include('components.sort-icon', [
                            'field' => 'loan_number',
                        ])
                    </div>
                </flux:table.column>

                <flux:table.column>
                    {{ __('app.loan.name') }}
                </flux:table.column>

                <flux:table.column class="cursor-pointer" wire:click="sortBy('loan_date')">
                    <div class="flex items-center gap-1">
                        {{ __('app.loan.date') }}

                        @include('components.sort-icon', [
                            'field' => 'loan_date',
                        ])
                    </div>
                </flux:table.column>

                <flux:table.column class="cursor-pointer" wire:click="sortBy('type')">
                    <div class="flex items-center gap-1">
                        {{ __('app.loan.type') }}

                        @include('components.sort-icon', [
                            'field' => 'type',
                        ])
                    </div>
                </flux:table.column>

                <flux:table.column class="cursor-pointer text-right" wire:click="sortBy('principal')">
                    <div class="flex items-center justify-end gap-1">
                        {{ __('app.loan.principal') }}

                        @include('components.sort-icon', [
                            'field' => 'principal',
                        ])
                    </div>
                </flux:table.column>

                <flux:table.column class="text-right">
                    {{ __('app.loan.interest') }}
                </flux:table.column>

                <flux:table.column class="text-right">
                    {{ __('app.loan.interest_amount') }}
                </flux:table.column>

                <flux:table.column class="text-right">
                    {{ __('app.loan.amount') }}
                </flux:table.column>

                <flux:table.column class="cursor-pointer text-right" wire:click="sortBy('remaining')">
                    <div class="flex items-center justify-end gap-1">
                        {{ __('app.loan.remaining') }}

                        @include('components.sort-icon', [
                            'field' => 'remaining',
                        ])
                    </div>
                </flux:table.column>

                <flux:table.column class="cursor-pointer" wire:click="sortBy('status')">
                    <div class="flex items-center gap-1">
                        {{ __('app.loan.status') }}

                        @include('components.sort-icon', [
                            'field' => 'status',
                        ])
                    </div>
                </flux:table.column>

                <flux:table.column>
                    {{ __('app.loan.creator') }}
                </flux:table.column>

                <flux:table.column class="text-right">
                    {{ __('app.actions.action') }}
                </flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($this->loans as $loan)
                    <flux:table.row wire:key="loan-{{ $loan->id }}"
                        class="transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                        <flux:table.cell class="text-zinc-500">
                            {{ $this->loans->firstItem() + $loop->index }}
                        </flux:table.cell>

                        <flux:table.cell>
                            <span class="font-medium whitespace-nowrap">
                                {{ $loan->loan_number }}
                            </span>
                        </flux:table.cell>

                        <flux:table.cell>
                            <span class="font-medium whitespace-nowrap">
                                {{ $loan->member?->name }}
                            </span>
                        </flux:table.cell>

                        <flux:table.cell>
                            <span>{{ $loan->waktu }}</span>
                        </flux:table.cell>

                        <flux:table.cell>
                            <flux:badge :color="$loan->type->color()" size="sm">
                                {{ $loan->type->label() }}
                            </flux:badge>
                        </flux:table.cell>

                        <flux:table.cell class="text-right">
                            <span class="font-medium tabular-nums whitespace-nowrap">
                                {{ idr($loan->principal) }}
                            </span>
                        </flux:table.cell>

                        <flux:table.cell class="text-right">
                            <span class="font-medium tabular-nums whitespace-nowrap">
                                {{ $loan->interest_percent }}%
                            </span>
                        </flux:table.cell>

                        <flux:table.cell class="text-right">
                            <span class="tabular-nums whitespace-nowrap">
                                {{ idr($loan->interest_amount) }}
                            </span>
                        </flux:table.cell>

                        <flux:table.cell class="text-right">
                            <span class="font-semibold tabular-nums whitespace-nowrap">
                                {{ idr($loan->amount) }}
                            </span>
                        </flux:table.cell>

                        <flux:table.cell class="text-right">
                            <span @class([
                                'font-semibold tabular-nums whitespace-nowrap',
                                'text-red-600 dark:text-red-400' => $loan->remaining > 0,
                                'text-green-600 dark:text-green-400' => $loan->remaining <= 0,
                            ])>
                                {{ idr($loan->remaining) }}
                            </span>
                        </flux:table.cell>

                        <flux:table.cell>
                            <flux:badge :color="$loan->status->color()" size="sm">
                                {{ $loan->status->label() }}
                            </flux:badge>
                        </flux:table.cell>

                        <flux:table.cell>
                            <span class="whitespace-nowrap">
                                {{ $loan->creator?->name ?? 'Pembuat belum diketahui' }}
                            </span>
                        </flux:table.cell>

                        <flux:table.cell>
                            <div class="flex justify-end gap-1">
                                @can('update', $loan)
                                    <flux:button size="sm" variant="ghost" icon="pencil-square"
                                        wire:click="edit({{ $loan->id }})"
                                        :tooltip="__('app.loan.tooltip_edit', [
                                            'name' => __('app.loan.singular'),
                                        ])" />
                                @endcan

                                @can('delete', $loan)
                                    <flux:button size="sm" variant="ghost" icon="trash"
                                        class="text-red-500 hover:text-red-600"
                                        wire:click="confirmDelete({{ $loan->id }})"
                                        :tooltip="__('app.loan.tooltip_delete', [
                                            'name' => __('app.loan.singular'),
                                        ])" />
                                @endcan
                            </div>
                        </flux:table.cell>

                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="12">
                            <div class="flex flex-col items-center justify-center py-12 text-center">
                                <flux:icon name="banknotes" class="size-10 text-zinc-400" />

                                <flux:heading size="sm" class="mt-3">
                                    {{ __('app.loan.empty') }}
                                </flux:heading>

                                <flux:text class="mt-1">
                                    {{ __('app.loan.empty_description') }}
                                </flux:text>

                                <flux:button class="mt-4" variant="primary" icon="plus" wire:click="create">
                                    {{ __('app.actions.create') }}
                                    {{ __('app.loan.singular') }}
                                </flux:button>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    {{-- Pagination --}}
    {{ $this->loans->links() }}

    {{-- Loan Form Modal --}}
    <flux:modal wire:model="showFormModal" class="w-sm md:w-3xl" :dismissible="false">
        <form wire:submit="save">
            <div class="flex max-h-[85vh] flex-col">

                {{-- Header --}}
                <header class="shrink-0 border-b border-zinc-200 pb-4 dark:border-zinc-700">
                    <flux:heading size="lg">
                        {{ $isEdit
                            ? __('app.actions.edit') . ' ' . __('app.loan.singular')
                            : __('app.actions.add') . ' ' . __('app.loan.singular') }}
                    </flux:heading>

                    <flux:text class="mt-1">
                        {{ $isEdit ? __('app.loan.form_edit_description') : __('app.loan.form_create_description') }}
                    </flux:text>
                </header>

                {{-- Content --}}
                <div class="min-h-0 flex-1 overflow-y-auto px-1 py-5">
                    <div class="space-y-6">

                        {{-- Loan Information --}}
                        <section class="space-y-4">
                            <div>
                                <flux:heading size="sm">
                                    {{ __('app.loan.information') }}
                                </flux:heading>

                                <flux:text size="sm" class="mt-1">
                                    {{ __('app.loan.information_description') }}
                                </flux:text>
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <flux:field>
                                    <flux:select :label="__('app.loan.name')" wire:model.live="member_id"
                                        :disabled="$isEdit">
                                        <option value="" disabled>
                                            -- {{ __('app.loan.form_select') }} --
                                        </option>

                                        @foreach ($this->members as $member)
                                            <option value="{{ $member->id }}">
                                                {{ $member->npk }} - {{ $member->name }}
                                            </option>
                                        @endforeach
                                    </flux:select>
                                </flux:field>

                                <flux:field>
                                    <flux:input :label="__('app.loan.loan_number')" wire:model="loan_number" readonly />
                                </flux:field>

                                <flux:field>
                                    <flux:select :label="__('app.loan.type_loan')" wire:model.live="type">
                                        @foreach (LoanType::cases() as $typeOption)
                                            <option value="{{ $typeOption->value }}">
                                                {{ $typeOption->label() }}
                                            </option>
                                        @endforeach
                                    </flux:select>
                                </flux:field>

                                <flux:field>
                                    <flux:input type="date" :label="__('app.loan.date_loan')"
                                        wire:model="loan_date" />
                                </flux:field>
                            </div>
                        </section>

                        <flux:separator />

                        {{-- Loan Value --}}
                        <section class="space-y-4">
                            <div>
                                <flux:heading size="sm">
                                    {{ __('app.loan.information_value') }}
                                </flux:heading>

                                <flux:text size="sm" class="mt-1">
                                    {{ __('app.loan.information_value_description') }}
                                </flux:text>
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <flux:field class="sm:col-span-2">
                                    <flux:input :label="__('app.loan.principal')" wire:model.live="principalFormatted"
                                        inputmode="numeric" placeholder="0" />

                                    <flux:error name="principal" />
                                    <flux:error name="principalFormatted" />
                                </flux:field>

                                <flux:input :label="__('app.loan.interest')"
                                    :value="$interest_percent.
                                    '%'" readonly />

                                <flux:input :label="__('app.loan.interest_amount')" :value="idr($interest_amount)"
                                    readonly />

                                <div class="sm:col-span-2">
                                    <flux:card class="bg-zinc-50 dark:bg-zinc-800/50">
                                        <div class="flex items-center justify-between gap-4">
                                            <div>
                                                <flux:text size="sm">
                                                    {{ __('app.loan.amount') }}
                                                </flux:text>

                                                <flux:text size="xs" class="mt-1">
                                                    {{ __('app.loan.principal') }}
                                                    +
                                                    {{ __('app.loan.interest') }}
                                                </flux:text>
                                            </div>

                                            <flux:heading size="lg" class="tabular-nums">
                                                {{ idr($amount) }}
                                            </flux:heading>
                                        </div>
                                    </flux:card>
                                </div>
                            </div>
                        </section>

                        {{-- Previous Loan --}}
                        @if ($previousLoan)
                            <flux:separator />

                            <flux:card>
                                <section class="space-y-4">
                                    <div>
                                        <flux:heading size="sm">
                                            {{ __('app.loan.previous_loan') }}
                                        </flux:heading>

                                        <flux:text size="sm" class="mt-1">
                                            {{ __('app.loan.previous_loan_description') }}
                                        </flux:text>
                                    </div>

                                    <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
                                        <div class="flex items-center justify-between gap-4 py-3">
                                            <flux:text>
                                                {{ __('app.loan.loan_number') }}
                                            </flux:text>

                                            <flux:text class="font-medium">
                                                {{ $previousLoan->loan_number }}
                                            </flux:text>
                                        </div>

                                        <div class="flex items-center justify-between gap-4 py-3">
                                            <flux:text>
                                                {{ __('app.loan.remaining') }}
                                            </flux:text>

                                            <flux:text
                                                class="font-semibold tabular-nums text-red-600 dark:text-red-400">
                                                {{ idr($previousLoan->remaining) }}
                                            </flux:text>
                                        </div>

                                        <div class="flex items-center justify-between gap-4 py-3">
                                            <flux:text>
                                                {{ __('app.loan.previous_loan_disbursement') }}
                                            </flux:text>

                                            <flux:text
                                                class="font-bold tabular-nums text-green-600 dark:text-green-400">
                                                {{ idr($disbursement) }}
                                            </flux:text>
                                        </div>
                                    </div>
                                </section>
                            </flux:card>
                        @endif
                    </div>
                </div>

                {{-- Footer --}}
                <footer class="shrink-0 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                    <div class="flex justify-end gap-2">
                        <flux:button type="button" variant="ghost" wire:click="closeModal">
                            {{ __('app.actions.cancel') }}
                        </flux:button>

                        <flux:button type="submit" variant="primary">
                            {{ $isEdit ? __('app.actions.update') : __('app.actions.save') }}
                        </flux:button>
                    </div>
                </footer>
            </div>
        </form>
    </flux:modal>
</div>
