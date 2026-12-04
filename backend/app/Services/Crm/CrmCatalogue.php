<?php

namespace App\Services\Crm;

use App\Models\Accounting\Account;
use App\Models\Accounting\TaxRate;
use App\Models\Crm\ContractType;
use App\Models\Crm\Item;
use App\Models\Crm\LeadSource;
use App\Models\Crm\LeadStatus;
use Illuminate\Support\Facades\Schema;

/** First-run CRM set-up: board stages, lead sources, contract templates and a few products. Runs once; admins edit after that. */
class CrmCatalogue
{
    public const STATUSES = [['New', '#6b7280'], ['Contacted', '#257de0'], ['Qualified', '#7c3aed'], ['Proposal sent', '#d97706'], ['Negotiation', '#0d9488']];

    public const SOURCES = ['Website enquiry', 'Provider application', 'Referral', 'Phone call', 'Email', 'Cold call / outreach', 'Conference / event',
        'Social media', 'Existing customer', 'Other'];

    public static function ensure(): void
    {
        if (! Schema::hasTable('crm_lead_statuses')) {
            return;
        }
        if (! LeadStatus::query()->exists()) {
            foreach (self::STATUSES as $i => [$name, $color]) {
                LeadStatus::query()->create(['name' => $name, 'color' => $color, 'sort' => $i + 1]);
            }
        }
        if (! LeadSource::query()->exists()) {
            foreach (self::SOURCES as $name) {
                LeadSource::query()->create(['name' => $name]);
            }
        }
        if (! ContractType::query()->exists()) {
            foreach (self::contractTypes() as [$name, $months, $template]) {
                ContractType::query()->create(['name' => $name, 'default_months' => $months, 'template' => $template]);
            }
        }
        if (! Item::query()->exists() && Schema::hasTable('acc_accounts')) {
            $acc = fn (string $code) => Account::query()->where('code', $code)->value('id');
            $tax = Schema::hasTable('acc_tax_rates') ? TaxRate::defaultId() : null;
            foreach ([
                ['Practice software subscription', 'Bookings, encounters, scripts, billing and claims for one practice.', 'month', 0, '4210', 'Subscriptions'],
                ['Additional practitioner', 'Each extra doctor or practitioner on the practice account.', 'month', 0, '4210', 'Subscriptions'],
                ['Onboarding and data import', 'Set-up, import from the current system and staff training.', 'once', 0, '4300', 'Services'],
                ['Featured listing', 'Top placement in search results in the practice\'s area.', 'month', 0, '4400', 'Advertising'],
                ['Corporate wellness programme', 'Virtual GP access, health checks and shuttle transport for employees.', 'employee / month', 0, '4500', 'Corporate'],
                ['On-site wellness day', 'Screening day at the client\'s premises (BP, glucose, BMI, HIV counselling and testing).', 'day', 0, '4500', 'Corporate'],
            ] as [$name, $desc, $unit, $price, $code, $group]) {
                Item::query()->create(['name' => $name, 'description' => $desc, 'unit' => $unit, 'unit_price' => $price, 'account_id' => $acc($code), 'tax_rate_id' => $tax, 'group' => $group]);
            }
        }
    }

