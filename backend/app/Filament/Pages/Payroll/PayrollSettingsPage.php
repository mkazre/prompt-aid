<?php

namespace App\Filament\Pages\Payroll;

use App\Filament\Resources\Accounting\Support\Acc;
use App\Models\Accounting\AccountingSetting;
use App\Services\Accounting\ChartOfAccounts;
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

/** Staff → Payroll setup → Settings: SARS / UIF / COIDA references, ETI & SDL, payslip emails, careers and warning periods. */
class PayrollSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|UnitEnum|null $navigationGroup = Acc::HR_SETUP_GROUP;

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'Payroll settings';

    protected static ?string $slug = 'payroll/settings';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.payment-settings';

    public ?array $data = [];

    private const FIELDS = ['paye_reference', 'sdl_reference', 'uif_reference', 'uif_employer_number', 'coida_reference', 'sic_code', 'seta',
        'payroll_contact_name', 'payroll_contact_phone', 'payroll_contact_email', 'eti_enabled', 'sdl_registered', 'payslip_password', 'payslip_message', 'monthly_pay_day', 'mileage_rate', 'receipt_required_over',
        'careers_enabled', 'careers_intro', 'applicant_retention_months', 'warning_verbal_months', 'warning_written_months', 'warning_final_months'];

    public static function canAccess(): bool
    {
        return Acc::can('payroll');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        ChartOfAccounts::ensure();
        $this->form->fill(AccountingSetting::current()->only(self::FIELDS));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Registrations')->description('As they appear on your SARS, UIF and Compensation Fund letters.')->schema([Grid::make(3)->schema([
                TextInput::make('paye_reference')->label('PAYE reference number')->placeholder('7xxxxxxxxx')->maxLength(20)
                    ->rule(fn () => fn ($a, $v, $fail) => $v && ! preg_match('/^7\d{9}$/', preg_replace('/\D/', '', $v)) ? $fail('The PAYE reference is 10 digits starting with 7.') : null),
                TextInput::make('sdl_reference')->label('SDL reference number')->placeholder('Lxxxxxxxxx')->maxLength(20),
                TextInput::make('uif_reference')->label('UIF reference number (SARS)')->placeholder('Uxxxxxxxxx')->maxLength(20),
                TextInput::make('uif_employer_number')->label('UIF employer number (Labour)')->maxLength(20),
                TextInput::make('coida_reference')->label('COIDA registration number')->maxLength(30),
                TextInput::make('sic_code')->label('SIC code (trade classification)')->maxLength(10),
                TextInput::make('seta')->label('SETA')->placeholder('e.g. HWSETA')->maxLength(40),
            ])]),
            Section::make('Payroll contact')->description('Printed on the EMP501 / e@syFile submission and used as the reply address for payslip emails.')->schema([Grid::make(3)->schema([
                TextInput::make('payroll_contact_name')->label('Name')->maxLength(255),
                TextInput::make('payroll_contact_phone')->label('Phone')->tel()->maxLength(40),
                TextInput::make('payroll_contact_email')->label('Email')->email()->maxLength(255),
            ])]),
            Section::make('Calculation')->schema([Grid::make(3)->schema([
                Toggle::make('sdl_registered')->label('Registered for SDL')->helperText('SDL only applies once annual payroll is over the threshold (R500 000).')->inline(false),
                Toggle::make('eti_enabled')->label('Claim the Employment Tax Incentive')->helperText('Calculated automatically for qualifying employees aged 18–29.')->inline(false),
                TextInput::make('monthly_pay_day')->label('Monthly pay day')->numeric()->minValue(1)->maxValue(31)->default(25)
                    ->helperText('Suggested pay date for monthly runs (moves back to a weekday).'),
            ])]),
            Section::make('Expense claims')->schema([Grid::make(2)->schema([
                TextInput::make('mileage_rate')->label('Rate per business km (own car)')->numeric()->minValue(0)->prefix('R')->default(4.84)
                    ->helperText('SARS simplified rate (R4.84 from 1 March 2025). Paying more than this rate makes the excess taxable.'),
                TextInput::make('receipt_required_over')->label('Slip required for expenses over')->numeric()->minValue(0)->prefix('R')->default(0)
                    ->helperText('0 = every expense needs a slip.'),
            ])]),
            Section::make('Careers and recruitment')->schema([Grid::make(2)->schema([
                Toggle::make('careers_enabled')->label('Show the careers page on the website')->helperText('Lists open, public vacancies at /careers with an online application form.')->inline(false),
                TextInput::make('applicant_retention_months')->label('Keep unsuccessful applicants for')->numeric()->integer()->minValue(1)->maxValue(60)->suffix('months')->default(12)
                    ->helperText('POPIA: after this, their CV and personal details are deleted automatically.'),
                Textarea::make('careers_intro')->label('Careers page introduction')->rows(3)->maxLength(1000)->columnSpanFull(),
            ])]),
            Section::make('Discipline')->description('How long a warning stays valid (Labour Relations Act, Schedule 8: warnings lapse after a reasonable time).')->schema([Grid::make(3)->schema([
                TextInput::make('warning_verbal_months')->label('Verbal warning')->numeric()->integer()->minValue(1)->maxValue(24)->suffix('months')->default(3),
                TextInput::make('warning_written_months')->label('Written warning')->numeric()->integer()->minValue(1)->maxValue(24)->suffix('months')->default(6),
                TextInput::make('warning_final_months')->label('Final written warning')->numeric()->integer()->minValue(1)->maxValue(24)->suffix('months')->default(12),
            ])]),
            Section::make('Payslip emails')->schema([Grid::make(1)->schema([
                Toggle::make('payslip_password')->label('Protect emailed payslips with the employee\'s ID / passport number')->inline(false),
                Textarea::make('payslip_message')->label('Email message')->rows(3)->maxLength(1000)->placeholder('Your payslip for this period is attached.'),
            ])]),
        ])->statePath('data');
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $d = $this->form->getState();
        $d['paye_reference'] = ($d['paye_reference'] ?? null) ? preg_replace('/\D/', '', $d['paye_reference']) : null;
        foreach (['sdl_reference', 'uif_reference'] as $k) {
            $d[$k] = ($d[$k] ?? null) ? strtoupper(preg_replace('/\s+/', '', $d[$k])) : null;
        }
        $d['monthly_pay_day'] = max(1, min(31, (int) ($d['monthly_pay_day'] ?? 25)));
        $d['mileage_rate'] = round(max((float) ($d['mileage_rate'] ?? 4.84), 0), 2);
        $d['receipt_required_over'] = round(max((float) ($d['receipt_required_over'] ?? 0), 0), 2);
        foreach (['applicant_retention_months' => 12, 'warning_verbal_months' => 3, 'warning_written_months' => 6, 'warning_final_months' => 12] as $k => $def) {
            $d[$k] = max(1, min(60, (int) ($d[$k] ?? $def) ?: $def));
        }
        $d['careers_intro'] = trim((string) ($d['careers_intro'] ?? '')) ?: null;
        foreach (['eti_enabled', 'sdl_registered', 'payslip_password', 'careers_enabled'] as $k) {
            $d[$k] = (bool) ($d[$k] ?? false);
        }
        AccountingSetting::current()->update(array_intersect_key($d, array_flip(self::FIELDS)));
        Notification::make()->title('Payroll settings saved')->success()->send();
    }
}
