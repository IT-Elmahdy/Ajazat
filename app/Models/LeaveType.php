<?php

namespace App\Models;

use App\Actions\EnsureLeaveBalances;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class LeaveType extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'accrues_daily' => false,
    ];

    protected $fillable = [
        'name',
        'color',
        'max_days_per_year',
        'accrues_daily',
        'requires_attachment',
        'is_active',
    ];

    protected static function booted(): void
    {
        static::created(function (LeaveType $leaveType) {
            app(EnsureLeaveBalances::class)->forLeaveType($leaveType);
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'max_days_per_year' => 'integer',
            'accrues_daily' => 'boolean',
            'requires_attachment' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }
}
