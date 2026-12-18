<?php

use App\Actions\EnsureLeaveBalances;
use App\Actions\ProcessLeaveDecision;
use App\Enums\LeaveRequestStatus;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Create an employee with a balance of 21 entitled days for the given
 * service year (the calendar year the service period starts in).
 * Day counting is inclusive: the period start itself already accrues,
 * so one eligible day in a 365-day period earns round(21 / 365, 2)
 * = 0.06 days.
 */
function accrualBalance(?string $hireDate, int $serviceYear, bool $accruesDaily = true, array $balanceAttributes = []): LeaveBalance
{
    $leaveType = LeaveType::factory()
        ->when($accruesDaily, fn ($factory) => $factory->accruesDaily())
        ->create(['max_days_per_year' => 21]);

    $user = User::factory()->create(['hire_date' => $hireDate]);

    $balance = app(EnsureLeaveBalances::class)->ensure($user, $leaveType, $serviceYear);

    if ($balanceAttributes !== []) {
        $balance->update($balanceAttributes);
    }

    return $balance->refresh();
}

test('accrual runs over the service year from the hire anniversary, not the calendar year', function () {
    // Hired 1 Jul 2024: service year 2024 runs 1 Jul 2024 - 30 Jun 2025.
    $balance = accrualBalance('2024-07-01', 2024);

    expect($balance->accruedDaysAsOf(Carbon::parse('2024-07-01')))->toBe(0.06)
        // 92 eligible days (1 Jul - 30 Sep): 21 * 92 / 365 = 5.29
        ->and($balance->accruedDaysAsOf(Carbon::parse('2024-09-30')))->toBe(5.29)
        // No reset on 1 January: 185 eligible days, about half the year.
        ->and($balance->accruedDaysAsOf(Carbon::parse('2025-01-01')))->toBe(10.64)
        // Exactly the full entitlement on the period's last day.
        ->and($balance->accruedDaysAsOf(Carbon::parse('2025-06-30')))->toBe(21.0)
        // Never exceeds the cap, even when asked about a later date.
        ->and($balance->accruedDaysAsOf(Carbon::parse('2025-12-31')))->toBe(21.0);
});

test('a new service year starts accruing again on the hire anniversary', function () {
    $balance = accrualBalance('2024-07-01', 2025);

    expect($balance->accruedDaysAsOf(Carbon::parse('2025-06-30')))->toBe(0.0)
        ->and($balance->accruedDaysAsOf(Carbon::parse('2025-07-01')))->toBe(0.06)
        ->and($balance->accruedDaysAsOf(Carbon::parse('2026-06-30')))->toBe(21.0);
});

test('accrual is zero before the hire date and in a future service year', function () {
    $balance = accrualBalance('2024-07-01', 2024);

    expect($balance->accruedDaysAsOf(Carbon::parse('2024-06-30')))->toBe(0.0)
        ->and($balance->accruedDaysAsOf(Carbon::parse('2023-12-31')))->toBe(0.0);
});

test('an established employee accrues over their anniversary-to-anniversary period', function () {
    // Hired 15 Mar 2022: service year 2025 runs 15 Mar 2025 - 14 Mar 2026.
    $balance = accrualBalance('2022-03-15', 2025);

    expect($balance->accruedDaysAsOf(Carbon::parse('2025-03-14')))->toBe(0.0)
        ->and($balance->accruedDaysAsOf(Carbon::parse('2025-03-15')))->toBe(0.06)
        // 184 eligible days (15 Mar - 14 Sep): 21 * 184 / 365 = 10.59
        ->and($balance->accruedDaysAsOf(Carbon::parse('2025-09-14')))->toBe(10.59)
        ->and($balance->accruedDaysAsOf(Carbon::parse('2026-03-14')))->toBe(21.0);
});

test('service year lookup follows the hire anniversary', function () {
    $user = User::factory()->create(['hire_date' => '2024-07-01']);

    expect(EnsureLeaveBalances::serviceYearFor($user, Carbon::parse('2024-06-30')))->toBe(2024)
        ->and(EnsureLeaveBalances::serviceYearFor($user, Carbon::parse('2024-07-01')))->toBe(2024)
        ->and(EnsureLeaveBalances::serviceYearFor($user, Carbon::parse('2025-01-15')))->toBe(2024)
        ->and(EnsureLeaveBalances::serviceYearFor($user, Carbon::parse('2025-06-30')))->toBe(2024)
        ->and(EnsureLeaveBalances::serviceYearFor($user, Carbon::parse('2025-07-01')))->toBe(2025);
});

