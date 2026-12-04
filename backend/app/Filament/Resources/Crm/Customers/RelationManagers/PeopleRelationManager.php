<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Models\Crm\Person;
use App\Services\Crm\Crm;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** The people at the customer we deal with. */
class PeopleRelationManager extends RelationManager
{
    protected static string $relationship = 'people';

    protected static ?string $title = 'People';

    public function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(2)->schema([
            TextInput::make('first_name')->required()->maxLength(80),
            TextInput::make('last_name')->maxLength(80),
            TextInput::make('job_title')->label('Role')->maxLength(80)->placeholder('Owner, practice manager, finance…'),
            TextInput::make('email')->email()->maxLength(255),
            TextInput::make('phone')->tel()->maxLength(40),
            Grid::make(3)->schema([
                Toggle::make('is_primary')->label('Main contact'),
                Toggle::make('gets_invoices')->label('Gets invoices'),
                Toggle::make('gets_contracts')->label('Signs contracts'),
            ])->columnSpanFull(),
            Textarea::make('notes')->rows(2)->maxLength(2000)->columnSpanFull(),
            Toggle::make('is_active')->label('Still there')->default(true),
        ])]);
    }

    public function table(Table $table): Table
    {
        $manage = Crm::can('manage');
        $onePrimary = function (Model $record) {
            if ($record->is_primary) {
                Person::query()->where('contact_id', $record->contact_id)->whereKeyNot($record->id)->update(['is_primary' => false]);
            }
        };

        return $table->recordTitleAttribute('first_name')
            ->columns([
                TextColumn::make('first_name')->label('Name')->weight('bold')->formatStateUsing(fn ($state, Person $r) => $r->name)
                    ->description(fn (Person $r) => $r->job_title)->searchable(['first_name', 'last_name']),
                TextColumn::make('email')->url(fn (Person $r) => $r->email ? 'mailto:'.$r->email : null)->placeholder('—'),
                TextColumn::make('phone')->url(fn (Person $r) => $r->phone ? 'tel:'.preg_replace('/[^\d+]/', '', $r->phone) : null)->placeholder('—'),
                IconColumn::make('is_primary')->label('Main')->boolean(),
                IconColumn::make('gets_invoices')->label('Invoices')->boolean()->toggleable(),
                IconColumn::make('gets_contracts')->label('Contracts')->boolean()->toggleable(),
                IconColumn::make('is_active')->label('Active')->boolean()->toggleable(),
            ])
            ->headerActions([CreateAction::make()->label('Add person')->visible($manage)->after($onePrimary)])
            ->recordActions([EditAction::make()->visible($manage)->after($onePrimary), DeleteAction::make()->visible($manage)]);
    }
}
