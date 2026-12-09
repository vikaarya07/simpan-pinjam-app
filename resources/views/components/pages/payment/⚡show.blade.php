<?php

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Livewire\Concerns\WithSorting;
use App\Models\Loan;
use App\Models\Meeting;
use App\Models\Payment;
use App\Services\ReportService;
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

    public Meeting $meeting;

    public string $search = '';

    public bool $showFormModal = false;
    public bool $isEdit = false;

    public ?Loan $loan = null;
    public ?Meeting $paymentMeeting = null;
    public ?Payment $payment = null;

    public ?int $loan_id = null;
    public ?int $meeting_id = null;

    public float $amount = 0;
    public string $amountFormatted = '';
    public string $payment_date = '';
    public string $method = '';
    public ?string $note = null;

    public function mount(Meeting $meeting): void
    {
        $this->authorize('viewAny', Payment::class);

        $this->meeting = $meeting;
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function selectedLoan(): ?Loan
    {
        if (!$this->loan_id) {
            return null;
        }

        return Loan::with('member')->find($this->loan_id);
    }

    public function create(int $loanId): void
    {
        $this->openPaymentFormCreate(loanId: $loanId, meetingId: $this->meeting->id);
    }

    #[On('open-payment-form-create')]
    public function openPaymentFormCreate(int $loanId, int $meetingId): void
    {
        $this->authorize('create', Payment::class);

        $this->resetForm();

        $this->loan = Loan::with('member')->findOrFail($loanId);
        $this->paymentMeeting = Meeting::findOrFail($meetingId);

        if (!$this->loan->can_pay) {
            $this->dispatch('swal', icon: 'error', title: 'Gagal', text: 'Pinjaman sudah lunas atau telah mencapai 6 kali pembayaran.');

            return;
        }

        $this->loan_id = $this->loan->id;
        $this->meeting_id = $this->paymentMeeting->id;
        $this->payment_date = now()->toDateString();
        $this->showFormModal = true;
    }

    public function edit(int $id): void
    {
        $this->openPaymentFormEdit($id);
    }

    #[On('open-payment-form-edit')]
    public function openPaymentFormEdit(int $id): void
    {
        $this->resetForm();

        $payment = Payment::with(['loan.member', 'meeting'])->findOrFail($id);

        $this->authorize('update', $payment);

        $this->payment = $payment;
        $this->loan = $payment->loan;
        $this->paymentMeeting = $payment->meeting;

        $this->isEdit = true;
        $this->loan_id = $payment->loan_id;
        $this->meeting_id = $payment->meeting_id;
        $this->amount = (float) $payment->amount;
        $this->amountFormatted = number_format($payment->amount, 0, ',', '.');
        $this->payment_date = $payment->payment_date->format('Y-m-d');
        $this->method = $payment->method?->value ?? '';
        $this->note = $payment->note;

        $this->showFormModal = true;
    }

    protected function rules(): array
    {
        return [
            'loan_id' => ['required', 'exists:loans,id'],
            'meeting_id' => ['required', 'exists:meetings,id'],
            'amount' => ['required', 'integer', 'min:0'],
            'payment_date' => ['required', 'date'],
            'method' => [Rule::requiredIf($this->amount > 0), 'nullable', Rule::enum(PaymentMethod::class)],
            'note' => ['nullable', 'string'],
        ];
    }

    public function updatedAmountFormatted(string $value): void
    {
        $number = preg_replace('/[^0-9]/', '', $value);

        $this->amount = $number === '' ? 0 : (float) $number;

        $this->amountFormatted = $number === '' ? '' : number_format((float) $number, 0, ',', '.');

        $this->resetValidation('amount');
        $this->resetValidation('amountFormatted');
    }

    public function save(): void
    {
        if (!$this->loan_id || !$this->meeting_id) {
            $this->dispatch('swal', icon: 'error', title: 'Gagal', text: 'Data pinjaman atau pertemuan tidak ditemukan.');

            return;
        }

        if ($this->isEdit) {
            abort_unless($this->payment?->exists, 404);

            $payment = Payment::with('loan')->findOrFail($this->payment->id);

            $this->authorize('update', $payment);

            // Jangan izinkan mengganti pinjaman atau pertemuan
            // milik pembayaran yang sedang diedit.
            if ((int) $this->loan_id !== (int) $payment->loan_id || (int) $this->meeting_id !== (int) $payment->meeting_id) {
                abort(403);
            }

            $this->payment = $payment;
            $this->loan = $payment->loan;
        } else {
            $loan = Loan::findOrFail($this->loan_id);

            $this->authorize('create', Payment::class);

            $this->loan = $loan;
        }

        $maxPayment = (float) $this->loan->remaining;

        if ($this->isEdit && $this->payment) {
            $maxPayment += (float) $this->payment->amount;
        }

        if ($this->amount > $maxPayment) {
            $this->addError('amountFormatted', 'Nominal pembayaran tidak boleh melebihi sisa hutang (' . idr($maxPayment) . ').');

            return;
        }

        $this->validate();

        $exists = Payment::query()
            ->where('loan_id', $this->loan_id)
            ->where('meeting_id', $this->meeting_id)
            ->when($this->isEdit && $this->payment?->id !== null, fn($query) => $query->whereNot('id', $this->payment->id))
            ->exists();

        if ($exists) {
            $this->addError('meeting_id', 'Nasabah sudah melakukan pembayaran pada pertemuan ini.');

            return;
        }

        if ($this->isEdit && $this->payment) {
            $paymentCount = $this->payment->payment_count;
        } else {
            $paymentCount = $this->loan->next_payment_count;

            if ($paymentCount > 6) {
                $this->dispatch('swal', icon: 'error', title: 'Gagal', text: 'Pembayaran sudah mencapai 6 kali.');

                return;
            }
        }

        $data = [
            'user_id' => auth()->id(),
            'loan_id' => $this->loan_id,
            'meeting_id' => $this->meeting_id,
            'payment_count' => $paymentCount,
            'amount' => $this->amount,
            'payment_date' => $this->payment_date,
            'method' => $this->amount > 0 ? $this->method : null,
            'status' => $this->amount > 0 ? PaymentStatus::Clear->value : PaymentStatus::Skip->value,
            'note' => $this->note,
        ];

        $wasEdit = $this->isEdit;

        $payment = DB::transaction(function () use ($data, $wasEdit) {
            if ($wasEdit && $this->payment) {
                $oldPayment = $this->payment->replicate();

                $this->payment->update($data);

                $payment = $this->payment->fresh(['loan.member', 'meeting']);

                app(SavingService::class)->updateInstallment(oldPayment: $oldPayment, payment: $payment);

                $payment->loan->createOverdueLoanIfNeeded();

                return $payment;
            }

            $payment = Payment::create($data);

            app(SavingService::class)->recordInstallment($payment);

            $payment->loan->createOverdueLoanIfNeeded();

            return $payment->fresh(['loan.member', 'meeting']);
        });

        if (!$wasEdit && $payment->amount > 0) {
            app(ReportService::class)->createNotification($payment);
        }

        $this->closeModal();

        $this->dispatch('payment-saved');

        $this->dispatch('swal', icon: 'success', title: 'Berhasil', text: $wasEdit ? 'Pembayaran berhasil diperbarui.' : 'Pembayaran berhasil ditambahkan.');
    }

    public function confirmResetPayment(int $paymentId): void
    {
        $payment = Payment::query()->where('meeting_id', $this->meeting->id)->findOrFail($paymentId);

        $this->authorize('delete', $payment);

        $this->dispatch('confirm-delete', action: 'reset-payment', id: $payment->id, text: 'Pembayaran ini akan dihapus dan dapat diisi kembali.');
    }

    #[On('reset-payment')]
    public function resetPayment(int $id): void
    {
        $payment = Payment::query()->where('meeting_id', $this->meeting->id)->findOrFail($id);

        $this->authorize('delete', $payment);

        $date = $payment->payment_date->format('Y-m-d');

        DB::transaction(function () use ($payment, $date) {
            $payment->delete();

            app(SavingService::class)->syncInstallmentByDate($date);
        });

        $this->dispatch('payment-saved');

        $this->dispatch('swal', icon: 'success', title: 'Berhasil', text: 'Pembayaran berhasil direset dan dapat diisi ulang.');
    }

    #[On('payment-saved')]
    public function refreshPayments(): void
    {
        $this->resetPage();
    }

    public function closeModal(): void
    {
        $this->showFormModal = false;

        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->reset(['payment', 'loan', 'paymentMeeting', 'loan_id', 'meeting_id', 'amount', 'payment_date', 'method', 'note']);

        $this->payment_date = now()->toDateString();
        $this->amount = 0;
        $this->amountFormatted = '';
        $this->isEdit = false;

        $this->resetValidation();
    }

    public function with(): array
    {
        return [
            'loans' => Loan::query()->with('member')->search($this->search)->forMeeting($this->meeting)->orderBy($this->sortField, $this->sortDirection)->paginate(10),

            'paymentMethods' => PaymentMethod::cases(),
        ];
    }
};
?>