test('a 29 February hire date has its anniversary on 28 February in non-leap years', function () {
    $user = User::factory()->create(['hire_date' => '2024-02-29']);

    // Service year 2024: 29 Feb 2024 - 27 Feb 2025 (365 days).
    // Service year 2025: 28 Feb 2025 - 27 Feb 2026 (365 days).
    expect(EnsureLeaveBalances::serviceYearFor($user, Carbon::parse('2025-02-27')))->toBe(2024)
        ->and(EnsureLeaveBalances::serviceYearFor($user, Carbon::parse('2025-02-28')))->toBe(2025)
        ->and(EnsureLeaveBalances::serviceYearFor($user, Carbon::parse('2028-02-28')))->toBe(2027)
        ->and(EnsureLeaveBalances::serviceYearFor($user, Carbon::parse('2028-02-29')))->toBe(2028);

    $firstYear = accrualBalance('2024-02-29', 2024);
    $secondYear = LeaveBalance::factory()->create([
        'user_id' => $firstYear->user_id,
        'leave_type_id' => $firstYear->leave_type_id,
        'year' => 2025,
        'entitled_days' => 21,
        'used_days' => 0,
    ]);

    expect($firstYear->accruedDaysAsOf(Carbon::parse('2025-02-27')))->toBe(21.0)
        ->and($secondYear->accruedDaysAsOf(Carbon::parse('2025-02-27')))->toBe(0.0)
        ->and($secondYear->accruedDaysAsOf(Carbon::parse('2025-02-28')))->toBe(0.06)
        ->and($secondYear->accruedDaysAsOf(Carbon::parse('2026-02-27')))->toBe(21.0);
});

test('a missing hire date falls back to the calendar year', function () {
    $balance = accrualBalance(null, 2026);
    $user = $balance->user;

    expect(EnsureLeaveBalances::serviceYearFor($user, Carbon::parse('2026-06-15')))->toBe(2026)
        // 31 eligible days in January: 21 * 31 / 365 = 1.78
        ->and($balance->accruedDaysAsOf(Carbon::parse('2026-01-31')))->toBe(1.78)
        ->and($balance->accruedDaysAsOf(Carbon::parse('2026-12-31')))->toBe(21.0);
});

test('a non-accruing leave type grants the full entitlement immediately', function () {
    $balance = accrualBalance('2024-07-01', 2024, accruesDaily: false);

    expect($balance->accruedDaysAsOf(Carbon::parse('2024-07-01')))->toBe(21.0)
        ->and($balance->accrued_days)->toBe(21.0);
});

test('remaining days use the accrued balance plus the opening balance', function () {
    $this->travelTo(Carbon::parse('2025-01-01'));

    $balance = accrualBalance('2024-07-01', 2024, balanceAttributes: [
        'opening_balance_days' => 5,
        'used_days' => 1,
        'adjustment_days' => 0.5,
    ]);

    // Opening 5 + accrued 10.64 (half the service year) - used 1 + adjustment 0.5.
    expect($balance->accrued_days)->toBe(10.64)
        ->and($balance->remaining_days)->toBe(15.14);
});

test('approving a January request deducts from the service year that started the previous July', function () {
    $manager = User::factory()->create();
    $employee = User::factory()->create([
        'manager_id' => $manager->id,
        'hire_date' => '2024-07-01',
    ]);
    $leaveType = LeaveType::factory()->accruesDaily()->create(['max_days_per_year' => 21]);

    $leaveRequest = LeaveRequest::factory()->create([
        'user_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'start_date' => '2025-01-15',
        'end_date' => '2025-01-19',
        'days_count' => 5,
        'status' => LeaveRequestStatus::Pending,
    ]);

    app(ProcessLeaveDecision::class)->approve($leaveRequest, $manager);

    $balance = LeaveBalance::where('user_id', $employee->id)
        ->where('leave_type_id', $leaveType->id)
        ->where('year', 2024)
        ->firstOrFail();

    expect((float) $balance->used_days)->toBe(5.0)
        ->and(LeaveBalance::where('user_id', $employee->id)
            ->where('leave_type_id', $leaveType->id)
            ->where('year', 2025)
            ->exists())->toBeFalse();

    // Cancelling reverses the deduction on that same service-year balance.
    app(ProcessLeaveDecision::class)->cancel($leaveRequest->refresh(), $manager);

    expect((float) $balance->refresh()->used_days)->toBe(0.0);
});
