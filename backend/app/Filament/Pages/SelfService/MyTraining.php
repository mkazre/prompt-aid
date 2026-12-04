<?php

namespace App\Filament\Pages\SelfService;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Support\TalentActions;
use App\Models\Hr\Course;
use App\Models\Hr\TrainingRecord;
use App\Services\Hr\TrainingService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;

/** My workspace → Training: my courses and certificates, what is mandatory for me, and adding an outside certificate. */
class MyTraining extends SelfServicePage implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-academic-cap';

    protected static ?string $navigationLabel = 'Training';

    protected static ?string $title = 'My training';

    protected static ?string $slug = 'me/training';

    protected static ?int $navigationSort = -55;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('add')->label('Add a certificate')->icon('heroicon-o-plus')->modalWidth('2xl')
                ->modalDescription('For a course you did elsewhere (e.g. a CPD course or first aid). HR checks it before it counts.')
                ->schema([Grid::make(2)->schema([
                    Select::make('course_id')->label('Course')->options(fn () => Course::options())->required()->searchable()->columnSpanFull()
                        ->helperText('Not in the list? Ask HR to add the course.'),
                    DatePicker::make('completed_on')->label('Date on the certificate')->required()->native(false)->maxDate(now()),
                    DatePicker::make('expires_on')->label('Expires (if shown)')->native(false),
                    TalentActions::certificateUpload(true)->columnSpanFull(),
                    TextInput::make('notes')->maxLength(500)->columnSpanFull(),
                ])])
                ->action(fn (array $data) => Acc::orHalt(fn () => app(TrainingService::class)->selfReport($this->me(), $data, $data['certificate_path'], $data['certificate_name'] ?? null, Auth::user()),
                    'Sent to HR to verify')),
        ];
    }

    public function intro(): ?Htmlable
    {
        $svc = app(TrainingService::class);
        $e = $this->me();
        $label = ['ok' => ['✓ Done', '#1F7A4C'], 'expiring' => ['! Expiring soon', '#8a5a00'], 'expired' => ['✕ Expired', '#C8102E'], 'missing' => ['✕ Not done', '#C8102E'], 'booked' => ['◷ Booked', '#1F4E7A']];
        $cards = $svc->mandatoryFor($e)->map(function ($c) use ($svc, $e, $label) {
            $s = $svc->statusFor($e, $c);
            [$text, $color] = $label[$s['status']];
            $sub = $s['record']?->expires_on ? 'Valid until '.$s['record']->expires_on->format('j M Y') : ($s['record']?->start_date ? 'On '.$s['record']->start_date->format('j M Y') : 'Required');

            return '<div style="border:1px solid rgba(127,127,127,.18);border-left:4px solid '.$color.';border-radius:14px;padding:10px 14px">'
                .'<div style="font-weight:700">'.e($c->name).'</div><div style="font-size:13px;font-weight:700;color:'.$color.'">'.$text.'</div>'
                .'<div style="font-size:12px;color:#6b7280">'.e($sub).'</div></div>';
        })->implode('');

        return $cards ? new HtmlString('<div style="font-size:12px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#6b7280;margin-bottom:6px">Mandatory for you</div>'
            .'<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px">'.$cards.'</div>') : null;
    }

    public function table(Table $table): Table
    {
        return $table->query(fn () => TrainingRecord::query()->where('employee_id', $this->me()->id)->with('course'))
            ->defaultSort('updated_at', 'desc')
            ->columns(TalentActions::trainingColumns(false))
            ->recordActions([TalentActions::certificateAction()])
            ->emptyStateHeading('No training recorded yet');
    }
}
