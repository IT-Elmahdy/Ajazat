<?php

namespace App\Actions;

use App\Enums\ApprovalAction;
use App\Enums\LeaveRequestStatus;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ProcessLeaveDecision
{
    public function __construct(private EnsureLeaveBalances $ensureLeaveBalances) {}

    /**
     * Approve a leave request and deduct from the employee's balance.
     */
    public function approve(LeaveRequest $leaveRequest, User $decidedBy, ?string $comment = null): void
    {
        DB::transaction(function () use ($leaveRequest, $decidedBy, $comment) {
            $leaveRequest->update([
                'status' => LeaveRequestStatus::Approved,
                'decided_by' => $decidedBy->id,
                'decided_at' => now(),
            ]);

            $leaveRequest->approvalLogs()->create([
                'user_id' => $decidedBy->id,
                'action' => ApprovalAction::Approved,
                'comment' => $comment,
            ]);

            $this->deductBalance($leaveRequest);
        });
    }

    /**
     * Reject a leave request.
     */
    public function reject(LeaveRequest $leaveRequest, User $decidedBy, ?string $reason = null, ?string $comment = null): void
    {
        DB::transaction(function () use ($leaveRequest, $decidedBy, $reason, $comment) {
            $leaveRequest->update([
                'status' => LeaveRequestStatus::Rejected,
                'decided_by' => $decidedBy->id,
                'decided_at' => now(),
                'rejection_reason' => $reason,
            ]);

            $leaveRequest->approvalLogs()->create([
                'user_id' => $decidedBy->id,
                'action' => ApprovalAction::Rejected,
                'comment' => $comment ?? $reason,
            ]);
        });
    }

    /**
     * Cancel an approved leave request and reverse the balance deduction.
     */
    public function cancel(LeaveRequest $leaveRequest, User $cancelledBy, ?string $comment = null): void
    {
        $wasApproved = $leaveRequest->status === LeaveRequestStatus::Approved;

        DB::transaction(function () use ($leaveRequest, $cancelledBy, $comment, $wasApproved) {
            $leaveRequest->update([
                'status' => LeaveRequestStatus::Cancelled,
            ]);

            $leaveRequest->approvalLogs()->create([
                'user_id' => $cancelledBy->id,
                'action' => ApprovalAction::Cancelled,
                'comment' => $comment,
            ]);

            if ($wasApproved) {
                $this->reverseBalance($leaveRequest);
            }
        });
    }

    /**
     * Deduct days from the balance whose service period (anchored to
     * the employee's hire-date anniversary) contains the request's
     * start date, creating it first if needed.
     */
    private function deductBalance(LeaveRequest $leaveRequest): void
    {
        $leaveType = LeaveType::withTrashed()->findOrFail($leaveRequest->leave_type_id);

        $balance = $this->ensureLeaveBalances->ensureForDate(
            User::findOrFail($leaveRequest->user_id),
            $leaveType,
            $leaveRequest->start_date,
        );

        $balance->increment('used_days', (float) $leaveRequest->days_count);
    }

    /**
     * Reverse a balance deduction when a leave is cancelled, on the
     * same service-year balance the deduction targeted.
     */
    private function reverseBalance(LeaveRequest $leaveRequest): void
    {
        $employee = User::find($leaveRequest->user_id);
        $serviceYear = $employee !== null
            ? EnsureLeaveBalances::serviceYearFor($employee, $leaveRequest->start_date)
            : $leaveRequest->start_date->year;

        $balance = LeaveBalance::where([
            'user_id' => $leaveRequest->user_id,
            'leave_type_id' => $leaveRequest->leave_type_id,
            'year' => $serviceYear,
        ])->first();

        if ($balance) {
            $balance->decrement('used_days', (float) $leaveRequest->days_count);
        }
    }
}
