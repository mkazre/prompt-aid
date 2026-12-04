<?php

namespace App\Services\Hr;

use App\Models\Hr\ChecklistTemplate;
use App\Models\Hr\Course;
use Illuminate\Support\Facades\Schema;

/**
 * Starting content for release C, added once when the tables are empty: a standard onboarding and offboarding checklist
 * (SA practice: contract, tax and UIF details, POPIA, health & safety, certificate of service, UI-19) and the usual
 * compliance courses. Everything can be edited or switched off.
 */
class TalentCatalogue
{
    public const ONBOARDING = [
        // [title, assignee, days from start date, requires upload, description]
        ['Send the signed employment contract', 'hr', -5, true, 'BCEA s29: written particulars of employment, signed by both parties.'],
        ['Collect certified ID copy, bank confirmation letter and tax number', 'hr', -2, true, null],
        ['Capture the employee on payroll (tax, UIF, bank details) and check the first payslip', 'hr', 0, false, null],
        ['Set up email, system logins and the self-service login', 'it', -1, false, 'Staff → Employees → Give self-service access.'],
        ['Prepare workstation, equipment, access card and uniform', 'manager', -1, false, null],
        ['Welcome and introduce the team', 'manager', 0, false, null],
        ['Company induction: code of conduct, policies, leave and pay', 'hr', 1, false, null],
        ['POPIA and patient confidentiality briefing', 'hr', 2, false, 'Everyone handling personal or health information must understand POPIA.'],
        ['Health and safety induction (OHS Act): emergency exits, first aid, incident reporting', 'manager', 1, false, null],
        ['Complete my personal details and emergency contact', 'employee', 1, false, 'My workspace → My details.'],
        ['Upload my qualifications and professional registration (HPCSA, SANC, SAPC…)', 'employee', 5, true, null],
        ['Read and accept the company policies', 'employee', 3, false, null],
        ['Agree goals for the probation period', 'manager', 14, false, 'My workspace → My team → Goals.'],
        ['Probation check-in (1 month)', 'manager', 30, false, null],
        ['Probation review and confirmation of appointment', 'manager', 90, false, null],
    ];

    public const OFFBOARDING = [
        // days relative to the last working day
        ['File the resignation / termination letter', 'hr', -20, true, null],
        ['Agree the handover plan', 'manager', -14, false, null],
        ['Exit interview', 'hr', -3, false, null],
        ['Return laptop, phone, keys, access card and uniform', 'manager', 0, false, null],
        ['Remove system access, email and the self-service login', 'it', 0, false, null],
        ['Final pay: leave pay-out, notice pay, loans and deductions', 'hr', 0, false, null],
        ['Issue the certificate of service (BCEA s42)', 'hr', 0, false, 'Employees → the person → More → Certificate of service.'],
        ['Complete and give the UI-19 for the UIF claim', 'hr', 0, false, 'Employees → the person → More → UI-19.'],
        ['Issue the IRP5 / tax certificate', 'hr', 14, false, null],
    ];

    public const COURSES = [
        // [name, category, hours, validity months, mandatory, delivery]
        ['Company induction', 'induction', 4, null, true, 'in_person'],
        ['POPIA awareness and patient confidentiality', 'compliance', 2, 24, true, 'online'],
        ['First aid level 1', 'safety', 16, 36, false, 'in_person'],
        ['Fire safety and evacuation', 'safety', 2, 24, false, 'in_person'],
        ['Basic life support (BLS)', 'clinical', 8, 24, false, 'in_person'],
        ['Infection prevention and control', 'clinical', 4, 24, false, 'online'],
        ['Customer care', 'soft_skills', 8, null, false, 'in_person'],
    ];

    public static function ensure(): void
    {
        if (! Schema::hasTable('hr_checklist_templates') || ! Schema::hasTable('hr_courses')) {
            return;
        }
        if (! ChecklistTemplate::query()->exists()) {
            foreach (['onboarding' => ['Standard onboarding', self::ONBOARDING], 'offboarding' => ['Standard offboarding', self::OFFBOARDING]] as $kind => [$name, $items]) {
                $t = ChecklistTemplate::query()->create(['name' => $name, 'kind' => $kind, 'is_default' => true, 'is_active' => true]);
                foreach ($items as $i => [$title, $who, $days, $upload, $desc]) {
                    $t->items()->create(['title' => $title, 'assignee' => $who, 'due_days' => $days, 'requires_upload' => $upload, 'description' => $desc, 'sort' => ($i + 1) * 10]);
                }
            }
        }
        if (! Course::query()->exists()) {
            foreach (self::COURSES as [$name, $cat, $hours, $valid, $mandatory, $delivery]) {
                Course::query()->create(['name' => $name, 'category' => $cat, 'duration_hours' => $hours, 'validity_months' => $valid,
                    'is_mandatory' => $mandatory, 'delivery' => $delivery, 'is_active' => true]);
            }
        }
    }
}
