<?php

namespace App\Filament\Resources\Accounting\Support;

use App\Providers\AccountingServiceProvider;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Accounting access + small helpers shared by every Accounting screen in /staff.
 *  view   = see the books;  post = capture & approve;  manage = settings, chart, lock date, reconciliations;
 *  payroll = employees & payroll (salary data).
 */
class Acc
{
    public const GROUP = 'Accounting';

    public const REPORTS_GROUP = 'Accounting reports';

    public const SETUP_GROUP = 'Accounting setup';

    public const HR_GROUP = 'Payroll & HR';

    public const HR_COMPLIANCE_GROUP = 'Payroll compliance';

    public const HR_SETUP_GROUP = 'Payroll setup';

    public const TALENT_GROUP = 'People & talent';

    public static function can(string $level = 'view'): bool
    {
        $u = Auth::user();
        if (! $u || $u->status !== 'active' || ! AccountingServiceProvider::ready()) {
            return false;
        }
        // Practice / provider roles never see Prompt Aid's own books, whatever a role grants.
        if (in_array($u->role, [\App\Models\User::ROLE_DOCTOR, \App\Models\User::ROLE_CLINIC_ADMIN, \App\Models\User::ROLE_PRACTICE_RECEPTION,
            \App\Models\User::ROLE_PATIENT, \App\Models\User::ROLE_DRIVER, \App\Models\User::ROLE_PHARMACY_ADMIN, \App\Models\User::ROLE_THIRD_PARTY], true)) {
            return false;
        }

        return match ($level) {
            'payroll' => $u->hasPermission('payroll.manage'),
            'hr' => $u->hasPermission('hr.approve') || $u->hasPermission('payroll.manage'),
            'recruit' => $u->hasPermission('hr.recruit') || $u->hasPermission('hr.approve') || $u->hasPermission('payroll.manage'),
            'cases' => $u->hasPermission('hr.cases') || $u->hasPermission('payroll.manage'),
            'people' => $u->hasPermission('hr.approve') || $u->hasPermission('payroll.manage') || $u->hasPermission('hr.recruit') || $u->hasPermission('hr.cases'),
            'crm' => $u->hasPermission('crm.view') || $u->hasPermission('crm.manage') || $u->hasPermission('sales.view') || $u->hasPermission('sales.manage'),
            'sales' => $u->hasPermission('sales.view') || $u->hasPermission('sales.manage') || $u->hasPermission('sales.setup'),
            'sales_manage' => $u->hasPermission('sales.manage') || $u->hasPermission('sales.setup'),
            'sales_setup' => $u->hasPermission('sales.setup'),
            'crm_manage' => $u->hasPermission('crm.manage'),
            'crm_setup' => $u->hasPermission('crm.setup'),
            'manage' => $u->hasPermission('accounting.manage'),
            'post' => $u->hasPermission('accounting.post') || $u->hasPermission('accounting.manage'),
            default => $u->hasPermission('accounting.view') || $u->hasPermission('accounting.post') || $u->hasPermission('accounting.manage'),
        };
    }

    public static function money(float|int|string|null $v): string
    {
        $v = (float) $v;

        return ($v < 0 ? '-R ' : 'R ').number_format(abs($v), 2, '.', ' ');
    }

    /** Run a service call; turn validation / runtime errors into a red notification instead of a crash. */
    public static function attempt(callable $fn, ?string $success = null): mixed
    {
        try {
            $r = $fn();
            if ($success) {
                Notification::make()->title($success)->success()->send();
            }

            return $r;
        } catch (ValidationException $e) {
            Notification::make()->title('Not saved')->body(collect($e->errors())->flatten()->first() ?? $e->getMessage())->danger()->persistent()->send();
        } catch (\RuntimeException $e) {
            Notification::make()->title('Not saved')->body($e->getMessage())->danger()->persistent()->send();
        }

        return null;
    }

    /** Like attempt(), but rethrows as a Halt so a modal stays open with the user's input. */
    public static function orHalt(callable $fn, ?string $success = null): mixed
    {
        try {
            $r = $fn();
            if ($success) {
                Notification::make()->title($success)->success()->send();
            }

            return $r;
        } catch (ValidationException $e) {
            Notification::make()->title('Not saved')->body(collect($e->errors())->flatten()->first() ?? $e->getMessage())->danger()->persistent()->send();
        } catch (\RuntimeException $e) {
            Notification::make()->title('Not saved')->body($e->getMessage())->danger()->persistent()->send();
        }
        throw new \Filament\Support\Exceptions\Halt;
    }

