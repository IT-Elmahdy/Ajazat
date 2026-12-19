<?php

use App\Filament\Resources\LeaveRequests\Pages\CreateLeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('days count is the inclusive calendar days between start and end dates', function () {
    Livewire::test(CreateLeaveRequest::class)
        ->set('data.start_date', '2027-01-04')
        ->set('data.end_date', '2027-01-08')
        ->assertSet('data.days_count', 5);
});

test('days count is left unchanged when the end date is before the start date', function () {
    Livewire::test(CreateLeaveRequest::class)
        ->set('data.start_date', '2027-01-10')
        ->set('data.end_date', '2027-01-08')
        ->assertSet('data.days_count', null);
});

test('the balance summary appears once employee, leave type and start date are chosen', function () {
    $employee = User::factory()->create(['hire_date' => '2020-01-01']);
    $leaveType = LeaveType::factory()->accruesDaily()->create(['max_days_per_year' => 21]);

    Livewire::test(CreateLeaveRequest::class)
        ->set('data.user_id', $employee->id)
        ->set('data.leave_type_id', $leaveType->id)
        ->set('data.start_date', now()->toDateString())
        ->set('data.end_date', now()->addDay()->toDateString())
        ->assertSee('الرصيد المتاح حاليًا');
});
