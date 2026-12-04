<?php

namespace App\Filament\Resources\Payroll\Employees\RelationManagers;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Payroll\Loans\LoanResource;
use App\Models\Hr\Loan;
use App\Services\Payroll\LoanService;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class LoansRelationManager extends RelationManager
{
    protected static string $relationship = 'loans';

    protected static ?string $title = 'Loans & advances';

    public function table(Table $table): Table
    {
        return $table->defaultSort('issued_on', 'desc')
            ->columns([
                TextColumn::make('kind')->formatStateUsing(fn ($state) => Loan::KINDS[$state] ?? $state)->weight('bold')->description(fn (Loan $r) => $r->description),
                TextColumn::make('issued_on')->date('d M Y'),
                TextColumn::make('principal')->label('Amount')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('instalment')->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd(),
                TextColumn::make('balance')->state(fn (Loan $r) => $r->balance())->formatStateUsing(fn ($state) => Acc::money($state))->alignEnd()->weight('bold'),
                TextColumn::make('status')->formatStateUsing(fn ($state) => Loan::STATUSES[$state] ?? $state)->badge()
                    ->color(fn ($state) => match ($state) { 'active' => 'warning', 'settled' => 'success', default => 'gray' }),
            ])
            ->headerActions([
                Action::make('issue')->label('New loan / advance')->icon('heroicon-o-plus')->modalWidth('3xl')
                    ->schema(fn () => LoanResource::issueForm($this->getOwnerRecord()->id))
                    ->action(fn (array $data) => Acc::orHalt(fn () => app(LoanService::class)->issue($this->getOwnerRecord(), $data, Auth::user()), 'Loan recorded')),
            ])
            ->recordActions([
                Action::make('statement')->label('Statement')->icon('heroicon-o-document-text')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (Loan $record) => LoanResource::statementHtml($record)),
            ]);
    }
}
