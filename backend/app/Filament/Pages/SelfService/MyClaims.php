<?php

namespace App\Filament\Pages\SelfService;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Support\HrActions;
use App\Models\Accounting\AccountingSetting;
use App\Models\Hr\ExpenseClaim;
use App\Services\Hr\ExpenseClaimService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

/** My workspace → Expense claims: business expenses paid out of pocket, claimed back with slips. */
class MyClaims extends SelfServicePage implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-refund';

    protected static ?string $navigationLabel = 'Expense claims';

    protected static ?string $title = 'My expense claims';

    protected static ?string $slug = 'me/claims';

    protected static ?int $navigationSort = -60;

    /** $visitsOf: whose field visits transport lines may be linked to (null = the signed-in person; false = no visit field). */
    public static function claimForm(\App\Models\User|false|null $visitsOf = null): array
    {
        $rate = (float) (AccountingSetting::current()->mileage_rate ?: 4.84);

        return [
            Grid::make(2)->schema([
                TextInput::make('title')->label('What is this claim for?')->placeholder('e.g. Client visits, November')->required()->maxLength(255),
                Select::make('payout')->label('Pay me')->options(ExpenseClaim::PAYOUTS)->default('payroll')->required(),
            ]),
            Repeater::make('lines')->label('Expenses')->addActionLabel('Add an expense')->minItems(1)->defaultItems(1)->schema([Grid::make(12)->schema([
                DatePicker::make('date')->required()->native(false)->default(now()->toDateString())->maxDate(now())->columnSpan(3),
                Select::make('category')->options(ExpenseClaim::categoryOptions())->required()->default('fuel')->live()->columnSpan(4),
                TextInput::make('description')->required()->maxLength(255)->placeholder('Where / what for')->columnSpan(5),
                TextInput::make('distance_km')->label('Business km')->numeric()->minValue(0.1)->columnSpan(3)
                    ->visible(fn (Get $get) => $get('category') === 'mileage')->required(fn (Get $get) => $get('category') === 'mileage')
                    ->helperText('R'.number_format($rate, 2).' per km (your logbook must show these trips)'),
                TextInput::make('amount')->label('Amount paid (incl. VAT)')->numeric()->minValue(0.01)->prefix('R')->columnSpan(3)
                    ->visible(fn (Get $get) => $get('category') !== 'mileage')->required(fn (Get $get) => $get('category') !== 'mileage'),
                TextInput::make('vat_amount')->label('VAT on the slip')->numeric()->minValue(0)->prefix('R')->default(0)->columnSpan(3)
                    ->visible(fn (Get $get) => $get('category') !== 'mileage')->helperText('Only if the slip shows VAT and our VAT number'),
                Select::make('visit_id')->label('For the visit')->placeholder('Not for a field visit')->searchable()->columnSpan(6)
                    ->options(fn () => \App\Services\Field\TransportService::visitOptions($visitsOf ?: Auth::user()))
                    ->visible(fn (Get $get) => $visitsOf !== false && \App\Services\Field\TransportService::ready() && in_array($get('category'), \App\Services\Field\Field::TRANSPORT, true)
                        && \App\Services\Field\Field::can($visitsOf ?: Auth::user()))
                    ->helperText('Field transport is checked against your GPS-verified visits.'),
                FileUpload::make('receipt_path')->label('Slip / invoice')->disk('local')->directory('hr-receipts')->visibility('private')
                    ->storeFileNamesIn('receipt_name')->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/heic'])->maxSize(8192)
                    ->visible(fn (Get $get) => $get('category') !== 'mileage')->columnSpan(6),
            ])])->columnSpanFull(),
        ];
    }

    public static function fillFrom(ExpenseClaim $c): array
    {
        return ['title' => $c->title, 'payout' => $c->payout, 'lines' => $c->lines->map(fn ($l) => ['date' => $l->date->toDateString(), 'category' => $l->category,
            'description' => $l->description, 'amount' => $l->amount, 'vat_amount' => $l->vat_amount, 'distance_km' => $l->distance_km,
            'receipt_path' => $l->receipt_path, 'receipt_name' => $l->receipt_name, 'visit_id' => $l->visit_id ?? null])->values()->all()];
    }

    private function store(array $data, ?ExpenseClaim $claim, bool $submit): void
    {
        Acc::orHalt(function () use ($data, $claim, $submit) {
            $svc = app(ExpenseClaimService::class);
            $c = $svc->save($this->me(), $data, $claim);
            if ($submit) {
                $svc->submit($c);
            }
        }, $submit ? 'Claim submitted for approval' : 'Claim saved as a draft');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('new')->label('New claim')->icon('heroicon-o-plus')->modalWidth('5xl')
                ->schema(fn () => self::claimForm())
                ->modalSubmitActionLabel('Save draft')
                ->extraModalFooterActions(fn (Action $action) => [$action->makeModalSubmitAction('saveSubmit', arguments: ['submit' => true])->label('Save & submit')->color('success')])
                ->action(fn (array $data, array $arguments) => $this->store($data, null, (bool) ($arguments['submit'] ?? false))),
        ];
    }

    public function table(Table $table): Table
    {
        return $table->query(fn () => ExpenseClaim::query()->where('employee_id', $this->me()->id)->with('payrollInput.run'))
            ->defaultSort('id', 'desc')
            ->columns(HrActions::claimColumns(false))
            ->recordActions([
                Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')->modalWidth('5xl')
                    ->visible(fn (ExpenseClaim $record) => in_array($record->status, ['draft', 'declined'], true))
                    ->modalHeading(fn (ExpenseClaim $record) => $record->reference)
                    ->modalDescription(fn (ExpenseClaim $record) => $record->status === 'declined' && $record->decision_note ? 'Declined: '.$record->decision_note : null)
                    ->fillForm(fn (ExpenseClaim $record) => self::fillFrom($record->load('lines')))
                    ->schema(fn () => self::claimForm())
                    ->modalSubmitActionLabel('Save draft')
                    ->extraModalFooterActions(fn (Action $action) => [$action->makeModalSubmitAction('saveSubmit', arguments: ['submit' => true])->label('Save & submit')->color('success')])
                    ->action(fn (ExpenseClaim $record, array $data, array $arguments) => $this->store($data, $record, (bool) ($arguments['submit'] ?? false))),
                Action::make('submit')->label('Submit')->icon('heroicon-o-paper-airplane')->color('success')->requiresConfirmation()
                    ->visible(fn (ExpenseClaim $record) => in_array($record->status, ['draft', 'declined'], true))
                    ->modalDescription(fn (ExpenseClaim $record) => 'Send '.$record->reference.' ('.Acc::money($record->total).') for approval?')
                    ->action(fn (ExpenseClaim $record) => Acc::orHalt(fn () => app(ExpenseClaimService::class)->submit($record), 'Claim submitted')),
                HrActions::claimActions()[0],
                Action::make('delete')->label('Delete')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->visible(fn (ExpenseClaim $record) => in_array($record->status, ['draft', 'declined'], true))
                    ->action(fn (ExpenseClaim $record) => Acc::orHalt(fn () => app(ExpenseClaimService::class)->delete($record), 'Claim deleted')),
            ])
            ->emptyStateHeading('No claims yet')->emptyStateDescription('Paid for something for work? Use "New claim" and attach the slip.');
    }
}
