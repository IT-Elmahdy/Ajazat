<?php

use App\Actions\EnsureLeaveBalances;
use App\Actions\ProcessLeaveDecision;
use App\Enums\LeaveRequestStatus;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Support\Carbon;

test('remaining days include the opening balance', function () {
    $balance = LeaveBalance::factory()->create([
        'opening_balance_days' => 7.5,
        'entitled_days' => 21,
        'used_days' => 5,
        'adjustment_days' => -1,
    ]);

    expect($balance->remaining_days)->toBe(22.5);
});

test('creating a user creates balances for active leave types only', function () {
    $this->travelTo(Carbon::parse('2025-01-15'));

    $annual = LeaveType::factory()->create(['name' => 'Annual Leave', 'max_days_per_year' => 21]);
    $inactive = LeaveType::factory()->inactive()->create(['name' => 'Old Leave', 'max_days_per_year' => 10]);

    $user = User::factory()->create(['hire_date' => '2024-07-01']);

    $balances = $user->leaveBalances()->get();

    expect($balances)->toHaveCount(1)
        ->and($balances->first()->leave_type_id)->toBe($annual->id)
        // January 2025 is still service year 2024 for a July hire.
        ->and($balances->first()->year)->toBe(2024)
        ->and((float) $balances->first()->entitled_days)->toBe(21.0)
        ->and((float) $balances->first()->opening_balance_days)->toBe(0.0)
        ->and($balances->first()->remaining_days)->toBe(21.0)
        ->and(LeaveBalance::where('leave_type_id', $inactive->id)->count())->toBe(0);
});

test('creating an active leave type creates balances for existing users', function () {
    $this->travelTo(Carbon::parse('2025-01-15'));

    $employee = User::factory()->create(['hire_date' => '2024-07-01']);
    $manager = User::factory()->create(['hire_date' => null]);

    $leaveType = LeaveType::factory()->create(['max_days_per_year' => 14]);

    // Each employee's balance lands in their own current service year.
    foreach ([[$employee, 2024], [$manager, 2025]] as [$user, $serviceYear]) {
        $balance = LeaveBalance::where('user_id', $user->id)
            ->where('leave_type_id', $leaveType->id)
            ->where('year', $serviceYear)
            ->first();

        expect($balance)->not->toBeNull()
            ->and((float) $balance->entitled_days)->toBe(14.0);
    }

    expect(LeaveBalance::where('leave_type_id', $leaveType->id)->count())->toBe(2);
});

test('creating an inactive leave type does not create balances', function () {
    User::factory()->create();

    $leaveType = LeaveType::factory()->inactive()->create();

    expect(LeaveBalance::where('leave_type_id', $leaveType->id)->count())->toBe(0);
});

test('ensuring balances again neither duplicates nor overwrites existing values', function () {
    $leaveType = LeaveType::factory()->create(['max_days_per_year' => 21]);
    $user = User::factory()->create();

    $balance = LeaveBalance::where('user_id', $user->id)
        ->where('leave_type_id', $leaveType->id)
        ->firstOrFail();
    $balance->update([
        'opening_balance_days' => 6,
        'entitled_days' => 30,
        'used_days' => 4,
        'adjustment_days' => 1,
    ]);

    $ensure = app(EnsureLeaveBalances::class);
    $ensure->forUser($user);
    $ensure->forLeaveType($leaveType);
    $ensure->ensure($user, $leaveType, EnsureLeaveBalances::serviceYearFor($user, now()));

    $balance->refresh();

    expect(LeaveBalance::where('user_id', $user->id)->where('leave_type_id', $leaveType->id)->count())->toBe(1)
        ->and((float) $balance->opening_balance_days)->toBe(6.0)
        ->and((float) $balance->entitled_days)->toBe(30.0)
        ->and((float) $balance->used_days)->toBe(4.0)
        ->and($balance->remaining_days)->toBe(33.0);
});

test('approving a request without a balance auto-creates it entitled from the leave type', function () {
    $manager = User::factory()->create();
    $employee = User::factory()->create(['manager_id' => $manager->id]);
    // Inactive types get no auto-created balance, so approval must create it.
    $leaveType = LeaveType::factory()->inactive()->create(['max_days_per_year' => 21]);

    expect(LeaveBalance::count())->toBe(0);

    $leaveRequest = LeaveRequest::factory()->create([
        'user_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'start_date' => now()->addDays(5),
        'end_date' => now()->addDays(9),
        'days_count' => 5,
        'status' => LeaveRequestStatus::Pending,
    ]);

    app(ProcessLeaveDecision::class)->approve($leaveRequest, $manager);

    $balance = LeaveBalance::where('user_id', $employee->id)
        ->where('leave_type_id', $leaveType->id)
        ->where('year', $leaveRequest->start_date->year)
        ->firstOrFail();

    expect((float) $balance->entitled_days)->toBe(21.0)
        ->and((float) $balance->used_days)->toBe(5.0)
        ->and($balance->remaining_days)->toBe(16.0);
});

test('approving a request deducts from a balance that has an opening balance', function () {
    $manager = User::factory()->create();
    $employee = User::factory()->create(['manager_id' => $manager->id]);
    $leaveType = LeaveType::factory()->create(['max_days_per_year' => 21]);

    LeaveBalance::where('user_id', $employee->id)
        ->where('leave_type_id', $leaveType->id)
        ->update(['opening_balance_days' => 10]);

    $leaveRequest = LeaveRequest::factory()->create([
        'user_id' => $employee->id,
        'leave_type_id' => $leaveType->id,
        'start_date' => now()->addDays(5),
        'end_date' => now()->addDays(9),
        'days_count' => 5,
        'status' => LeaveRequestStatus::Pending,
    ]);

    app(ProcessLeaveDecision::class)->approve($leaveRequest, $manager);

    $balance = LeaveBalance::where('user_id', $employee->id)
        ->where('leave_type_id', $leaveType->id)
        ->firstOrFail();

    expect($balance->remaining_days)->toBe(26.0);
});