<div class="space-y-5">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <flux:heading size="xl">
                {{ __('app.payment.show.title') }}
            </flux:heading>
            <flux:text class="mt-1">
                {{ __('app.payment.show.subtitle') }}
            </flux:text>
        </div>

        <flux:card class="flex items-center gap-3 border-none! px-4 py-3">
            <div
                class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-zinc-100 text-zinc-500 dark:bg-zinc-800">
                <flux:icon name="calendar-days" class="size-5" />
            </div>
            <div class="min-w-0 leading-tight">
                <flux:text size="xs">{{ __('app.payment.show.meet') }}</flux:text>
                <div class="mt-0.5 flex flex-wrap items-center gap-2 text-sm font-semibold">
                    <span>{{ $meeting->place }}</span>
                    <span class="text-zinc-300 dark:text-zinc-600">•</span>
                    <span>{{ $meeting->waktu }}</span>
                </div>
            </div>
        </flux:card>
    </div>

    <flux:card class="overflow-hidden border-none!">
        <div
            class="mb-4 flex flex-col gap-3 border-b border-zinc-200 pb-2 sm:flex-row sm:items-center sm:justify-between dark:border-zinc-700">
            <div>
                <flux:heading size="sm">{{ __('app.payment.show.information') }}</flux:heading>
                <flux:text size="sm" class="mt-1">
                    {{ __('app.payment.show.information_description') }}
                </flux:text>
            </div>
            <flux:badge color="zinc" size="sm">
                {{ $loans->total() }} {{ __('app.payment.show.loan') }}
            </flux:badge>
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column class="w-12">#</flux:table.column>
                <flux:table.column class="cursor-pointer" wire:click="sortBy('loan_number')">
                    <div class="flex items-center gap-1">
                        {{ __('app.payment.show.loan_number') }}
                        @include('components.sort-icon', ['field' => 'loan_number'])
                    </div>
                </flux:table.column>
                <flux:table.column>{{ __('app.payment.show.name') }}</flux:table.column>
                <flux:table.column>{{ __('app.payment.show.payment_number') }}</flux:table.column>
                <flux:table.column>{{ __('app.payment.show.amount') }}</flux:table.column>
                <flux:table.column class="cursor-pointer" wire:click="sortBy('loan_date')">
                    <div class="flex items-center gap-1">
                        {{ __('app.payment.show.loan_date') }}
                        @include('components.sort-icon', ['field' => 'loan_date'])
                    </div>
                </flux:table.column>
                <flux:table.column>{{ __('app.payment.show.method') }}</flux:table.column>
                <flux:table.column>{{ __('app.payment.show.remaining') }}</flux:table.column>
                <flux:table.column>{{ __('app.payment.show.status') }}</flux:table.column>
                <flux:table.column>{{ __('app.payment.show.agent') }}</flux:table.column>
                <flux:table.column class="text-right">{{ __('app.actions.action') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($loans as $loan)
                    <flux:table.row wire:key="loan-{{ $loan->id }}"
                        class="transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                        <flux:table.cell class="text-zinc-500">
                            {{ $loans->firstItem() + $loop->index }}
                        </flux:table.cell>

                        <flux:table.cell>
                            <div class="space-y-1">
                                <div class="font-medium whitespace-nowrap">{{ $loan->loan_number }}</div>
                                <flux:badge size="sm" :color="$loan->type->color()">
                                    {{ $loan->type->label() }}
                                </flux:badge>
                            </div>
                        </flux:table.cell>

                        <flux:table.cell>
                            <div class="flex items-center gap-3">
                                <flux:avatar size="sm" :name="$loan->member->name" circle color="auto" />
                                <div class="min-w-0">
                                    @if ($loan->member->npk)
                                        <flux:text size="xs" class="font-semibold">{{ $loan->member->npk }}
                                        </flux:text>
                                    @endif
                                    <div class="truncate font-medium">{{ $loan->member->name }}</div>
                                </div>
                            </div>
                        </flux:table.cell>

                        <flux:table.cell>
                            <flux:badge color="zinc" size="sm">{{ $loan->payment_progress }}</flux:badge>
                        </flux:table.cell>

                        <flux:table.cell>
                            <span class="font-medium tabular-nums whitespace-nowrap">{{ idr($loan->amount) }}</span>
                        </flux:table.cell>

                        <flux:table.cell>
                            <flux:text class="whitespace-nowrap">{{ $loan->waktu }}</flux:text>
                        </flux:table.cell>

                        <flux:table.cell>
                            <flux:badge size="sm" :color="$loan->current_payment?->method?->color() ?? 'zinc'">
                                {{ $loan->current_payment?->method?->label() ?? '-' }}
                            </flux:badge>
                        </flux:table.cell>

                        <flux:table.cell>
                            <span @class([
                                'font-semibold tabular-nums whitespace-nowrap',
                                'text-red-600 dark:text-red-400' => $loan->remaining > 0,
                                'text-green-600 dark:text-green-400' => $loan->remaining <= 0,
                            ])>
                                {{ idr($loan->remaining) }}
                            </span>
                        </flux:table.cell>

                        <flux:table.cell>
                            <flux:badge size="sm" :color="$loan->payment_status?->color() ?? 'red'">
                                {{ $loan->payment_status?->label() ?? __('app.payment.show.unpaid') }}
                            </flux:badge>
                        </flux:table.cell>

                        <flux:table.cell>
                            {{ $loan->current_payment?->creator?->name ?? '—' }}
                        </flux:table.cell>

                        <flux:table.cell>
                            <div class="flex justify-end gap-1">
                                @if ($loan->current_payment)
                                    <flux:button size="sm" variant="ghost" icon="eye"
                                        :href="route('payment.detail', $loan->current_payment)"
                                        :tooltip="__('app.payment.show.tooltip_view', ['name' => __('app.payment.show.singular')])"
                                        wire:navigate />
                                    <flux:button size="sm" variant="ghost" icon="pencil-square"
                                        wire:click="edit({{ $loan->current_payment->id }})"
                                        :tooltip="__('app.payment.show.tooltip_edit', ['name' => __('app.payment.show.singular')])" />
                                    <flux:button size="sm" variant="ghost" icon="arrow-uturn-left"
                                        class="text-red-500 hover:text-red-600"
                                        wire:click="confirmResetPayment({{ $loan->current_payment->id }})"
                                        :tooltip="__('app.payment.show.tooltip_reset', ['name' => __(
                                            'app.payment.show.singular')])" />
                                @else
                                    <flux:button size="sm" variant="primary" icon="banknotes"
                                        wire:click="create({{ $loan->id }})">
                                        {{ __('app.actions.pay') }}
                                    </flux:button>
                                @endif
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="10">
                            <div class="flex flex-col items-center justify-center py-12 text-center">
                                <div
                                    class="flex size-14 items-center justify-center rounded-2xl bg-zinc-100 dark:bg-zinc-800">
                                    <flux:icon name="clipboard-document-list" class="size-7 text-zinc-400" />
                                </div>
                                <flux:heading size="sm" class="mt-3">
                                    {{ __('app.payment.show.empty') }}
                                </flux:heading>
                                <flux:text class="mt-1">
                                    {{ __('app.payment.show.empty_description') }}
                                </flux:text>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    @if ($loans->hasPages())
        <div class="pt-2">{{ $loans->links() }}</div>
    @endif

    <flux:modal wire:model="showFormModal" class="w-sm md:w-3xl" :dismissible="false">
        <form wire:submit="save" class="flex max-h-[85vh] flex-col">
            <div class="shrink-0 pb-5">
                <flux:heading size="lg">
                    {{ $isEdit ? __('app.payment.show.form_edit_title') : __('app.payment.show.form_create_title') }}
                </flux:heading>
                <flux:text class="mt-1">{{ __('app.payment.show.form_description') }}</flux:text>
            </div>

            <div class="min-h-0 flex-1 space-y-5 overflow-y-auto px-1 py-2">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <flux:input :label="__('app.payment.show.meet')" :value="$paymentMeeting?->place" readonly />
                    <flux:input :label="__('app.payment.show.loan_number')" :value="$this->selectedLoan?->loan_number"
                        readonly />
                    <flux:input :label="__('app.payment.show.name')" :value="$this->selectedLoan?->member?->name"
                        readonly />
                    <flux:input :label="__('app.payment.show.payment_number')"
                        :value="$isEdit ? $payment?->payment_count : $this->selectedLoan?->next_payment_count"
                        readonly />
                    <flux:input :label="__('app.payment.show.amount')"
                        :value="$this->selectedLoan ? idr($this->selectedLoan->amount) : ''" readonly />
                    <flux:input :label="__('app.payment.show.remaining')"
                        :value="$this->selectedLoan ? idr($this->selectedLoan->remaining) : ''" readonly />
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <flux:input :label="__('app.payment.show.payment_amount')"
                            wire:model.live.debounce.300ms="amountFormatted" placeholder="0" inputmode="numeric" />
                    </div>

                    <flux:input :label="__('app.payment.show.payment_date')" type="date"
                        wire:model="payment_date" />

                    @if ($amount > 0)
                        <flux:select :label="__('app.payment.show.method')" wire:model="method">
                            <option value="" disabled>-- {{ __('app.payment.show.form_select') }} --</option>
                            @foreach ($paymentMethods as $paymentMethod)
                                <option value="{{ $paymentMethod->value }}">{{ $paymentMethod->label() }}</option>
                            @endforeach
                        </flux:select>
                    @endif
                </div>

                @error('meeting_id')
                    <flux:error name="meeting_id">{{ $message }}</flux:error>
                @enderror

                <flux:field>
                    <flux:textarea :label="__('app.payment.show.note')" wire:model="note" rows="auto"
                        :placeholder="__('app.payment.show.note_value')" />
                </flux:field>
            </div>

            <div class="shrink-0 pt-5">
                <div class="flex justify-end gap-2">
                    <flux:button variant="ghost" type="button" wire:click="closeModal">
                        {{ __('app.actions.cancel') }}
                    </flux:button>
                    <flux:button variant="primary" type="submit">
                        {{ $isEdit ? __('app.actions.update') : __('app.actions.save') }}
                    </flux:button>
                </div>
            </div>
        </form>
    </flux:modal>
</div>