    /** Starting texts only: have them checked by your attorney before first use. */
    public static function contractTypes(): array
    {
        $parties = "**Between:** {company} (\"Prompt Aid\")\n\n**And:** {customer}{registration} (\"the Customer\")\n\n**Start date:** {start_date}  \n**End date:** {end_date}";
        $sign = "\n\n## Signature\n\nSigned electronically under the Electronic Communications and Transactions Act 25 of 2002. Each party confirms that it is authorised to sign.";

        return [
            ['Practice listing and software agreement', 12, $parties."\n\n## 1. Services\n\nPrompt Aid lists the Customer's practice on the Prompt Aid platform and gives it access to the practice software (bookings, encounters, prescriptions, billing and claims) as described in the accepted proposal.\n\n## 2. Fees\n\nThe Customer pays the fees in the accepted proposal ({value}), monthly in advance by debit order or EFT. Fees increase once a year, with 30 days' written notice.\n\n## 3. Professional responsibility\n\nThe Customer stays fully responsible for the clinical care it gives and must keep its HPCSA / SAPC / professional registration and professional indemnity cover valid, and send renewals to Prompt Aid.\n\n## 4. Patient information (POPIA)\n\nPrompt Aid processes patient information only on the Customer's instructions, as its operator, under the POPIA operator agreement between the parties.\n\n## 5. Term and termination\n\nThis agreement runs from the start date to the end date and then renews for 12 months at a time unless either party gives 30 days' written notice. Either party may end it immediately if the other materially breaches it and does not fix the breach within 14 days of written notice.\n\n## 6. General\n\nSouth African law applies. This agreement, with the accepted proposal, is the whole agreement between the parties.".$sign],
            ['POPIA operator agreement (data processing)', null, $parties."\n\n## 1. Roles\n\nThe Customer is the responsible party for its patients' personal information. Prompt Aid is its operator under section 21 of the Protection of Personal Information Act 4 of 2013.\n\n## 2. Instructions\n\nPrompt Aid processes personal information only to provide the services, on the Customer's documented instructions, and never sells it or uses it for its own marketing.\n\n## 3. Security\n\nPrompt Aid keeps appropriate, reasonable technical and organisational measures in place (section 19), including encryption, access control, logging of access to health information and staff confidentiality undertakings.\n\n## 4. Security compromises\n\nPrompt Aid tells the Customer without undue delay, and in any event within 72 hours, if it reasonably believes personal information has been accessed or acquired by an unauthorised person (section 22).\n\n## 5. Sub-operators and transfers\n\nPrompt Aid uses only sub-operators bound by equivalent obligations and transfers information outside South Africa only as section 72 allows.\n\n## 6. End of the services\n\nWhen the services end, Prompt Aid returns or destroys the personal information as the Customer instructs, unless the law requires it to be kept (for example the HPCSA record-keeping periods).".$sign],
            ['Corporate wellness agreement', 12, $parties."\n\n## 1. Services\n\nPrompt Aid gives the Customer's employees access to the wellness services in the accepted proposal: virtual GP consultations, health screening, shuttle transport to care and the employee health dashboard.\n\n## 2. Eligible employees\n\nThe Customer sends Prompt Aid an updated list of eligible employees each month. Employees join voluntarily and give their own consent to Prompt Aid.\n\n## 3. Confidentiality of employee health information\n\nThe Customer receives only anonymised, aggregated reports (with no group smaller than 10 people). No individual employee's health information is ever given to the Customer without that employee's written consent.\n\n## 4. Fees\n\n{value}, invoiced monthly in arrears per eligible employee, payable within 30 days of invoice.\n\n## 5. Term\n\nFrom the start date to the end date; renews for 12 months at a time unless either party gives 60 days' written notice.".$sign],
            ['Medical scheme / insurer agreement', 24, $parties."\n\n## 1. Purpose\n\nThe parties work together so that the scheme's members can find and book network providers, use virtual consultations and get transport to care through Prompt Aid.\n\n## 2. Claims and payments\n\nClaims are submitted electronically in the scheme's format. Tariffs, co-payments and authorisation rules are set out in the schedule to this agreement.\n\n## 3. Member information\n\nEach party processes members' personal and health information lawfully under POPIA and the Medical Schemes Act 131 of 1998, only for the purposes of this agreement.\n\n## 4. Term\n\nFrom the start date to the end date, renewable by written agreement.".$sign],
            ['Service level agreement', 12, $parties."\n\n## 1. Availability\n\nPrompt Aid aims for 99.5% monthly availability of the platform, excluding planned maintenance announced at least 48 hours ahead.\n\n## 2. Support\n\n| Priority | Example | First response | Target fix |\n|---|---|---|---|\n| Critical | Practice cannot book or bill | 1 hour | 8 hours |\n| High | A key feature is not working | 4 hours | 2 working days |\n| Normal | Question or minor issue | 1 working day | 5 working days |\n\n## 3. Service credits\n\nIf availability falls below 99.5% in a month, the Customer gets a credit of 5% of that month's fee for each 0.5% below the target, up to 25%.".$sign],
            ['Referral partner agreement', 12, $parties."\n\n## 1. Referrals\n\nThe partner introduces practices, pharmacies and businesses to Prompt Aid. A referral counts when the referred customer signs within 90 days of the introduction.\n\n## 2. Commission\n\n{value}, paid monthly for the first 12 months of each referred customer's paid subscription. No commission is paid on patient fees, medicines or clinical services.\n\n## 3. Conduct\n\nThe partner may not offer anything of value to a healthcare practitioner to induce referrals of patients, and must follow the HPCSA ethical rules on perverse incentives.".$sign],
            ['Non-disclosure agreement', 24, $parties."\n\n## 1. Confidential information\n\nEverything one party shares with the other about its business, systems, prices, patients or members is confidential, unless it is already public or the receiving party already lawfully had it.\n\n## 2. Use\n\nThe receiving party uses confidential information only to evaluate or carry out the proposed business relationship, and shares it only with people who need to know it and are bound by the same confidentiality.\n\n## 3. Duration\n\nThe obligations last for the term of this agreement and three years after it ends.".$sign],
        ];
    }
}
