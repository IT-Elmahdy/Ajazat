<?php

namespace App\Actions;

use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class EnsureLeaveBalances
{
    /**
     * The service year a date belongs to for an employee.
     *
     * A balance's `year` is the calendar year in which the employee's
     * service year starts, anchored to the hire-date anniversary: an
     * employee hired on 1 July 2024 is in service year 2024 from
     * 1 July 2024 through 30 June 2025, and service year 2025 starts
     * on 1 July 2025. Dates before the hire date map to the first
     * service year (the hire year). Employees without a hire date fall
     * back to plain calendar years.
     */
    public static function serviceYearFor(User $user, CarbonInterface $date): int
    {
        $hireDate = $user->hire_date !== null ? Carbon::parse($user->hire_date)->startOfDay() : null;

        if ($hireDate === null) {
            return $date->year;
        }

        $date = $date->copy()->startOfDay();

        if ($date->lessThan($hireDate)) {
            return $hireDate->year;
        }

        $anniversaryThisYear = self::hireAnniversary($hireDate, $date->year);

        return $date->lessThan($anniversaryThisYear) ? $date->year - 1 : $date->year;
    }

    /**
     * The service period covered by a balance year for an employee.
     *
     * The period runs from the hire anniversary in the given year
     * (or the hire date itself for the first service year) through
     * the day before the next anniversary. A 29 February hire date
     * has its anniversary on 28 February in non-leap years, so the
     * periods stay contiguous with no gaps or overlaps. Employees
     * without a hire date fall back to the calendar year.
     *
     * @return array{start: Carbon, end: Carbon}
     */
    public static function servicePeriodFor(User $user, int $year): array
    {
        $hireDate = $user->hire_date !== null ? Carbon::parse($user->hire_date)->startOfDay() : null;

        if ($hireDate === null) {
            return [
                'start' => Carbon::create($year, 1, 1)->startOfDay(),
                'end' => Carbon::create($year, 12, 31)->startOfDay(),
            ];
        }

        $anniversary = self::hireAnniversary($hireDate, $year);

        return [
            'start' => $anniversary->greaterThan($hireDate) ? $anniversary : $hireDate,
            'end' => self::hireAnniversary($hireDate, $year + 1)->subDay(),
        ];
    }

    /**
     * The hire-date anniversary in a given calendar year.
     *
     * 29 February hires celebrate on 28 February in non-leap years
     * (Carbon's addYears would overflow to 1 March, which would
     * leave a one-day gap between consecutive service periods).
     */
    private static function hireAnniversary(Carbon $hireDate, int $year): Carbon
    {
        $day = min($hireDate->day, Carbon::create($year, $hireDate->month, 1)->daysInMonth);

        return Carbon::create($year, $hireDate->month, $day)->startOfDay();
    }

    /**
     * Ensure a balance exists for one employee, leave type and
     * service year (the calendar year the service period starts in).
     *
     * Existing records are returned untouched, so opening, entitled, used
     * and adjustment days are never overwritten.
     */
    public function ensure(User $user, LeaveType $leaveType, int $year): LeaveBalance
    {
        return LeaveBalance::firstOrCreate(
            [
                'user_id' => $user->id,
                'leave_type_id' => $leaveType->id,
                'year' => $year,
            ],
            [
                'opening_balance_days' => 0,
                'entitled_days' => $leaveType->max_days_per_year,
                'used_days' => 0,
                'adjustment_days' => 0,
            ]
        );
    }

    /**
     * Ensure the balance whose service period contains a given date.
     */
    public function ensureForDate(User $user, LeaveType $leaveType, CarbonInterface $date): LeaveBalance
    {
        return $this->ensure($user, $leaveType, self::serviceYearFor($user, $date));
    }

    /**
     * Create current service-year balances for a newly created
     * employee, one per active leave type.
     */
    public function forUser(User $user, ?CarbonInterface $asOf = null): void
    {
        $year = self::serviceYearFor($user, $asOf ?? now());

        LeaveType::query()
            ->where('is_active', true)
            ->chunkById(100, function ($leaveTypes) use ($user, $year) {
                foreach ($leaveTypes as $leaveType) {
                    $this->ensure($user, $leaveType, $year);
                }
            });
    }

    /**
     * Create current service-year balances for every existing
     * employee when a new active leave type is created. Each
     * employee's service year depends on their own hire date.
     */
    public function forLeaveType(LeaveType $leaveType, ?CarbonInterface $asOf = null): void
    {
        if (! $leaveType->is_active) {
            return;
        }

        $asOf ??= now();

        User::query()->chunkById(100, function ($users) use ($leaveType, $asOf) {
            foreach ($users as $user) {
                $this->ensure($user, $leaveType, self::serviceYearFor($user, $asOf));
            }
        });
    }
}
