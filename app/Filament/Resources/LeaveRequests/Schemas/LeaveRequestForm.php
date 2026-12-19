<?php

namespace App\Filament\Resources\LeaveRequests\Schemas;

use App\Actions\EnsureLeaveBalances;
use App\Enums\LeaveRequestStatus;
use App\Models\LeaveBalance;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class LeaveRequestForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('رصيد الإجازة')
                    ->schema([
                        Placeholder::make('leave_balance_summary')
                            ->hiddenLabel()
                            ->content(fn (Get $get) => view(
                                'filament.leave-balance-summary',
                                self::balanceSummary($get),
                            )),
                    ])
                    ->columnSpanFull(),
                Section::make('تفاصيل الطلب')
                    ->schema([
                        Select::make('user_id')
                            ->label('الموظف')
                            ->relationship('user', 'name')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->required(),
                        Select::make('leave_type_id')
                            ->label('نوع الإجازة')
                            ->relationship('leaveType', 'name')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->required(),
                        DatePicker::make('start_date')
                            ->label('تاريخ البداية')
                            ->required()
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::syncDaysCount($get, $set)),
                        DatePicker::make('end_date')
                            ->label('تاريخ النهاية')
                            ->required()
                            ->native(false)
                            ->afterOrEqual('start_date')
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::syncDaysCount($get, $set)),
                        TextInput::make('days_count')
                            ->label('عدد الأيام')
                            ->required()
                            ->numeric()
                            ->minValue(0.5)
                            ->step(0.5)
                            ->live(onBlur: true),
                    ])->columns(2),
                Section::make('التفاصيل والمرفقات')
                    ->schema([
                        Textarea::make('reason')
                            ->label('سبب الإجازة')
                            ->rows(3)
                            ->columnSpanFull(),
                        FileUpload::make('attachment_path')
                            ->label('المرفق')
                            ->directory('leave-attachments')
                            ->acceptedFileTypes(['application/pdf', 'image/*'])
                            ->maxSize(5120)
                            ->columnSpanFull(),
                    ]),
                Section::make('القرار والإجراءات')
                    ->schema([
                        Select::make('status')
                            ->label('الحالة')
                            ->options(LeaveRequestStatus::class)
                            ->default(LeaveRequestStatus::Pending)
                            ->required(),
                        Select::make('decided_by')
                            ->label('صاحب القرار')
                            ->relationship('decidedBy', 'name')
                            ->searchable()
                            ->preload(),
                        Textarea::make('rejection_reason')
                            ->label('سبب الرفض')
                            ->rows(2)
                            ->columnSpanFull()
                            ->visible(fn ($get) => $get('status') === LeaveRequestStatus::Rejected->value),
                    ])->columns(2)
                    ->collapsible(),
            ]);
    }

    /**
     * Fill the day count with the inclusive calendar days between the
     * start and end dates. The value stays editable for half days.
     */
    private static function syncDaysCount(Get $get, Set $set): void
    {
        if (blank($get('start_date')) || blank($get('end_date'))) {
            return;
        }

        $startDate = Carbon::parse($get('start_date'))->startOfDay();
        $endDate = Carbon::parse($get('end_date'))->startOfDay();

        if ($endDate->lessThan($startDate)) {
            return;
        }

        $set('days_count', (int) $startDate->diffInDays($endDate) + 1);
    }

    /**
     * Balance context for the employee, leave type and start date shown
     * above the form. Read-only: it never creates a balance.
     *
     * @return array{state: string, balance?: LeaveBalance, requestedDays?: float}
     */
    private static function balanceSummary(Get $get): array
    {
        $user = filled($get('user_id')) ? User::find($get('user_id')) : null;
        $leaveType = filled($get('leave_type_id')) ? LeaveType::find($get('leave_type_id')) : null;

        if ($user === null || $leaveType === null || blank($get('start_date'))) {
            return ['state' => 'incomplete'];
        }

        $balance = LeaveBalance::where([
            'user_id' => $user->id,
            'leave_type_id' => $leaveType->id,
            'year' => EnsureLeaveBalances::serviceYearFor($user, Carbon::parse($get('start_date'))),
        ])->first();

        if ($balance === null) {
            return ['state' => 'missing'];
        }

        return [
            'state' => 'ready',
            'balance' => $balance,
            'requestedDays' => (float) ($get('days_count') ?: 0),
        ];
    }
}
