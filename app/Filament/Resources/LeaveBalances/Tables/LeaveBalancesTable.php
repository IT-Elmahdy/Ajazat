<?php

namespace App\Filament\Resources\LeaveBalances\Tables;

use App\Actions\ApplyOpeningBalances;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class LeaveBalancesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')
                    ->label('الموظف')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('leaveType.name')
                    ->label('نوع الإجازة')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('year')
                    ->label('سنة الخدمة (تبدأ)')
                    ->sortable(),
                TextColumn::make('opening_balance_days')
                    ->label('الافتتاحي')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('entitled_days')
                    ->label('المستحق سنوياً')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('accrued_days')
                    ->label('المستحق حتى اليوم')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('used_days')
                    ->label('المستهلك')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('adjustment_days')
                    ->label('التعديل')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('remaining_days')
                    ->label('المتبقي')
                    ->numeric()
                    ->sortable()
                    ->badge()
                    ->color(fn ($state): string => match (true) {
                        $state <= 0 => 'danger',
                        $state <= 3 => 'warning',
                        default => 'success',
                    }),
            ])
            ->defaultSort('year', 'desc')
            ->filters([
                SelectFilter::make('year')
                    ->label('سنة الخدمة (تبدأ)')
                    ->options(fn () => collect(range(now()->year, now()->year - 2))
                        ->mapWithKeys(fn ($year) => [$year => $year])
                        ->toArray()),
                SelectFilter::make('leave_type_id')
                    ->relationship('leaveType', 'name')
                    ->label('نوع الإجازة')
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
                        ->modalHeading('إضافة رصيد افتتاحي للأرصدة المحددة')
                        ->form([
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
                            $count = app(ApplyOpeningBalances::class)->applyToBalances(
                                $records,
                                (float) $data['opening_balance_days'],
                                $data['mode'],
                            );

                            Notification::make()
                                ->title("تم تطبيق الرصيد الافتتاحي على {$count} رصيد")
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
