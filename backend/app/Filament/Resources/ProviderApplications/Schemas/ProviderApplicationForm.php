<?php

namespace App\Filament\Resources\ProviderApplications\Schemas;

use App\Filament\Resources\ProviderApplications\ProviderApplicationResource;
use App\Models\ProviderApplication;
use App\Services\Crm\ProviderGate;
use Filament\Forms\Components\Placeholder;
use Illuminate\Support\HtmlString;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProviderApplicationForm
{
    public static function configure(Schema $schema): Schema
    {
        $readOnly = fn () => ! ProviderApplicationResource::canChangeDetails();

        return $schema
            ->disabled($readOnly)
            ->components([
                Section::make('Verification gate')
                    ->visible(fn (?ProviderApplication $record) => $record && ProviderGate::ready())
                    ->schema([
                        Placeholder::make('gate')->hiddenLabel()->content(fn (?ProviderApplication $record) => $record ? self::gate($record) : null),
                    ]),
                Section::make('Application')
                    ->schema([
                        Select::make('type')
                            ->options([
                                ProviderApplication::TYPE_CLINIC => 'Clinic',
                                ProviderApplication::TYPE_DOCTOR => 'Doctor',
                                ProviderApplication::TYPE_PHARMACY => 'Pharmacy',
                                ProviderApplication::TYPE_THIRD_PARTY => 'Lab / specialist / other',
                            ])
                            ->required()
                            ->disabled(),
                        TextInput::make('business_name')->required()->maxLength(255),
                        TextInput::make('contact_name')->required()->maxLength(255),
                        TextInput::make('email')->email()->required()->maxLength(255),
                        TextInput::make('phone')->required()->maxLength(30),
                        TextInput::make('registration_no')->label('Registration no.')->maxLength(255),
                        TextInput::make('hpcsa_sapc_no')->label('HPCSA / SAPC no.')->maxLength(255),
                    ])->columns(2),
                Section::make('Review')
                    ->schema([
                        Select::make('status')
                            // 'approved'/'rejected' are only ever offered as
                            // options once the record already carries one of
                            // those values (so it still displays correctly),
                            // and the field locks at that point — the header
                            // Approve/Reject actions are the only paths that
                            // may SET either value, since they're the only
                            // ones that actually create the real
                            // Clinic/DoctorProfile/Pharmacy record and notify
                            // the applicant; picking "Approved" directly here
                            // would mark the application done without any of
                            // that happening.
                            ->options(function (?ProviderApplication $record): array {
                                $options = [
                                    ProviderApplication::STATUS_SUBMITTED => 'Submitted',
                                    ProviderApplication::STATUS_UNDER_REVIEW => 'Under review',
                                ];

                                if ($record && in_array($record->status, [
                                    ProviderApplication::STATUS_APPROVED, ProviderApplication::STATUS_REJECTED,
                                ], true)) {
                                    $options[ProviderApplication::STATUS_APPROVED] = 'Approved';
                                    $options[ProviderApplication::STATUS_REJECTED] = 'Rejected';
                                }

                                return $options;
                            })
                            ->disabled(fn (?ProviderApplication $record) => ProviderGate::ready() || ($record && in_array($record->status, [
                                ProviderApplication::STATUS_APPROVED, ProviderApplication::STATUS_REJECTED,
                            ], true)))
                            ->helperText(fn () => ProviderGate::ready()
                                ? 'Set by the gate buttons above: Complete intake, Verify & approve, Send back or Reject.'
                                : 'Use the Approve/Reject buttons above to finalise a decision — they create the real provider record and notify the applicant, which this field alone does not.')
                            ->required(),
                        Textarea::make('rejection_reason')->columnSpanFull(),
                        Textarea::make('notes')
                            ->label('Internal notes')
                            ->helperText('Not visible to the applicant.')
                            ->columnSpanFull(),
                    ])->columns(2),
            ]);
    }

    /** Where the application is in the gate, who did what, and what was checked. */
    private static function gate(ProviderApplication $a): HtmlString
    {
        $stage = ProviderGate::stage($a);
        $colors = ['intake' => '#d97706', 'verification' => '#257de0', 'approved' => '#16a34a', 'rejected' => '#6b7280'];
        $step = function (string $title, bool $done, bool $current, string $body) {
            $c = $done ? '#16a34a' : ($current ? '#257de0' : '#9ca3af');

            return '<div style="flex:1;min-width:240px;border:1px solid '.$c.'55;border-radius:12px;padding:12px 14px">'
                .'<div style="font-weight:700;color:'.$c.';font-size:13px">'.($done ? '✓ ' : '').e($title).'</div>'
                .'<div style="font-size:13px;margin-top:6px;line-height:1.5">'.$body.'</div></div>';
        };
        $user = fn (?int $id) => $id ? e(\App\Models\User::query()->whereKey($id)->value('name') ?? 'Former user') : '—';
        $list = fn (array $items) => '<ul style="margin:6px 0 0 18px;list-style:disc">'.implode('', array_map(fn ($i) => '<li>'.$i.'</li>', $items)).'</ul>';

        $intakeDone = (bool) $a->intake_at;
        $checklist = ProviderGate::checklist($a->type);
        $intakeBody = $intakeDone
            ? 'Done by <b>'.$user($a->intake_by).'</b> on '.e($a->intake_at->format('j M Y H:i'))
                .$list(array_map(fn ($k) => e($checklist[$k] ?? $k), (array) $a->intake_checklist))
                .($a->intake_notes ? '<div style="margin-top:6px;color:#6b7280">Notes: '.nl2br(e($a->intake_notes)).'</div>' : '')
            : 'An officer confirms the checklist, documents and registration numbers, then clicks <b>Complete intake</b>.';
        if (! $intakeDone && $a->sent_back_reason) {
            $intakeBody .= '<div style="margin-top:8px;padding:8px 10px;border-radius:8px;background:rgba(208,33,28,.07);color:#b91c1c"><b>Sent back:</b> '.nl2br(e($a->sent_back_reason)).'</div>';
        }

        $verified = (bool) $a->verified_at;
        $checks = collect((array) $a->verification_checks)->except('_at');
        $verifyBody = $verified
            ? 'Verified by <b>'.$user($a->verified_by).'</b> on '.e($a->verified_at->format('j M Y H:i'))
                .$list($checks->map(fn ($c) => e($c['label'] ?? '').' — <span style="color:#6b7280">'.e($c['reference'] ?? '').'</span>')->values()->all())
            : 'A different authorised person checks each register and records a reference, then clicks <b>Verify &amp; approve</b>. The provider goes live only then.';

        return new HtmlString(
            '<div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;font-size:13px"><span style="padding:3px 10px;border-radius:999px;font-weight:700;color:#fff;background:'.$colors[$stage].'">'
            .e(ProviderGate::STAGES[$stage]).'</span><span style="color:#6b7280">Recruited by '.$user($a->recruited_by ?: ProviderGate::recruiterFor($a)).'</span></div>'
            .'<div style="display:flex;flex-wrap:wrap;gap:12px">'
            .$step('Stage 1 · Intake', $intakeDone, $stage === 'intake', $intakeBody)
            .$step('Stage 2 · Verification', $verified, $stage === 'verification', $verifyBody)
            .'</div>');
    }
}