    /** Line items repeater shared by quotes, purchase orders and credit notes (discount + cost centre aware). */
    public static function linesRepeater(callable $accountOptions, bool $accountRequired = true, bool $discount = true): \Filament\Forms\Components\Repeater
    {
        $vat = \App\Models\Accounting\AccountingSetting::current()->vat_registered;
        $cc = \App\Models\Accounting\CostCentre::query()->where('is_active', true)->exists();
        $desc = 12 - 3 - 1 - 2 - ($discount ? 1 : 0) - ($vat ? 2 : 0) - ($cc ? 2 : 0);

        return \Filament\Forms\Components\Repeater::make('lines')->label('Lines')->required()->minItems(1)->reorderable()->live()
            ->defaultItems(1)->addActionLabel('Add line')
            ->schema([
                \Filament\Schemas\Components\Grid::make(12)->schema([
                    \Filament\Forms\Components\Select::make('account_id')->label('Account')->required($accountRequired)->searchable()
                        ->options($accountOptions)->placeholder($accountRequired ? 'Choose…' : 'Optional until invoiced')->columnSpan(3),
                    \Filament\Forms\Components\TextInput::make('description')->required()->maxLength(255)->columnSpan(max($desc, 2)),
                    \Filament\Forms\Components\TextInput::make('quantity')->label('Qty')->numeric()->required()->default(1)->minValue(0.01)->live(onBlur: true)->columnSpan(1),
                    \Filament\Forms\Components\TextInput::make('unit_price')->label('Unit price')->numeric()->required()->step(0.01)->live(onBlur: true)->columnSpan(2),
                    \Filament\Forms\Components\TextInput::make('discount_percent')->label('Disc. %')->numeric()->default(0)->minValue(0)->maxValue(100)
                        ->live(onBlur: true)->visible($discount)->columnSpan(1),
                    \Filament\Forms\Components\Select::make('tax_rate_id')->label('VAT')->options(fn () => \App\Models\Accounting\TaxRate::options())
                        ->default(fn () => \App\Models\Accounting\TaxRate::defaultId())->visible($vat)->live()->columnSpan(2),
                    \Filament\Forms\Components\Select::make('cost_centre_id')->label('Cost centre')->options(fn () => \App\Models\Accounting\CostCentre::options())
                        ->visible($cc)->columnSpan(2),
                ]),
            ]);
    }

    /** Live totals under a lines repeater (handles discount %). */
    public static function totals(array $lines): \Illuminate\Support\HtmlString
    {
        $rates = \App\Models\Accounting\TaxRate::query()->pluck('rate', 'id');
        $sub = 0;
        $vat = 0;
        $disc = 0;
        foreach ($lines as $l) {
            $gross = round((float) ($l['quantity'] ?? 0) * (float) ($l['unit_price'] ?? 0), 2);
            $net = round($gross * (1 - min(max((float) ($l['discount_percent'] ?? 0), 0), 100) / 100), 2);
            $disc += $gross - $net;
            $sub += $net;
            $vat += round($net * (float) ($rates[$l['tax_rate_id'] ?? 0] ?? 0) / 100, 2);
        }

        return new \Illuminate\Support\HtmlString('<div style="text-align:right;font-variant-numeric:tabular-nums;line-height:1.8">'
            .($disc > 0 ? 'Discount <b>'.e(self::money($disc)).'</b> &nbsp; ' : '')
            .'Subtotal <b>'.e(self::money($sub)).'</b>'.($vat ? ' &nbsp; VAT <b>'.e(self::money($vat)).'</b>' : '')
            .' &nbsp; Total <b style="font-size:1.15em">'.e(self::money($sub + $vat)).'</b></div>');
    }

    /** "Email" row action for a printable document kind (invoice, quote, purchase_order, credit_note, supplier_credit). */
    public static function emailAction(string $kind): \Filament\Actions\Action
    {
        return \Filament\Actions\Action::make('email')->label('Email')->icon('heroicon-o-envelope')
            ->visible(fn ($record) => self::can('post') && $record->status !== 'void')
            ->fillForm(fn ($record) => ['to' => $record->contact?->email, 'message' => \App\Models\Accounting\AccountingSetting::current()->email_message])
            ->modalDescription(fn ($record) => $record->emailed_at ? 'Last emailed '.$record->emailed_at->format('j M Y H:i').'.' : null)
            ->schema([
                \Filament\Forms\Components\TextInput::make('to')->label('To')->required()->helperText('Separate several addresses with commas.'),
                \Filament\Forms\Components\TextInput::make('cc')->label('CC')->email(),
                \Filament\Forms\Components\Textarea::make('message')->rows(4)->maxLength(2000),
            ])
            ->action(function ($record, array $data) use ($kind) {
                if (! \App\Services\Accounting\DocumentMailer::mailConfigured()) {
                    \Filament\Notifications\Notification::make()->title('Email is not set up on this server')
                        ->body('Ask the developer to set MAIL_MAILER and the SMTP details in .env. You can still Print / PDF and attach it yourself.')->warning()->persistent()->send();

                    throw new \Filament\Support\Exceptions\Halt;
                }
                self::orHalt(fn () => app(\App\Services\Accounting\DocumentMailer::class)->sendDocument($kind, $record->id, $data['to'], $data['message'] ?? null, $data['cc'] ?? null), 'Sent');
            });
    }
}
