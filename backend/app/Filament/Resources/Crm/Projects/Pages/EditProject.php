<?php

namespace App\Filament\Resources\Crm\Projects\Pages;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Filament\Resources\Crm\Projects\ProjectResource;
use App\Filament\Support\CrmWorkUi;
use App\Models\Crm\Project;
use App\Services\Crm\Crm;
use App\Services\Crm\ProjectService;
use App\Services\Crm\TimeService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class EditProject extends EditRecord
{
    protected static string $resource = ProjectResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->name;
    }

    public function getSubheading(): ?string
    {
        /** @var Project $p */
        $p = $this->getRecord();

        return $p->number.' · '.($p->customer?->name ?? '').' · '.(Project::STATUSES[$p->status] ?? $p->status);
    }

    public function form(Schema $schema): Schema
    {
        return parent::form($schema)->disabled(fn () => ! Crm::can('manage'));
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['members'] = $this->getRecord()->members()->pluck('users.id')->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return Acc::orHalt(fn () => app(ProjectService::class)->save($record, $data, Auth::user()));
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->visible(fn () => Crm::can('manage'));
    }

    protected function getHeaderActions(): array
    {
        $svc = fn () => app(ProjectService::class);
        $p = fn (): Project => $this->getRecord()->refresh();
        $manage = fn () => Crm::can('manage');
        $status = function (string $to, string $label, string $icon, string $color, array $from) use ($svc, $p, $manage) {
            return Action::make('to_'.$to)->label($label)->icon($icon)->color($color)
                ->visible(fn () => $manage() && in_array($this->getRecord()->status, $from, true))
                ->requiresConfirmation(in_array($to, ['completed', 'cancelled'], true))
                ->action(fn () => Acc::orHalt(fn () => $svc()->setStatus($p(), $to, Auth::user()), 'Project '.mb_strtolower(Project::STATUSES[$to])));
        };

        return [
            CrmWorkUi::runningTimerAction(),
            Action::make('logTime')->label('Log time')->icon('heroicon-o-clock')->color('gray')->modalWidth('xl')
                ->visible(fn () => $this->getRecord()->isOpen() && TimeService::canLog($this->getRecord(), null, Auth::user()))
                ->schema(CrmWorkUi::timeSchema([$this->getRecord()->id, 0]))
                ->action(fn (array $data) => Acc::orHalt(fn () => app(TimeService::class)->log($data + ['project_id' => $this->getRecord()->id], Auth::user()), 'Time logged')),
            Action::make('invoiceTime')->label('Invoice time')->icon('heroicon-o-banknotes')
                ->visible(fn () => $manage() && Acc::can('post') && $this->getRecord()->billing_type === 'hourly')
                ->modalDescription('Creates a DRAFT invoice in Accounting for all unbilled billable time up to the date, one line per task. Approve it in Accounting.')
                ->schema([DatePicker::make('up_to')->label('Time up to and including')->native(false)->default(now()->toDateString())->required()])
                ->action(function (array $data) use ($svc, $p) {
                    if ($inv = Acc::orHalt(fn () => $svc()->invoiceTime($p(), $data['up_to'], Auth::user()))) {
                        Notification::make()->success()->title('Draft invoice created: '.Crm::money($inv->total))->body('Approve it in Accounting → Invoices.')->send();
                    }
                }),
            ActionGroup::make([
                $status('in_progress', 'Start work', 'heroicon-o-play', 'info', ['not_started', 'on_hold']),
                $status('on_hold', 'Put on hold', 'heroicon-o-pause', 'warning', ['not_started', 'in_progress']),
                $status('completed', 'Complete', 'heroicon-o-check-badge', 'success', ['not_started', 'in_progress', 'on_hold']),
                $status('cancelled', 'Cancel project', 'heroicon-o-x-circle', 'danger', ['not_started', 'in_progress', 'on_hold']),
                $status('in_progress', 'Reopen', 'heroicon-o-arrow-uturn-left', 'gray', ['completed', 'cancelled'])->name('reopen'),
                Action::make('customer')->label('Open customer')->icon('heroicon-o-building-office-2')
                    ->url(fn () => CustomerResource::getUrl('edit', ['record' => $this->getRecord()->contact_id])),
                Action::make('tasks')->label('Task board')->icon('heroicon-o-squares-2x2')
                    ->url(fn () => \App\Filament\Pages\Crm\TaskBoardPage::getUrl(['project' => $this->getRecord()->id, 'assignee' => ''])),
                DeleteAction::make()->modalDescription('Only projects without tasks or time can be deleted. Cancel it instead.'),
            ])->label('More')->button()->color('gray'),
        ];
    }
}
