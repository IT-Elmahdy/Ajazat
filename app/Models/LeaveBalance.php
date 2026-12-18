<?php

namespace App\Models;

use App\Actions\EnsureLeaveBalances;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeaveBalance extends Model
{
    use HasFactory;

    /**
     * Relations needed to compute the accrued balance.
     *
     * @var list<string>
     */
    protected $with = ['user', 'leaveType'];

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'opening_balance_days' => 0,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'leave_type_id',
        'year',
        'opening_balance_days',
        'entitled_days',
        'used_days',
        'adjustment_days',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'user_id' => 'integer',
            'leave_type_id' => 'integer',
            'year' => 'integer',
            'opening_balance_days' => 'decimal:2',
            'entitled_days' => 'decimal:2',
            'used_days' => 'decimal:2',
            'adjustment_days' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function leaveType(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class)->withTrashed();
    }

    /**
     * Days accrued as of today.
     */
    public function getAccruedDaysAttribute(): float
    {
        return $this->accruedDaysAsOf(now());
    }

    /**
     * Days accrued as of a given date.
     *
     * Leave types that do not accrue daily grant the full annual
     * entitlement immediately. Accruing types (e.g. annual leave) earn
     * the entitlement pro-rata over the employee's service year: this
     * balance's `year` is the calendar year the service period starts
     * in, and the period runs from the hire-date anniversary in that
     * year (the hire date itself for the first service year) through
     * the day before the next anniversary. Each eligible day adds
     * entitled_days / days_in_service_period, counting both the first
     * and last day, so the period start itself already accrues and
     * the full entitlement is reached exactly on the period's last
     * day. Employees without a hire date fall back to the calendar
     * year. The result is rounded to two decimals, is 0 before the
     * period starts, and never exceeds the annual entitlement.
     */
    public function accruedDaysAsOf(CarbonInterface $date): float
    {
        $entitledDays = (float) $this->entitled_days;

        if (! $this->leaveType?->accrues_daily || $this->user === null) {
            return $entitledDays;
        }

        $period = EnsureLeaveBalances::servicePeriodFor($this->user, $this->year);
        $eligibleUntil = $date->copy()->startOfDay()->min($period['end']);

        if ($eligibleUntil->lessThan($period['start'])) {
            return 0.0;
        }

        $eligibleDays = (int) $period['start']->diffInDays($eligibleUntil) + 1;
        $daysInPeriod = (int) $period['start']->diffInDays($period['end']) + 1;

        return min($entitledDays, round($entitledDays * $eligibleDays / $daysInPeriod, 2));
    }

    /**
     * Calculated remaining leave days, based on the balance accrued
     * as of today rather than the full annual entitlement.
     */
    public function getRemainingDaysAttribute(): float
    {
        return (float) $this->opening_balance_days + $this->accrued_days - (float) $this->used_days + (float) $this->adjustment_days;
    }
}
