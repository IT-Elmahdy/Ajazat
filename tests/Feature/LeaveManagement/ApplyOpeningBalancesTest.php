<?php

use App\Actions\ApplyOpeningBalances;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Support\Carbon;

test('bulk apply creates missing balances in each employee current service year', function () {
    $this->travelTo(Carbon::parse('2025-01-15'));

    // Inactive at creation, so no balances exist yet for anyone.
    $leaveType = LeaveType::factory()->inactive()->create(['max_days_per_year' => 21]);
    $julyHire = User::factory()->create(['hire_date' => '2024-07-01']);
    $marchHire = User::factory()->create(['hire_date' => '2022-03-15']);
    $noHireDate = User::factory()->create(['hire_date' => null]);

    expect(LeaveBalance::count())->toBe(0);

    $count = app(ApplyOpeningBalances::class)->applyToUsers(
        [$julyHire, $marchHire, $noHireDate],
        $leaveType,
        5,
        ApplyOpeningBalances::MODE_ADD,
    );

    expect($count)->toBe(3);

    // On 15 Jan 2025 the July hire is in service year 2024, the March
    // hire in service year 2024 too (Mar 2024 - Mar 2025), and the
    // employee without a hire date falls back to calendar year 2025.
    $expectedYears = [
        $julyHire->id => 2024,
        $marchHire->id => 2024,
        $noHireDate->id => 2025,
    ];

    foreach ($expectedYears as $userId => $year) {
        $balance = LeaveBalance::where('user_id', $userId)
            ->where('leave_type_id', $leaveType->id)
            ->firstOrFail();

        expect($balance->year)->toBe($year)
            ->and((float) $balance->opening_balance_days)->toBe(5.0)
            ->and((float) $balance->entitled_days)->toBe(21.0)
            ->and((float) $balance->used_days)->toBe(0.0);
    }
});

test('add mode adds to the existing opening balance and leaves other days untouched', function () {
    $this->travelTo(Carbon::parse('2025-01-15'));

    $leaveType = LeaveType::factory()->create(['max_days_per_year' => 21]);
    $employee = User::factory()->create(['hire_date' => '2024-07-01']);

    $balance = LeaveBalance::where('user_id', $employee->id)
        ->where('leave_type_id', $leaveType->id)
        ->firstOrFail();
    $balance->update([
        'opening_balance_days' => 3,
        'used_days' => 4,
        'adjustment_days' => -1,
    ]);

    app(ApplyOpeningBalances::class)->applyToUsers(
        [$employee],
        $leaveType,
        2.5,
        ApplyOpeningBalances::MODE_ADD,
        Carbon::parse('2025-01-15'),
    );

    $balance->refresh();

    expect($balance->year)->toBe(2024)
        ->and((float) $balance->opening_balance_days)->toBe(5.5)
        ->and((float) $balance->entitled_days)->toBe(21.0)
        ->and((float) $balance->used_days)->toBe(4.0)
        ->and((float) $balance->adjustment_days)->toBe(-1.0)
        ->and(LeaveBalance::where('user_id', $employee->id)->count())->toBe(1);
});

test('set mode replaces the opening balance for multiple employees', function () {
    $this->travelTo(Carbon::parse('2025-01-15'));

    $leaveType = LeaveType::factory()->create(['max_days_per_year' => 21]);
    $employees = User::factory()->count(3)->create(['hire_date' => '2024-07-01']);

    LeaveBalance::whereIn('user_id', $employees->pluck('id'))
        ->update(['opening_balance_days' => 9, 'used_days' => 2]);

    $count = app(ApplyOpeningBalances::class)->applyToUsers(
        $employees,
        $leaveType,
        7,
        ApplyOpeningBalances::MODE_SET,
        Carbon::parse('2025-01-15'),
    );

    expect($count)->toBe(3)
        ->and(LeaveBalance::whereIn('user_id', $employees->pluck('id'))
            ->where('opening_balance_days', 7)
            ->where('used_days', 2)
            ->count())->toBe(3);
});

test('applying to selected balance records supports set and add modes', function () {
    $balances = LeaveBalance::factory()->count(2)->create([
        'opening_balance_days' => 4,
        'used_days' => 1,
        'adjustment_days' => 0.5,
    ]);

    $apply = app(ApplyOpeningBalances::class);

    expect($apply->applyToBalances($balances, 1.5, ApplyOpeningBalances::MODE_ADD))->toBe(2)
        ->and($balances->every(fn (LeaveBalance $balance) => (float) $balance->refresh()->opening_balance_days === 5.5))->toBeTrue()
        ->and($apply->applyToBalances($balances, 10, ApplyOpeningBalances::MODE_SET))->toBe(2)
        ->and($balances->every(fn (LeaveBalance $balance) => (float) $balance->refresh()->opening_balance_days === 10.0
            && (float) $balance->used_days === 1.0
            && (float) $balance->adjustment_days === 0.5))->toBeTrue();
});

test('negative days and unknown modes are rejected', function () {
    $leaveType = LeaveType::factory()->create();
    $employee = User::factory()->create();
    $apply = app(ApplyOpeningBalances::class);

    expect(fn () => $apply->applyToUsers([$employee], $leaveType, -1, ApplyOpeningBalances::MODE_ADD))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => $apply->applyToUsers([$employee], $leaveType, 1, 'overwrite'))
        ->toThrow(InvalidArgumentException::class);
});
