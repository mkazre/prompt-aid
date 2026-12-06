<?php

namespace App\Support\Icons;

/**
 * The Prompt Aid icon library: medical and general icons (resources/svg/pa, drawn in one
 * outline style) plus the colour tones used for the round icon discs on the website.
 * Staff pick an icon and a tone (or their own colour) for care categories and shop
 * categories, so new entries look like the ones that ship with the site.
 */
class IconLibrary
{
    /** key => [label, from, to] */
    public const TONES = [
        'red' => ['Red', '#E0362F', '#F43F5E'],
        'blue' => ['Blue', '#2563EB', '#0EA5E9'],
        'navy' => ['Navy', '#0A1F4D', '#2563EB'],
        'teal' => ['Teal', '#0D9488', '#2DD4BF'],
        'green' => ['Green', '#16A34A', '#4ADE80'],
        'amber' => ['Amber', '#F59E0B', '#FBBF24'],
        'orange' => ['Orange', '#EA580C', '#FB923C'],
        'pink' => ['Pink', '#DB2777', '#F472B6'],
        'violet' => ['Violet', '#7C3AED', '#A78BFA'],
        'indigo' => ['Indigo', '#4F46E5', '#818CF8'],
        'sky' => ['Sky', '#0284C7', '#38BDF8'],
        'slate' => ['Slate', '#334155', '#64748B'],
    ];

    public const GROUPS = ['Medical', 'Body', 'Wellness', 'People & support', 'Places & transport', 'General'];

