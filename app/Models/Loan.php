<?php

namespace App\Models;

use App\Enums\LoanStatus;
use App\Enums\LoanType;
use App\Enums\PaymentStatus;
use App\Enums\NotificationType;
use App\Models\Notification;
use App\Models\Payment;
use App\Services\NotificationService;
use App\Services\SavingService;
use App\Traits\HasIndonesianDate;
use Carbon\Carbon;
use Database\Factories\LoanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property LoanType $type
 * @property LoanStatus $status
 * @property float $disbursement
 * @property-read float $total_amount
 * @property-read float $total_paid
 * @property-read float $remaining_amount
 * @property-read Payment|null $current_payment
 * @property-read int $next_payment_count
 * @property-read string $payment_progress
 * @property-read bool $can_pay
 * @property-read Payment|null $last_payment
 * @property-read PaymentStatus|null $payment_status
 * @property-read bool $has_outstanding_overdue
 */
class Loan extends Model
{
    /** @use HasFactory<LoanFactory> */
    use HasFactory;

    use HasIndonesianDate;

    protected $fillable = [
        'user_id',
        'member_id',
        'loan_number',
        'previous_loan_id',
        'loan_date',
        'type',
        'principal',
        'interest_percent',
        'interest_amount',
        'amount',
        'remaining',
        'disbursement',
        'status',
    ];

    protected $with = [
        'member',
    ];

