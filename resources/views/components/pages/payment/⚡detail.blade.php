<?php

use App\Models\Payment;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public Payment $payment;

    public function mount(Payment $payment): void
    {
        $this->authorize('viewAny', Payment::class);

        $this->payment = $payment->load(['loan.member', 'loan.payments', 'creator']);
    }

    #[Computed]
    public function totalPaid(): float
    {
        return (float) $this->payment->loan->payments()->where('payment_count', '<=', $this->payment->payment_count)->sum('amount');
    }

    #[Computed]
    public function remaining(): float
    {
        return (float) $this->payment->loan->remaining;
    }
};
?>

<div class="space-y-5">
    <div>
        <flux:heading size="xl">
            {{ __('app.payment.detail.title') }}
        </flux:heading>
        <flux:text class="mt-1">
            {{ __('app.payment.detail.subtitle') }}
        </flux:text>
    </div>

    {{-- Informasi pinjaman --}}
    <flux:card class="border-none!">
        <div class="space-y-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <flux:text size="sm" class="font-medium">
                        {{ __('app.payment.detail.loan_number') }}
                    </flux:text>
                    <flux:heading size="lg" class="mt-1">
                        {{ $payment->loan->loan_number }}
                    </flux:heading>
                </div>

                <flux:badge :color="$payment->status->color()" size="sm">
                    {{ $payment->status->label() }}
                </flux:badge>
            </div>

            <flux:separator />

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <div class="flex items-center gap-3">
                    <flux:avatar size="sm" :name="$payment->loan->member->name" circle color="auto" />
                    <div>
                        <flux:text size="sm" class="font-medium">
                            {{ __('app.payment.detail.name') }}
                        </flux:text>
                        <div class="mt-1 font-semibold">
                            {{ $payment->loan->member->name }}
                        </div>
                    </div>
                </div>

                <div class="flex items-center gap-3">
                    <flux:icon name="calendar-days" class="mt-0.5 size-7 text-slate-500" />
                    <div>
                        <flux:text size="sm" class="font-medium">
                            {{ __('app.payment.detail.date') }}
                        </flux:text>
                        <div class="mt-1 font-medium">{{ $payment->waktu }}</div>
                    </div>
                </div>

                <div class="flex items-center gap-3">
                    <flux:icon name="banknotes" class="mt-0.5 size-7 text-slate-500" />
                    <div>
                        <flux:text size="sm" class="font-medium">
                            {{ __('app.payment.detail.principal') }}
                        </flux:text>
                        <div class="mt-1 font-semibold">
                            {{ idr($payment->loan->principal) }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </flux:card>

    {{-- Ringkasan pembayaran --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
        <flux:card class="border-none!">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <flux:text size="sm" class="font-medium">
                        {{ __('app.payment.detail.amount') }}
                    </flux:text>
                    <flux:heading size="lg" class="mt-2">
                        {{ idr($payment->loan->amount) }}
                    </flux:heading>
                </div>
                <flux:icon name="receipt-percent" class="size-7 text-zinc-500" />
            </div>
        </flux:card>

        <flux:card class="border-none!">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <flux:text size="sm" class="font-medium">
                        {{ __('app.payment.detail.payment_number', [
                            'count' => $payment->payment_count,
                        ]) }}
                    </flux:text>
                    <flux:heading size="lg" class="mt-2">
                        {{ idr($payment->amount) }}
                    </flux:heading>
                </div>
                <flux:icon name="arrow-down-circle" class="size-7 text-zinc-500" />
            </div>
        </flux:card>

        <flux:card class="border-none!">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <flux:text size="sm" class="font-medium">
                        {{ __('app.payment.detail.paid') }}
                    </flux:text>
                    <flux:heading size="lg" class="mt-2 text-green-600">
                        {{ idr($this->totalPaid) }}
                    </flux:heading>
                </div>
                <flux:icon name="check-circle" class="size-7 text-green-600" />
            </div>
        </flux:card>

        <flux:card class="border-none!">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <flux:text size="sm" class="font-medium">
                        {{ __('app.payment.show.agent') }}
                    </flux:text>

                    <flux:heading size="lg" class="mt-2 wrap-break-words">
                        {{ $payment->creator?->name ?? '—' }}
                    </flux:heading>
                </div>

                <flux:icon name="user" class="size-7 shrink-0 text-zinc-500" />
            </div>
        </flux:card>
    </div>

    {{-- Sisa pinjaman setelah pembayaran --}}
    <flux:card class="border-none!">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <flux:text size="sm" class="font-medium">
                    {{ __('app.payment.detail.remaining') }}
                </flux:text>
                <flux:heading size="xl" class="mt-1 text-red-600">
                    {{ idr($payment->remaining_after_payment) }}
                </flux:heading>
            </div>
            <flux:icon name="exclamation-circle" class="hidden size-12 text-red-500 sm:block" />
        </div>
    </flux:card>

    {{-- Catatan pembayaran --}}
    <flux:card class="border-none!">
        <div class="space-y-2">
            <div class="flex items-center gap-2">
                <flux:icon name="chat-bubble-left" class="size-5 text-zinc-400" />
                <flux:text size="sm" class="font-semibold">
                    {{ __('app.payment.detail.note') }}
                </flux:text>
            </div>

            <flux:text class="leading-relaxed">
                {{ $payment->note ?? '-' }}
            </flux:text>
        </div>
    </flux:card>
</div>