    /** [name, label, group, keywords] */
    private const ICONS = [
        ['pa-stethoscope', 'Stethoscope', 'Medical', 'doctor gp general practitioner'],
        ['pa-tooth', 'Tooth', 'Medical', 'dentist dental teeth'],
        ['pa-pill', 'Pill', 'Medical', 'pharmacy medicine capsule'],
        ['pa-pill-bottle', 'Pill bottle', 'Medical', 'pharmacy medicine script'],
        ['pa-tablets', 'Tablets', 'Medical', 'pharmacy medicine'],
        ['pa-syringe', 'Syringe', 'Medical', 'vaccine injection jab'],
        ['pa-bandage', 'Plaster', 'Medical', ''],
        ['pa-briefcase-medical', 'Medical kit', 'Medical', ''],
        ['pa-clipboard-plus', 'Medical record', 'Medical', ''],
        ['pa-cross', 'Cross', 'Medical', ''],
        ['pa-heart-pulse', 'Heart rate', 'Medical', 'cardiology vitals'],
        ['pa-activity', 'Activity', 'Medical', ''],
        ['pa-thermometer', 'Thermometer', 'Medical', ''],
        ['pa-microscope', 'Microscope', 'Medical', 'lab laboratory pathology'],
        ['pa-test-tube', 'Test tube', 'Medical', 'lab blood test'],
        ['pa-test-tubes', 'Test tubes', 'Medical', 'lab blood tests'],
        ['pa-flask-conical', 'Flask', 'Medical', ''],
        ['pa-dna', 'DNA', 'Medical', 'genetics'],
        ['pa-scan-line', 'X-ray / scan', 'Medical', 'radiology xray mri ct'],
        ['pa-scan-heart', 'Heart scan', 'Medical', ''],
        ['pa-scan-face', 'Face scan', 'Medical', ''],
        ['pa-radiation', 'Radiation', 'Medical', 'radiology oncology'],
        ['pa-droplet', 'Droplet', 'Medical', 'blood'],
        ['pa-virus', 'Virus', 'Medical', ''],
        ['pa-hospital', 'Hospital', 'Medical', 'clinic hospital'],
        ['pa-ambulance', 'Ambulance', 'Medical', 'emergency transport'],
        ['pa-siren', 'Emergency', 'Medical', ''],
        ['pa-house-plus', 'Home care', 'Medical', ''],
        ['pa-bed', 'Bed', 'Medical', ''],
        ['pa-bed-double', 'Ward bed', 'Medical', ''],
        ['pa-shield-plus', 'Cover / insurance', 'Medical', ''],
        ['pa-stretcher', 'Stretcher', 'Medical', ''],
        ['pa-brain', 'Brain', 'Body', 'mental health psychology psychiatry neurology'],
        ['pa-brain-circuit', 'Neurology', 'Body', ''],
        ['pa-lungs', 'Lungs', 'Body', 'pulmonology respiratory asthma'],
        ['pa-bone', 'Bone', 'Body', 'orthopaedic'],
        ['pa-ear', 'Ear', 'Body', 'audiology ent hearing'],
        ['pa-eye', 'Eye', 'Body', 'optometrist ophthalmology vision'],
        ['pa-glasses', 'Glasses', 'Body', 'optometrist vision'],
        ['pa-hand', 'Hand', 'Body', ''],
        ['pa-footprints', 'Footprints', 'Body', 'podiatry'],
        ['pa-baby', 'Baby', 'Body', 'paediatric child maternity'],
        ['pa-venus', 'Venus', 'Body', 'women gynaecology'],
        ['pa-mars', 'Mars', 'Body', 'men urology'],
        ['pa-heart', 'Heart', 'Body', 'cardiology'],
        ['pa-heart-crack', 'Heart crack', 'Body', ''],
        ['pa-smile', 'Smile', 'Body', ''],
        ['pa-biceps-flexed', 'Physio / strength', 'Body', 'physio physiotherapy'],
        ['pa-person-standing', 'Person', 'Body', ''],
        ['pa-accessibility', 'Accessibility', 'Body', ''],
        ['pa-ribbon', 'Awareness ribbon', 'Body', ''],
        ['pa-apple', 'Apple', 'Wellness', 'dietitian nutrition'],
        ['pa-salad', 'Salad', 'Wellness', 'dietitian nutrition'],
        ['pa-dumbbell', 'Dumbbell', 'Wellness', ''],
        ['pa-bike', 'Bike', 'Wellness', ''],
        ['pa-leaf', 'Leaf', 'Wellness', ''],
        ['pa-flower-2', 'Flower', 'Wellness', ''],
        ['pa-sun', 'Sun', 'Wellness', ''],
        ['pa-moon', 'Moon', 'Wellness', ''],
        ['pa-sparkles', 'Sparkles', 'Wellness', ''],
        ['pa-cigarette-off', 'Quit smoking', 'Wellness', ''],
        ['pa-wine-off', 'No alcohol', 'Wellness', ''],
        ['pa-milk', 'Milk', 'Wellness', ''],
        ['pa-soap-dispenser-droplet', 'Hygiene', 'Wellness', ''],
        ['pa-spray-can', 'Spray', 'Wellness', ''],
        ['pa-scale', 'Scale', 'Wellness', ''],
        ['pa-waves', 'Waves', 'Wellness', ''],
        ['pa-snowflake', 'Snowflake', 'Wellness', ''],
        ['pa-flame', 'Flame', 'Wellness', ''],
        ['pa-hand-heart', 'Care', 'People & support', 'allied care'],
        ['pa-hand-helping', 'Helping hand', 'People & support', ''],
        ['pa-heart-handshake', 'Support', 'People & support', ''],
        ['pa-users-round', 'Family / group', 'People & support', ''],
        ['pa-user-round-plus', 'New patient', 'People & support', ''],
        ['pa-user-round-check', 'Verified person', 'People & support', ''],
        ['pa-message-circle-heart', 'Counselling', 'People & support', ''],
        ['pa-messages-square', 'Chat', 'People & support', ''],
        ['pa-phone-call', 'Phone call', 'People & support', ''],
        ['pa-video', 'Video consult', 'People & support', 'virtual telehealth'],
        ['pa-calendar-heart', 'Care plan', 'People & support', ''],
        ['pa-calendar-check', 'Booked', 'People & support', ''],
        ['pa-clock', 'Clock', 'People & support', ''],
        ['pa-map-pin', 'Location', 'People & support', ''],
        ['pa-shield-check', 'Verified', 'People & support', ''],
        ['pa-graduation-cap', 'Specialist', 'People & support', 'specialist'],
        ['pa-languages', 'Languages', 'People & support', ''],
        ['pa-car', 'Car', 'Places & transport', 'ride transport'],
        ['pa-bus', 'Bus', 'Places & transport', 'shuttle transport'],
        ['pa-van', 'Shuttle van', 'Places & transport', 'shuttle transport ride'],
        ['pa-truck', 'Truck', 'Places & transport', ''],
        ['pa-building-2', 'Clinic building', 'Places & transport', ''],
        ['pa-store', 'Store', 'Places & transport', ''],
        ['pa-school', 'School', 'Places & transport', ''],
        ['pa-house', 'House', 'Places & transport', ''],
        ['pa-map', 'Map', 'Places & transport', ''],
        ['pa-navigation', 'Navigation', 'Places & transport', ''],
        ['pa-plane', 'Plane', 'Places & transport', ''],
        ['pa-star', 'Star', 'General', ''],
        ['pa-award', 'Award', 'General', ''],
        ['pa-gift', 'Gift', 'General', ''],
        ['pa-tag', 'Tag', 'General', ''],
        ['pa-shopping-bag', 'Shopping bag', 'General', 'shop pharmacy'],
        ['pa-shopping-cart', 'Cart', 'General', ''],
        ['pa-package', 'Package', 'General', ''],
        ['pa-wallet', 'Wallet', 'General', ''],
        ['pa-credit-card', 'Card', 'General', ''],
        ['pa-receipt', 'Receipt', 'General', ''],
        ['pa-hand-coins', 'Payment', 'General', ''],
        ['pa-file-text', 'Document', 'General', ''],
        ['pa-book-open', 'Guide', 'General', ''],
        ['pa-newspaper', 'Newspaper', 'General', ''],
        ['pa-lightbulb', 'Lightbulb', 'General', ''],
        ['pa-puzzle', 'Puzzle', 'General', ''],
        ['pa-globe', 'Globe', 'General', ''],
        ['pa-zap', 'Zap', 'General', ''],
        ['pa-bell', 'Bell', 'General', ''],
        ['pa-info', 'Info', 'General', ''],
        ['pa-search', 'Search', 'General', ''],
        ['pa-circle-help', 'Help', 'General', ''],
        ['pa-cake', 'Cake', 'General', ''],
    ];