    protected function casts(): array
    {
        return [
            'loan_date' => 'date',
            'principal' => 'float',
            'interest_percent' => 'float',
            'interest_amount' => 'float',
            'amount' => 'float',
            'remaining' => 'float',
            'disbursement' => 'float',
            'type' => LoanType::class,
            'status' => LoanStatus::class,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Loan, $this> */
    public function previousLoan(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_loan_id');
    }

    /** @return HasMany<Loan, $this> */
    public function nextLoans(): HasMany
    {
        return $this->hasMany(self::class, 'previous_loan_id');
    }

    /** @return HasOne<Loan, $this> */
    public function overdueLoan(): HasOne
    {
        return $this->hasOne(self::class, 'previous_loan_id');
    }

    /** @return HasMany<Notification, $this> */
    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    /**
     * @param  Builder<Loan>  $query
     * @return Builder<Loan>
     */
    public function scopeSearch(
        Builder $query,
        ?string $search
    ): Builder {
        return $query->when($search, function (Builder $query) use ($search) {
            $query->where(function (Builder $query) use ($search) {
                $query
                    ->where('loan_number', 'like', "%{$search}%")
                    ->orWhereHas('member', function (Builder $query) use ($search) {
                        $query->where('name', 'like', "%{$search}%");
                    })
                    ->orWhere('loan_date', 'like', "%{$search}%");
            });
        });
    }

    /**
     * @param  Builder<Loan>  $query
     * @return Builder<Loan>
     */
    public function scopeIsCustomer(Builder $query): Builder
    {
        return $query->whereIn('status', [
            LoanStatus::Running->value,
            LoanStatus::Finish->value,
            LoanStatus::Overdue->value,
        ]);
    }

    /**
     * @param  Builder<Loan>  $query
     * @return Builder<Loan>
     */
    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('status', LoanStatus::Running->value);
    }

    /**
     * @param  Builder<Loan>  $query
     * @return Builder<Loan>
     */
    public function scopeCanBePaid(Builder $query): Builder
    {
        return $query
            ->withCount('payments')
            ->having('payments_count', '<', 6);
    }

    /*
    |--------------------------------------------------------------------------
    | Meeting
    |--------------------------------------------------------------------------
    |
    | Loan yang tampil pada Meeting:
    |
    | - Status running
    | - Pembayaran belum 6x
    | - Loan dibuat sebelum tanggal meeting
    | - Loan yang dibuat tepat pada hari meeting
    |   baru muncul pada meeting berikutnya
    |
    */

    /**
     * @param  Builder<Loan>  $query
     * @return Builder<Loan>
     */
    public function scopeForMeeting(
        Builder $query,
        Meeting $meeting
    ): Builder {
        return $query
            ->running()
            ->canBePaid()
            ->with([
                'payments' => fn($q) => $q->where(
                    'meeting_id',
                    $meeting->id
                ),
            ])
            ->whereDate('loan_date', '<', $meeting->meeting_date);
    }

    /*
    |--------------------------------------------------------------------------
    | Date Helper
    |--------------------------------------------------------------------------
    */

    protected function getDateColumn(): string
    {
        return 'loan_date';
    }

    /*
    |--------------------------------------------------------------------------
    | Loan Calculation
    |--------------------------------------------------------------------------
    */

    public static function getInterestPercent(LoanType $type): int
    {
        return match ($type) {
            LoanType::Loan => 5,
            LoanType::LoanOverdue => 10,
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Model Events
    |--------------------------------------------------------------------------
    */

    protected static function booted(): void
    {
        static::saving(function (Loan $loan) {
            /*
             * Jasa berdasarkan jenis loan.
             */
            $loan->interest_percent = self::getInterestPercent($loan->type);

            $loan->interest_amount =
                ($loan->principal * $loan->interest_percent) / 100;

            $loan->amount = $loan->principal + $loan->interest_amount;

            /*
             * Loan baru selalu mulai dari total amount.
             */
            if (! $loan->exists) {
                $loan->remaining = $loan->amount;
            }

            /*
             * Status otomatis.
             *
             * Overdue dipertahankan selama
             * masih mempunyai sisa hutang.
             */
            if ($loan->remaining <= 0) {
                $loan->status = LoanStatus::Finish;
            } elseif ($loan->status !== LoanStatus::Overdue) {
                $loan->status = LoanStatus::Running;
            }

            /*
             * Loan Overdue tidak menghasilkan
             * pencairan uang baru.
             */
            if ($loan->type === LoanType::LoanOverdue) {
                $loan->disbursement = 0;
            } elseif ($loan->previousLoan) {
                $loan->disbursement = max(
                    0,
                    $loan->principal - $loan->previousLoan->remaining
                );
            } else {
                $loan->disbursement = $loan->principal;
            }
        });

        static::deleting(function (Loan $loan) {
            $loan->notifications()->delete();
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Create Overdue Loan
    |--------------------------------------------------------------------------
    */

    public function createOverdueLoanIfNeeded(): ?Loan
    {
        /*
         * Hanya Loan biasa yang dapat berubah menjadi overdue.
         */
        if (
            $this->type !== LoanType::Loan
            || $this->payments()->count() < 6
            || $this->remaining <= 0
        ) {
            return null;
        }

        /*
         * Cek apakah overdue sudah dibuat.
         */
        $overdueExists = self::query()
            ->where('previous_loan_id', $this->id)
            ->where('type', LoanType::LoanOverdue)
            ->exists();

        if ($overdueExists) {
            return null;
        }

        /*
         * Tanggal pembuatan Loan Overdue.
         */
        $loanDate = today();

        /*
         * Buat Loan Overdue.
         */
        $overdue = self::create([
            'user_id' => $this->user_id,
            'member_id' => $this->member_id,
            'previous_loan_id' => $this->id,
            'loan_number' => self::generateOverdueLoanNumber(today()->toDateString()),
            'loan_date' => $loanDate,
            'type' => LoanType::LoanOverdue,
            'principal' => $this->remaining,
            'interest_percent' => 10,
            'disbursement' => 0,
            'status' => LoanStatus::Running,
        ]);

        /*
         * Loan lama menjadi overdue.
         */
        $this->update([
            'status' => LoanStatus::Overdue,
        ]);

        /*
        * Catat Loan Overdue ke Saving.
        */
        app(SavingService::class)->recordLoan($overdue);

        /*
        * Buat notifikasi OVD terlebih dahulu.
        */
        app(NotificationService::class)->loanOverdueCreated($overdue);

        /*
        * Hapus hanya notifikasi pinjaman lama
        * yang sudah digantikan oleh notifikasi OVD.
        */
        $this->notifications()
            ->where('type', NotificationType::LoanCreated)
            ->delete();

        return $overdue;
    }

    /*
    |--------------------------------------------------------------------------
    | Loan Number
    |--------------------------------------------------------------------------
    */

    public static function generateLoanNumber(
        Carbon|string $loanDate
    ): string {
        $date = Carbon::parse($loanDate)->format('Ymd');
        $prefix = 'LN' . $date;

        $lastSequence = self::query()
            ->where('loan_number', 'like', $prefix . '%')
            ->pluck('loan_number')
            ->map(
                fn(string $number): int =>
                preg_match('/^LN' . $date . '(\d+)$/', $number, $matches)
                    ? (int) $matches[1]
                    : 0
            )
            ->max() ?? 0;

        return $prefix . sprintf('%03d', $lastSequence + 1);
    }

    public static function generateOverdueLoanNumber(?string $date = null): string
    {
        $date = $date ?? now()->toDateString();
        $prefix = 'OVD' . date('Ymd', strtotime($date));

        $lastNumber = self::query()
            ->where('loan_number', 'like', $prefix . '%')
            ->orderByDesc('loan_number')
            ->value('loan_number');

        $sequence = $lastNumber
            ? ((int) substr($lastNumber, -3)) + 1
            : 1;

        return $prefix . str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */

    /** @return Attribute<float, never> */
    public function totalAmount(): Attribute
    {
        return Attribute::get(
            fn(): float => (float) $this->amount
        );
    }

    /** @return Attribute<float, never> */
    public function totalPaid(): Attribute
    {
        return Attribute::get(
            fn(): float => (float) $this->payments()->sum('amount')
        );
    }

    /** @return Attribute<float, never> */
    public function remainingAmount(): Attribute
    {
        return Attribute::get(
            fn(): float => max(
                0,
                $this->total_amount - $this->total_paid
            )
        );
    }

    /**
     * Payment pada meeting yang sedang dibuka.
     *
     * scopeForMeeting() sudah memfilter relasi payments
     * berdasarkan meeting.
     */

    /** @return Attribute<Payment|null, never> */
    public function currentPayment(): Attribute
    {
        return Attribute::get(
            fn(): ?Payment => $this->payments->first()
        );
    }

    /** @return Attribute<bool, never> */
    public function isPaid(): Attribute
    {
        return Attribute::get(
            fn(): bool => $this->current_payment !== null
        );
    }

    /** @return Attribute<int<1, max>, never> */
    public function nextPaymentCount(): Attribute
    {
        return Attribute::get(
            fn(): int => ($this->payments_count ?? $this->payments()->count()) + 1
        );
    }

    /** @return Attribute<lowercase-string&non-falsy-string, never> */
    public function paymentProgress(): Attribute
    {
        return Attribute::get(
            fn(): string => sprintf(
                '%d/6',
                $this->payments_count ?? $this->payments()->count()
            )
        );
    }

    /** @return Attribute<bool, never> */
    public function canPay(): Attribute
    {
        return Attribute::get(
            fn(): bool => $this->status === LoanStatus::Running
                && ($this->payments_count ?? $this->payments()->count()) < 6
        );
    }

    /** @return Attribute<Payment|null, never> */
    public function lastPayment(): Attribute
    {
        return Attribute::get(
            fn(): ?Payment => $this->payments()
                ->latest('payment_date')
                ->first()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Business Logic
    |--------------------------------------------------------------------------
    */

    public function recalculate(): void
    {
        $totalPaid = $this->payments()
            ->where('amount', '>', 0)
            ->sum('amount');

        $this->remaining = max(
            0,
            $this->amount - $totalPaid
        );

        $this->status = $this->remaining <= 0
            ? LoanStatus::Finish
            : LoanStatus::Running;

        $this->saveQuietly();
    }

    /*
    |--------------------------------------------------------------------------
    | Payment Status
    |--------------------------------------------------------------------------
    */

    /** @return Attribute<PaymentStatus|null, never> */
    protected function paymentStatus(): Attribute
    {
        return Attribute::get(
            function (): ?PaymentStatus {
                $status = $this->current_payment?->status;

                if ($status instanceof PaymentStatus) {
                    return $status;
                }

                return null;
            }
        );
    }

    /** @return Attribute<bool, never> */
    protected function hasOutstandingOverdue(): Attribute
    {
        return Attribute::get(
            fn(): bool => $this->status === LoanStatus::Overdue
                && $this->remaining > 0
        );
    }
}
