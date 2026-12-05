<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\MemberStatus;
use App\Traits\HasIndonesianDate;
use Carbon\Carbon;
use Database\Factories\MemberFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Member extends Model
{
    /** @use HasFactory<MemberFactory> */
    use HasFactory;

    use HasIndonesianDate;

    protected $fillable = [
        'npk',
        'name',
        'email',
        'phone',
        'gender',
        'date_birth',
        'date_join',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'date_birth' => 'date',
            'date_join' => 'date',
            'gender' => Gender::class,
            'status' => MemberStatus::class,
        ];
    }

    // Relationships

    /** @return HasMany<Loan, $this> */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<Notification, $this> */
    public function customerNotifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    protected function getDateColumn(): string
    {
        return 'date_join';
    }

    // Search Scopes

    /**
     * @param  Builder<Member>  $query
     * @return Builder<Member>
     */
    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        return $query->when($search, function (Builder $query) use ($search) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('npk', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        });
    }

    /** @param Builder<Member> $query
     * @return Builder<Member>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', MemberStatus::Active->value);
    }

    public static function generateNpk(): string
    {
        $lastMember = self::query()->orderByDesc('npk')->first();

        if (! $lastMember) {
            return 'S001';
        }

        $lastNumber = (int) substr($lastMember->npk, 1);

        return 'S'.str_pad(
            (string) ($lastNumber + 1),
            3,
            '0',
            STR_PAD_LEFT,
        );
    }

    // Accessors
    /** @return Attribute<string, never> */
    public function statusLabel(): Attribute
    {
        return Attribute::get(fn (): string => match ($this->status) {
            MemberStatus::Active->value => 'Aktif',
            MemberStatus::Inactive->value => 'Tidak Aktif',
        });
    }

    /** @return Attribute<string, never> */
    public function statusColor(): Attribute
    {
        return Attribute::get(fn (): string => match ($this->status) {
            MemberStatus::Active->value => 'green',
            MemberStatus::Inactive->value => 'slate',
        });
    }

    /** @return Attribute<int|null, never> */
    public function age(): Attribute
    {
        return Attribute::get(fn (): ?int => $this->date_birth
            ? Carbon::parse($this->date_birth)->age
            : null);
    }
}
