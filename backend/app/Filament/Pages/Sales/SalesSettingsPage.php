<?php

namespace App\Filament\Pages\Sales;

use App\Models\Accounting\AccountingSetting;
use App\Services\Sales\Sales;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use UnitEnum;

/** Staff → Sales setup → Settings: numbering, discount limits, and closing deals from accepted proposals. */
class SalesSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|UnitEnum|null $navigationGroup = Sales::SETUP_GROUP;

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'Sales settings';

    protected static ?string $slug = 'sales/settings';

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.pages.payment-settings';

    public ?array $data = [];

    private const FIELDS = ['opportunity_prefix', 'sales_rep_max_discount', 'sales_manager_max_discount', 'sales_win_on_accept', 'sales_visit_radius'];

    public static function canAccess(): bool
    {
        return Sales::can('setup');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill(AccountingSetting::current()->only(self::FIELDS));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Numbering')->schema([
                TextInput::make('opportunity_prefix')->label('Opportunity number prefix')->required()->maxLength(10)->regex('/^[A-Za-z0-9\-\/]+$/')->helperText('e.g. OPP- gives OPP-00012'),
            ]),
            Section::make('Discount limits')->description('Limits apply to each product line. A price book can set its own rep limit per product.')->schema([Grid::make(2)->schema([
                TextInput::make('sales_rep_max_discount')->label('A rep may give up to')->numeric()->suffix('%')->minValue(0)->maxValue(100)->required()
                    ->helperText('More than this needs a sales manager\'s approval.'),
                TextInput::make('sales_manager_max_discount')->label('A manager may approve up to')->numeric()->suffix('%')->minValue(0)->maxValue(100)->required()
                    ->rule(fn (Get $get) => fn ($attr, $value, $fail) => (float) $value < (float) $get('sales_rep_max_discount') ? $fail('Must be at least the rep limit.') : null)
                    ->helperText('More than this needs a sales admin.'),
            ])]),
            Section::make('Field visits')->schema([
                TextInput::make('sales_visit_radius')->label('On-site radius')->numeric()->integer()->suffix('m')->minValue(50)->maxValue(5000)->required()
                    ->helperText('A check-in further than this from the customer\'s saved location is marked "off site". The phone\'s own accuracy is allowed for on top.'),
            ]),
            Section::make('Proposals')->schema([
                Toggle::make('sales_win_on_accept')->label('Close the deal as won when the customer accepts its proposal')
                    ->helperText('Only if any discount above the limit was approved. The deal amount becomes the accepted proposal\'s total (excl. VAT).'),
            ]),
        ])->statePath('data');
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $d = $this->form->getState();
        $rep = round(min(max((float) $d['sales_rep_max_discount'], 0), 100), 2);
        AccountingSetting::current()->update([
            'opportunity_prefix' => strtoupper(trim((string) $d['opportunity_prefix'])),
            'sales_rep_max_discount' => $rep,
            'sales_manager_max_discount' => max($rep, round(min(max((float) $d['sales_manager_max_discount'], 0), 100), 2)),
            'sales_win_on_accept' => (bool) ($d['sales_win_on_accept'] ?? false),
            'sales_visit_radius' => (int) min(max((int) ($d['sales_visit_radius'] ?? 300), 50), 5000),
        ]);
        Notification::make()->title('Sales settings saved')->success()->send();
    }
}
