<?php

use App\Enums\LoanType;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Loan;
use App\Models\Meeting;
use App\Models\Payment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    public string $search = '';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    #[On('payment-saved')]
    public function refreshPayments(): void
    {
        $this->resetPage();
        unset($this->meetings);
    }

    protected function loadPaymentSummaries(Collection $meetings): void
    {
        if ($meetings->isEmpty()) {
            return;
        }

        $meetingIds = $meetings->pluck('id');

        // Cari pinjaman aktif yang memenuhi syarat pembayaran untuk pertemuan.
        $rows = Loan::query()
            ->select(['loans.id', 'loans.member_id', 'loans.loan_date'])
            ->selectRaw('meetings.id as meeting_id')
            ->leftJoin('meetings', function ($join) {
                $join->whereColumn('loans.loan_date', '<', 'meetings.meeting_date');
            })
            ->whereIn('loans.type', [LoanType::Loan, LoanType::LoanOverdue])
            ->where('loans.status', 'running')
            ->whereIn('meetings.id', $meetingIds)
            ->whereRaw('DATE(loans.loan_date) < DATE(meetings.meeting_date)')
            ->whereRaw('(SELECT COUNT(*) FROM payments WHERE payments.loan_id = loans.id) < 6')
            ->get();

        $payments = Payment::query()
            ->without(['loan', 'meeting'])
            ->whereIn('meeting_id', $meetingIds)
            ->whereIn('loan_id', $rows->pluck('id')->unique())
            ->get()
            ->groupBy(fn($payment) => "{$payment->meeting_id}:{$payment->loan_id}");

        foreach ($meetings as $meeting) {
            $loans = $rows->where('meeting_id', $meeting->id);

            $clear = 0;
            $skip = 0;
            $unpaid = 0;

            foreach ($loans as $loan) {
                $payment = $payments->get("{$meeting->id}:{$loan->id}")?->first();

                if (!$payment) {
                    $unpaid++;
                    continue;
                }

                match ($payment->status) {
                    PaymentStatus::Clear => $clear++,
                    PaymentStatus::Skip => $skip++,
                };
            }

            $meeting->setAttribute('payment_summary', [
                'clear' => $clear,
                'skip' => $skip,
                'unpaid' => $unpaid,
            ]);
        }
    }

    public function with(): array
    {
        $this->authorize('viewAny', Payment::class);

        $meetings = Meeting::search($this->search)->orderByDesc('meeting_date')->orderByDesc('created_at')->paginate(10);

        $this->loadPaymentSummaries($meetings->getCollection());

        return [
            'paymentStatus' => PaymentStatus::class,
            'meetings' => $meetings,
        ];
    }
};
?>

<div class="space-y-5">
    <div>
        <flux:heading size="xl">
            {{ __('app.payment.index.title') }}
        </flux:heading>

        <flux:text class="mt-1">
            {{ __('app.payment.index.subtitle') }}
        </flux:text>
    </div>

    <flux:card class="border-none! p-4">
        <div class="max-w-xl">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass"
                :placeholder="__('app.payment.index.search')" clearable />
        </div>
    </flux:card>

    <flux:card class="overflow-hidden border-none!">
        <flux:table>
            <flux:table.columns>
                <flux:table.column class="w-16">#</flux:table.column>
                <flux:table.column>{{ __('app.payment.index.place') }}</flux:table.column>
                <flux:table.column>{{ __('app.payment.index.date') }}</flux:table.column>
                <flux:table.column>{{ __('app.payment.index.status') }}</flux:table.column>
                <flux:table.column align="center">{{ __('app.actions.action') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @forelse ($meetings as $meeting)
                    @php($summary = $meeting->payment_summary)

                    <flux:table.row wire:key="meeting-{{ $meeting->id }}"
                        class="transition hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                        <flux:table.cell class="text-zinc-500">
                            {{ $meetings->firstItem() + $loop->index }}
                        </flux:table.cell>

                        <flux:table.cell>
                            <span class="font-medium">{{ $meeting->place }}</span>
                        </flux:table.cell>

                        <flux:table.cell>
                            <div>
                                <div class="font-medium whitespace-nowrap">
                                    {{ $meeting->waktu }}
                                </div>
                                @if ($meeting->meeting_date)
                                    <div class="text-xs text-zinc-500">
                                        {{ $meeting->jam }}
                                    </div>
                                @endif
                            </div>
                        </flux:table.cell>

                        <flux:table.cell>
                            <div class="flex items-center gap-2 whitespace-nowrap">
                                <flux:badge :color="$paymentStatus::Clear->color()"
                                    :icon="$paymentStatus::Clear->icon()" size="sm">
                                    {{ $summary['clear'] }}
                                </flux:badge>
                                <flux:badge :color="$paymentStatus::Skip->color()" :icon="$paymentStatus::Skip->icon()"
                                    size="sm">
                                    {{ $summary['skip'] }}
                                </flux:badge>
                                <flux:badge color="red" icon="x-circle" size="sm">
                                    {{ $summary['unpaid'] }}
                                </flux:badge>
                            </div>
                        </flux:table.cell>

                        <flux:table.cell>
                            <div class="flex justify-center">
                                <flux:button size="sm" variant="ghost" icon="eye"
                                    :href="route('payment.show', $meeting)" wire:navigate>
                                    {{ __('app.actions.view') }}
                                </flux:button>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @empty
                    <flux:table.row>
                        <flux:table.cell colspan="5">
                            <div class="flex flex-col items-center justify-center py-12 text-center">
                                <div
                                    class="flex size-14 items-center justify-center rounded-2xl bg-zinc-100 dark:bg-zinc-800">
                                    <flux:icon name="calendar-days" class="size-7 text-zinc-400" />
                                </div>
                                <flux:heading size="lg" class="mt-4">
                                    {{ __('app.payment.index.empty') }}
                                </flux:heading>
                                <flux:text class="mt-1 max-w-sm text-zinc-500">
                                    {{ __('app.payment.index.empty_description') }}
                                </flux:text>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforelse
            </flux:table.rows>
        </flux:table>
    </flux:card>

    @if ($meetings->hasPages())
        {{ $meetings->links() }}
    @endif
</div>
