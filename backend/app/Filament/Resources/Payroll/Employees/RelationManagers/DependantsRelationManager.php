<?php

namespace App\Filament\Resources\Payroll\Employees\RelationManagers;

use App\Models\Hr\Dependant;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DependantsRelationManager extends RelationManager
{
    protected static string $relationship = 'dependants';

    protected static ?string $title = 'Dependants';

    public function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(2)->schema([
            TextInput::make('name')->required()->maxLength(255),
            Select::make('relationship')->options(Dependant::RELATIONSHIPS)->required(),
            DatePicker::make('date_of_birth')->native(false),
            TextInput::make('id_number')->label('ID number')->maxLength(20),
            Toggle::make('on_medical_aid')->label('On the employee\'s medical aid')->inline(false),
        ])]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->weight('bold'),
                TextColumn::make('relationship')->formatStateUsing(fn ($state) => Dependant::RELATIONSHIPS[$state] ?? $state),
                TextColumn::make('date_of_birth')->date('d M Y')->placeholder('—'),
                IconColumn::make('on_medical_aid')->label('Medical aid')->boolean(),
            ])
            ->headerActions([CreateAction::make()->label('Add dependant')])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
