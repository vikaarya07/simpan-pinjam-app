<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Traits\HasIndonesianDate;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property PaymentStatus $status
 * @property PaymentMethod|null $method
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    use HasIndonesianDate;

    protected $fillable = [
        'user_id',
        'loan_id',
        'meeting_id',
        'amount',
        'payment_date',
        'payment_count',
        'method',
        'status',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'float',
            'status' => PaymentStatus::class,
            'method' => PaymentMethod::class,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    /** @return BelongsTo<Loan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /** @return BelongsTo<Meeting, $this> */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }

    /** @return HasMany<Notification, $this> */
    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /*
    |--------------------------------------------------------------------------
    | Date Helper
    |--------------------------------------------------------------------------
    */

    protected function getDateColumn(): string
    {
        return 'payment_date';
    }

    /*
    |--------------------------------------------------------------------------
    | Search Scope
    |--------------------------------------------------------------------------
    */

    /**
     * @param  Builder<Payment>  $query
     * @return Builder<Payment>
     */
    public function scopeSearch(
        Builder $query,
        ?string $search
    ): Builder {
        return $query->when(
            $search,
            function (Builder $query) use ($search): void {
                $query->where(function (Builder $q) use ($search): void {
                    $q->where('place', 'like', "%{$search}%")
                        ->orWhere('meeting_date', 'like', "%{$search}%");
                });
            }
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Model Events
    |--------------------------------------------------------------------------
    */

    protected static function booted(): void
    {
        // amount > 0 => Clear
        // amount = 0 => Skip
        static::saving(function (Payment $payment): void {
            $payment->status = $payment->amount > 0
                ? PaymentStatus::Clear
                : PaymentStatus::Skip;

            // Skip tidak memiliki metode pembayaran.
            if ($payment->amount <= 0) {
                $payment->method = null;
            }
        });

        // Setelah Payment dibuat.
        static::created(function (Payment $payment): void {
            $payment->loan?->recalculate();
            $payment->loan?->createOverdueLoanIfNeeded();
        });

        // Setelah Payment diubah.
        static::updated(function (Payment $payment): void {
            $payment->loan?->recalculate();
            $payment->loan?->createOverdueLoanIfNeeded();
        });

        // Setelah Payment dihapus.
        static::deleted(function (Payment $payment): void {
            $payment->loan?->recalculate();
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */

    /** @return Attribute<float, never> */
    protected function remainingAfterPayment(): Attribute
    {
        return Attribute::get(function (): float {
            $loan = $this->loan;

            if ($loan === null) {
                return 0.0;
            }

            $totalPaid = $loan->payments()
                ->where(function (Builder $query): void {
                    $query
                        ->where('payment_date', '<', $this->payment_date)
                        ->orWhere(function (Builder $query): void {
                            $query
                                ->whereDate('payment_date', $this->payment_date)
                                ->where('id', '<=', $this->id);
                        });
                })
                ->sum('amount');

            return max(
                0.0,
                (float) $loan->amount - (float) $totalPaid
            );
        });
    }

    /** @return Attribute<float, never> */
    protected function remainingLoanHistory(): Attribute
    {
        return Attribute::get(function (): float {
            $loan = $this->loan;

            if ($loan === null) {
                return 0.0;
            }

            $totalPaid = $loan->payments()
                ->where(function (Builder $query): void {
                    $query
                        ->whereDate('payment_date', '<', $this->payment_date)
                        ->orWhere(function (Builder $query): void {
                            $query
                                ->whereDate('payment_date', $this->payment_date)
                                ->where('id', '<', $this->id);
                        });
                })
                ->sum('amount');

            return max(
                0.0,
                (float) $loan->amount - (float) $totalPaid
            );
        });
    }
}