    /** @return list<array{name: string, label: string, group: string, keywords: string}> */
    public static function icons(): array
    {
        return array_map(fn (array $i) => ['name' => $i[0], 'label' => $i[1], 'group' => $i[2], 'keywords' => $i[3]], self::ICONS);
    }

    public static function has(?string $name): bool
    {
        return $name !== null && in_array($name, array_column(self::ICONS, 0), true);
    }

    /** Any icon name we can render: library icons plus Heroicons used by older entries. */
    public static function renderable(?string $name): bool
    {
        return self::has($name) || ($name !== null && str_starts_with($name, 'heroicon-'));
    }

    public static function svg(?string $name, string $fallback = 'pa-heart-pulse'): string
    {
        $name = self::renderable($name) ? $name : $fallback;
        try {
            return svg($name)->toHtml();
        } catch (\Throwable) {
            return svg($fallback)->toHtml();
        }
    }

    public static function isHex(?string $color): bool
    {
        return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', (string) $color);
    }

    /** CSS gradient for a disc: a custom colour wins over the tone. */
    public static function gradient(?string $tone, ?string $color = null): string
    {
        if (self::isHex($color)) {
            return 'linear-gradient(135deg,'.strtoupper($color).','.self::lighten($color, 0.32).')';
        }
        [, $from, $to] = self::TONES[$tone] ?? self::TONES['blue'];

        return "linear-gradient(135deg,{$from},{$to})";
    }

    public static function lighten(string $hex, float $amount): string
    {
        $hex = ltrim($hex, '#');
        $out = '#';
        foreach (str_split($hex, 2) as $c) {
            $v = hexdec($c);
            $out .= sprintf('%02X', (int) round($v + (255 - $v) * $amount));
        }

        return $out;
    }

    /** @return array<string, string> tone key => label, for selects */
    public static function toneOptions(): array
    {
        return array_map(fn ($t) => $t[0], self::TONES);
    }
}
