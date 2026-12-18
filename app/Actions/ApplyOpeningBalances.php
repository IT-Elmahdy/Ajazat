<?php

namespace App\Actions;

use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ApplyOpeningBalances
{
    public const MODE_SET = 'set';

    public const MODE_ADD = 'add';

    public function __construct(private EnsureLeaveBalances $ensureLeaveBalances) {}

    /**
     * Apply an opening balance to each employee's current service-year
     * balance for a leave type, creating the balance first if missing
     * (entitled from the leave type's annual maximum). Returns how
     * many employees were updated.
     *
     * @param  iterable<User>  $users
     */
    public function applyToUsers(iterable $users, LeaveType $leaveType, float $days, string $mode, ?CarbonInterface $asOf = null): int
    {
        $this->validate($days, $mode);
        $asOf ??= now();
        $count = 0;

        DB::transaction(function () use ($users, $leaveType, $days, $mode, $asOf, &$count) {
            foreach ($users as $user) {
                $balance = $this->ensureLeaveBalances->ensureForDate($user, $leaveType, $asOf);
                $this->applyToBalance($balance, $days, $mode);
                $count++;
            }
        });

        return $count;
    }

    /**
     * Apply an opening balance to existing balance records.
     * Returns how many records were updated.
     *
     * @param  iterable<LeaveBalance>  $balances
     */
    public function applyToBalances(iterable $balances, float $days, string $mode): int
    {
        $this->validate($days, $mode);
        $count = 0;

        DB::transaction(function () use ($balances, $days, $mode, &$count) {
            foreach ($balances as $balance) {
                $this->applyToBalance($balance, $days, $mode);
                $count++;
            }
        });

        return $count;
    }

    /**
     * Set or add to a balance's opening days, leaving entitled, used
     * and adjustment days untouched.
     */
    private function applyToBalance(LeaveBalance $balance, float $days, string $mode): void
    {
        $openingDays = $mode === self::MODE_ADD
            ? (float) $balance->opening_balance_days + $days
            : $days;

        $balance->update(['opening_balance_days' => round($openingDays, 2)]);
    }

    private function validate(float $days, string $mode): void
    {
        if ($days < 0) {
            throw new InvalidArgumentException('Opening balance days cannot be negative.');
        }

        if (! in_array($mode, [self::MODE_SET, self::MODE_ADD], true)) {
            throw new InvalidArgumentException("Unknown opening balance mode [{$mode}].");
        }
    }
}
