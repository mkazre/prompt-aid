<?php

namespace App\Filament\Resources\Payroll\Employees\RelationManagers;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\EmployeePayItem;
use App\Models\Accounting\PayItem;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Recurring pay items: paid or deducted every pay period between the start and end dates. */
class PayItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'payItems';

    protected static ?string $title = 'Pay items';

    private static function calc(Get $get): ?string
    {
        return $get('pay_item_id') ? PayItem::query()->whereKey($get('pay_item_id'))->value('calc_type') : null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(2)->schema([
            Select::make('pay_item_id')->label('Pay item')->options(fn () => PayItem::options())->searchable()->required()->live()->columnSpanFull(),
            TextInput::make('amount')->label('Amount per pay period')->numeric()->prefix('R')
                ->visible(fn (Get $get) => in_array(self::calc($get), ['fixed', null], true))->required(fn (Get $get) => self::calc($get) === 'fixed'),
            TextInput::make('quantity')->label(fn (Get $get) => self::calc($get) === 'days_x_rate' ? 'Days per period' : 'Hours per period')->numeric()
                ->visible(fn (Get $get) => in_array(self::calc($get), ['hours_x_rate', 'days_x_rate'], true))->required(fn (Get $get) => in_array(self::calc($get), ['hours_x_rate', 'days_x_rate'], true)),
            TextInput::make('percent')->label('Percentage (blank = item default)')->numeric()->suffix('%')
                ->visible(fn (Get $get) => in_array(self::calc($get), ['percent_of_basic', 'percent_of_value'], true)),
            TextInput::make('basis_value')->label('Value (e.g. car determined value excl. VAT)')->numeric()->prefix('R')
                ->visible(fn (Get $get) => self::calc($get) === 'percent_of_value')->required(fn (Get $get) => self::calc($get) === 'percent_of_value'),
            DatePicker::make('starts_on')->label('From')->native(false),
            DatePicker::make('ends_on')->label('Until (blank = ongoing)')->native(false),
            TextInput::make('reference')->label('Reference (policy / membership / case no.)')->maxLength(255),
            TextInput::make('notes')->maxLength(255),
        ])]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('payItem.name')->label('Item')->weight('bold')->description(fn (EmployeePayItem $r) => $r->reference),
                TextColumn::make('payItem.category')->label('Type')->formatStateUsing(fn ($state) => PayItem::CATEGORIES[$state] ?? $state)->badge()
                    ->color(fn ($state) => match ($state) { 'deduction' => 'danger', 'company_contribution' => 'info', 'fringe_benefit' => 'warning', default => 'success' }),
                TextColumn::make('value')->label('Amount')->state(fn (EmployeePayItem $r) => match ($r->payItem?->calc_type) {
                    'hours_x_rate' => $r->quantity.' h × rate × '.$r->payItem->multiplier,
                    'days_x_rate' => $r->quantity.' days × rate × '.$r->payItem->multiplier,
                    'percent_of_basic' => ($r->percent ?? $r->payItem->default_percent).'% of basic',
                    'percent_of_value' => ($r->percent ?? $r->payItem->default_percent).'% of '.Acc::money($r->basis_value).' a month',
                    default => Acc::money($r->amount),
                })->alignEnd(),
                TextColumn::make('starts_on')->label('From')->date('d M Y')->placeholder('—'),
                TextColumn::make('ends_on')->label('Until')->date('d M Y')->placeholder('ongoing'),
            ])
            ->headerActions([CreateAction::make()->label('Add pay item')->modalWidth('3xl')])
            ->recordActions([EditAction::make()->modalWidth('3xl'), DeleteAction::make()->label('Remove')]);
    }
}
