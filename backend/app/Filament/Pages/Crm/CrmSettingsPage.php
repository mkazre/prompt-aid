<?php

namespace App\Filament\Pages\Crm;

use App\Models\Accounting\AccountingSetting;
use App\Services\Crm\Crm;
use App\Services\Crm\CrmCatalogue;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use UnitEnum;

/** Staff → CRM setup → Settings: numbering, proposal defaults and the website enquiry form. */
class CrmSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|UnitEnum|null $navigationGroup = Crm::SETUP_GROUP;

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'CRM settings';

    protected static ?string $slug = 'crm/settings';

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.pages.payment-settings';

    public ?array $data = [];

    private const FIELDS = ['proposal_prefix', 'contract_prefix', 'project_prefix', 'proposal_valid_days', 'proposal_terms', 'business_form_enabled', 'default_hourly_rate'];

    public static function canAccess(): bool
    {
        return Crm::can('setup');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        CrmCatalogue::ensure();
        $this->form->fill(AccountingSetting::current()->only(self::FIELDS));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Numbering')->schema([Grid::make(3)->schema([
                TextInput::make('proposal_prefix')->label('Proposal number prefix')->required()->maxLength(10)->regex('/^[A-Za-z0-9\-\/]+$/')->helperText('e.g. PRO- gives PRO-00012'),
                TextInput::make('contract_prefix')->label('Contract number prefix')->required()->maxLength(10)->regex('/^[A-Za-z0-9\-\/]+$/'),
                TextInput::make('project_prefix')->label('Project number prefix')->required()->maxLength(10)->regex('/^[A-Za-z0-9\-\/]+$/'),
            ])]),
            Section::make('Projects')->schema([
                TextInput::make('default_hourly_rate')->label('Default hourly rate (excl. VAT)')->numeric()->prefix('R')->minValue(0)->required()
                    ->helperText('Used for hourly projects that don\'t set their own rate. Time keeps the rate it was logged at.'),
            ]),
            Section::make('Proposals')->schema([
                TextInput::make('proposal_valid_days')->label('Valid for (days)')->numeric()->minValue(1)->maxValue(365)->required()->default(30),
                Textarea::make('proposal_terms')->label('Standard terms')->rows(5)->maxLength(10000)->helperText('Added to every new proposal; you can change them per proposal.'),
            ]),
            Section::make('Website')->schema([
                Toggle::make('business_form_enabled')->label('Business enquiry form on the website (/business)')
                    ->helperText('Practices, pharmacies and companies ask about working with us. Each enquiry becomes a lead, and CRM staff get a notification.'),
            ]),
        ])->statePath('data');
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $d = $this->form->getState();
        $d['proposal_prefix'] = strtoupper(trim((string) $d['proposal_prefix']));
        $d['contract_prefix'] = strtoupper(trim((string) $d['contract_prefix']));
        $d['project_prefix'] = strtoupper(trim((string) $d['project_prefix']));
        $d['default_hourly_rate'] = round(max((float) ($d['default_hourly_rate'] ?? 0), 0), 2);
        $d['proposal_valid_days'] = max(1, min(365, (int) ($d['proposal_valid_days'] ?? 30) ?: 30));
        $d['proposal_terms'] = trim((string) ($d['proposal_terms'] ?? '')) ?: null;
        $d['business_form_enabled'] = (bool) ($d['business_form_enabled'] ?? false);
        AccountingSetting::current()->update(array_intersect_key($d, array_flip(self::FIELDS)));
        Notification::make()->title('CRM settings saved')->success()->send();
    }
}
