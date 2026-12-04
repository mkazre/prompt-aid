<?php

namespace App\Filament\Resources\Payroll\PublicHolidays\Pages;

use App\Filament\Resources\Payroll\PublicHolidays\PublicHolidayResource;
use App\Services\Hr\PublicHolidays;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

class ManagePublicHolidays extends ManageRecords
{
    protected static string $resource = PublicHolidayResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        $y = now()->year;
        $list = collect(PublicHolidays::forYear($y))->map(fn ($name, $date) => '<span style="display:inline-block;margin:0 12px 4px 0"><b>'.Carbon::parse($date)->format('D j M').'</b> '.e($name).'</span>')->implode('');

        return new HtmlString('<div style="font-size:13px;line-height:1.6"><div style="margin-bottom:4px">Public holidays '.$y.' (used for leave days and timesheets). Add only extra days declared by the President:</div>'.$list.'</div>');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Add a declared holiday')->after(fn () => PublicHolidays::flush())];
    }
}
