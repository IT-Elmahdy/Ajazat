<?php

namespace App\Filament\Resources\Users\Tables;

use App\Actions\ApplyOpeningBalances;
use App\Models\LeaveType;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('البريد الإلكتروني')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('department.name')
                    ->label('القسم')
                    ->searchable()
                    ->badge()
                    ->sortable(),
                TextColumn::make('manager.name')
                    ->label('المدير المباشر')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('hire_date')
                    ->label('تاريخ التعيين')
                    ->date()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('leave_balances_count')
                    ->counts('leaveBalances')
                    ->label('أرصدة الإجازات')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('تاريخ الإنشاء')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('department_id')
                    ->relationship('department', 'name')
                    ->label('تصفية حسب القسم')
                    ->preload(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('applyOpeningBalance')
                        ->label('إضافة رصيد افتتاحي')
                        ->icon('heroicon-o-plus-circle')
                        ->modalHeading('إضافة رصيد افتتاحي للموظفين المحددين')
                        ->modalDescription('يُطبق على رصيد سنة الخدمة الحالية لكل موظف، ويُنشأ الرصيد تلقائياً إذا لم يكن موجوداً.')
                        ->form([
                            Select::make('leave_type_id')
                                ->label('نوع الإجازة')
                                ->options(fn () => LeaveType::query()->where('is_active', true)->pluck('name', 'id'))
                                ->searchable()
                                ->preload()
                                ->required(),
                            TextInput::make('opening_balance_days')
                                ->label('الرصيد الافتتاحي (أيام)')
                                ->required()
                                ->numeric()
                                ->minValue(0)
                                ->default(0),
                            Radio::make('mode')
                                ->label('طريقة التطبيق')
                                ->options([
                                    ApplyOpeningBalances::MODE_ADD => 'إضافة على الحالي',
                                    ApplyOpeningBalances::MODE_SET => 'تعيين (استبدال الحالي)',
                                ])
                                ->default(ApplyOpeningBalances::MODE_ADD)
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data) {
                            $count = app(ApplyOpeningBalances::class)->applyToUsers(
                                $records,
                                LeaveType::findOrFail($data['leave_type_id']),
                                (float) $data['opening_balance_days'],
                                $data['mode'],
                            );

                            Notification::make()
                                ->title("تم تطبيق الرصيد الافتتاحي على {$count} موظف")
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
