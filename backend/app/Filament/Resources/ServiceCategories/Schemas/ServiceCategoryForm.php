<?php

namespace App\Filament\Resources\ServiceCategories\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class ServiceCategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, $set) => $set('slug', Str::slug($state))),
                TextInput::make('slug')->required()->unique(ignoreRecord: true),
                TextInput::make('sort')->numeric()->default(0),
                \Filament\Schemas\Components\Section::make('Icon and colour')
                    ->description('Shown on the shop category buttons, in the same style as the rest of the website.')
                    ->columnSpanFull()
                    ->schema([
                        \App\Filament\Forms\IconPicker::make('glyph')->hiddenLabel()
                            ->toneField('tone')->colorField('color')->previewLabelField('name', 'Category'),
                        \Filament\Forms\Components\Hidden::make('tone')->default('blue'),
                        \Filament\Forms\Components\Hidden::make('color'),
                    ]),
            ]);
    }
}
