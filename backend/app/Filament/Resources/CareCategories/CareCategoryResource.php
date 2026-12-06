<?php

namespace App\Filament\Resources\CareCategories;

use App\Filament\Forms\IconPicker;
use App\Filament\Resources\CareCategories\Pages\CreateCareCategory;
use App\Filament\Resources\CareCategories\Pages\EditCareCategory;
use App\Filament\Resources\CareCategories\Pages\ListCareCategories;
use App\Models\CareCategory;
use App\Support\Icons\IconLibrary;
use App\Support\SiteNav;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * The round care icons on the website (Find care menu, home page, listing pages):
 * GPs, dentists, labs, pharmacies... Staff choose the icon and colour, the order and
 * visibility, and can add their own categories that link to any page.
 */
class CareCategoryResource extends Resource
{
    use \App\Filament\Concerns\ChecksPermissions;

    protected static function permissionKey(): string
    {
        return 'care-categories';
    }

    protected static ?string $model = CareCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Site';

    protected static ?string $navigationLabel = 'Care categories';

    protected static ?string $modelLabel = 'care category';

    protected static ?int $navigationSort = 3;

    public static function canDelete($record): bool
    {
        // Built-in categories can be hidden but not deleted.
        return ! $record->isBuiltIn() && parent::canDelete($record);
    }

    public static function builtInLabel(?CareCategory $record): ?string
    {
        return $record?->key ? (SiteNav::builtInLabels()[$record->key] ?? $record->key) : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Category')
                ->description(fn (?CareCategory $record) => $record?->isBuiltIn()
                    ? 'A built-in category. It links to its own page; leave the name blank to use the wording from Site content.'
                    : 'Shown with the other care icons on the website. Link it to any page, for example a filtered doctor list.')
                ->columns(2)
                ->schema([
                    TextInput::make('label')->label('Name')->maxLength(60)
                        ->required(fn (?CareCategory $record) => ! $record?->isBuiltIn())
                        ->placeholder(fn (?CareCategory $record) => self::builtInLabel($record) ?? 'e.g. Physiotherapists'),
                    TextInput::make('description')->label('Short description')->maxLength(120)
                        ->placeholder(fn (?CareCategory $record) => $record?->isBuiltIn() ? 'Leave blank to use Site content' : 'Shown in the Find care menu'),
                    TextInput::make('url')->label('Link')->maxLength(500)->columnSpanFull()
                        ->visible(fn (?CareCategory $record) => ! $record?->isBuiltIn())
                        ->required(fn (?CareCategory $record) => ! $record?->isBuiltIn())
                        ->placeholder('/doctors?speciality=Physiotherapist  or  https://…')
                        ->helperText('A page on this site (starting with /) or a full web address.')
                        ->rule('regex:/^(\/[^\s]*|https?:\/\/[^\s]+)$/'),
                    Toggle::make('is_visible')->label('Show on the website')->default(true),
                    Toggle::make('in_menu')->label('Show in the Find care menu')->default(true),
                ]),
            Section::make('Icon and colour')
                ->description('The same round icon style as the website. Pick a preset colour or your own.')
                ->schema([
                    IconPicker::make('icon')->hiddenLabel()->required()
                        ->toneField('tone')->colorField('color')
                        ->previewLabelField('label', fn (?CareCategory $record) => self::builtInLabel($record) ?? 'New category'),
                    Hidden::make('tone')->default('blue'),
                    Hidden::make('color'),
                    FileUpload::make('image')->label('Or use a picture instead (optional)')->image()->disk('public')->directory('care-categories')
                        ->imageEditor()->maxSize(2048)
                        ->helperText('A square picture with a plain or transparent background, at least 300 × 300 px. It replaces the icon in the circle.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->paginated(false)
            ->columns([
                TextColumn::make('icon')->label('')->width('56px')
                    ->formatStateUsing(fn (CareCategory $record) => new HtmlString('<span class="pa-disc-cell" style="background:'.e($record->gradient()).'">'.IconLibrary::svg($record->icon).'</span>')),
                TextColumn::make('label')->label('Name')->weight('bold')
                    ->getStateUsing(fn (CareCategory $record) => $record->label ?: self::builtInLabel($record))
                    ->description(fn (CareCategory $record) => $record->isBuiltIn() ? 'Built-in' : $record->url),
                ToggleColumn::make('is_visible')->label('On website'),
                ToggleColumn::make('in_menu')->label('In menu'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (CareCategory $record) => ! $record->isBuiltIn()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCareCategories::route('/'),
            'create' => CreateCareCategory::route('/create'),
            'edit' => EditCareCategory::route('/{record}/edit'),
        ];
    }
}
