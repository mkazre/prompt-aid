<?php

namespace App\Filament\Resources\Payroll\Employees\RelationManagers;

use App\Models\Hr\EmployeeDocument;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

/** The employee's HR file. Stored privately; opened through an access-checked download link. */
class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Documents';

    public function form(Schema $schema): Schema
    {
        return $schema->components([Grid::make(2)->schema([
            Select::make('category')->options(EmployeeDocument::CATEGORIES)->required()->default('contract'),
            TextInput::make('title')->required()->maxLength(255),
            FileUpload::make('path')->label('File')->disk('local')->visibility('private')
                ->directory(fn () => 'hr-documents/'.$this->getOwnerRecord()->id)->storeFileNamesIn('original_name')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/msword',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])
                ->maxSize(10240)->required()->columnSpanFull(),
            DatePicker::make('expires_on')->label('Expires (reminder)')->native(false),
            TextInput::make('notes')->maxLength(500),
            Hidden::make('uploaded_by')->default(fn () => Auth::id()),
        ])]);
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')->weight('bold')->description(fn (EmployeeDocument $r) => $r->original_name),
                TextColumn::make('category')->formatStateUsing(fn ($state) => EmployeeDocument::CATEGORIES[$state] ?? $state)->badge()->color('gray'),
                TextColumn::make('expires_on')->label('Expires')->date('d M Y')->placeholder('—')
                    ->color(fn (EmployeeDocument $r) => $r->expires_on && $r->expires_on->lt(now()->addDays(30)) ? 'danger' : null),
                TextColumn::make('uploader.name')->label('Added by')->placeholder('—')->toggleable(),
                TextColumn::make('created_at')->label('Added')->date('d M Y'),
            ])
            ->filters([SelectFilter::make('category')->options(EmployeeDocument::CATEGORIES)])
            ->headerActions([CreateAction::make()->label('Upload document')])
            ->recordActions([
                Action::make('open')->icon('heroicon-o-arrow-down-tray')->url(fn (EmployeeDocument $r) => route('payroll.print.document', ['document' => $r->id]), shouldOpenInNewTab: true),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
