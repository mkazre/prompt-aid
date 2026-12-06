<?php

namespace App\Support;

use App\Support\Icons\IconLibrary;
use Illuminate\Support\Facades\Route;

/**
 * The care categories shown in the premium website (nav menu, home circles,
 * listing circles). Labels and descriptions come from Site content (care.tabs),
 * and each entry respects the feature switches.
 */
class SiteNav
{
    public const GRADIENTS = [
        'blue' => 'linear-gradient(135deg,#2563EB,#0EA5E9)',
        'red' => 'linear-gradient(135deg,#E0362F,#F43F5E)',
        'amber' => 'linear-gradient(135deg,#F59E0B,#FBBF24)',
        'teal' => 'linear-gradient(135deg,#0D9488,#2DD4BF)',
        'violet' => 'linear-gradient(135deg,#7C3AED,#A78BFA)',
        'navy' => 'linear-gradient(135deg,#0A1F4D,#2563EB)',
    ];

    /** Built-in categories: key => [route, default label, default description, default icon, default tone, active routes]. */
    private static function builtIns(): array
    {
        $tabs = (array) SiteContent::get('care.tabs', []);
        $t = fn (string $k, string $f, string $d) => (string) ($tabs[$k][$f] ?? '') ?: $d;

        return [
            'gp' => ['care.gp', $t('gp', 'label', 'General Practitioners'), $t('gp', 'description', 'Family doctors'), 'pa-stethoscope', 'red', ['care.gp']],
            'dentists' => ['care.dentists', $t('dentists', 'label', 'Dentists'), $t('dentists', 'description', 'Dentists near you'), 'pa-tooth', 'blue', ['care.dentists']],
            'specialists' => ['specialists.index', $t('specialists', 'label', 'Specialists'), $t('specialists', 'description', 'Medical specialists'), 'pa-graduation-cap', 'violet', ['specialists.index']],
            'virtual' => ['virtual-consult', (string) (SiteContent::get('care.virtual_heading') ?: 'Virtual consult'), (string) (SiteContent::get('care.virtual_description') ?: 'See a doctor by video'), 'pa-video', 'teal', ['virtual-consult']],
            'allied' => ['allied.index', $t('allied', 'label', 'Allied'), $t('allied', 'description', 'Allied health practitioners'), 'pa-hand-heart', 'amber', ['allied.*']],
            'radiology' => ['radiology.index', $t('radiology', 'label', 'Radiology'), $t('radiology', 'description', 'X-ray and scans'), 'pa-scan-line', 'navy', ['radiology.*']],
            'laboratories' => ['laboratories.index', $t('laboratories', 'label', 'Laboratories'), $t('laboratories', 'description', 'Blood tests and pathology'), 'pa-microscope', 'blue', ['laboratories.*', 'labs.*']],
            'clinics' => ['clinics.index', 'Clinics', 'Day hospitals and family practices', 'pa-hospital', 'teal', ['clinics.*']],
            'pharmacy' => ['pharmacies.index', 'Pharmacies', 'Order medicine for delivery', 'pa-pill', 'red', ['pharmacies.*']],
            'shuttle' => ['shuttle', 'Medical shuttle', 'A lift to and from your visit', 'pa-van', 'amber', ['shuttle']],
        ];
    }

    /** Built-in keys and their default labels, for the admin. @return array<string, string> */
    public static function builtInLabels(): array
    {
        return array_map(fn ($b) => $b[1], self::builtIns());
    }

    /** Admin rows (Staff → Site → Care categories), cached; null when the table is not there yet. */
    private static function rows(): ?array
    {
        return rescue(fn () => \Illuminate\Support\Facades\Cache::rememberForever(\App\Models\CareCategory::CACHE_KEY,
            fn () => \App\Models\CareCategory::query()->orderBy('sort')->orderBy('id')->get()->map->only(['id', 'key', 'label', 'description', 'url', 'icon', 'tone', 'color', 'image', 'is_visible', 'in_menu'])->all()
        ), null, false) ?: null;
    }

    /**
     * Care categories in display order, with visibility, feature switches and routes respected.
     *
     * @return list<array{key: string, label: string, desc: string, url: string, icon: string, grad: string, image: ?string, in_menu: bool, routes: list<string>}>
     */
    public static function care(): array
    {
        $built = self::builtIns();
        $rows = self::rows() ?? array_map(fn ($k) => ['key' => $k], array_keys($built));

        $out = [];
        foreach ($rows as $r) {
            if (array_key_exists('is_visible', $r) && ! $r['is_visible']) {
                continue;
            }
            $icon = $r['icon'] ?? null;
            $img = ! empty($r['image']) ? rescue(fn () => \Illuminate\Support\Facades\Storage::disk('public')->url($r['image']), null, false) : null;
            if (! empty($r['key'])) {
                if (! isset($built[$r['key']])) {
                    continue;
                }
                [$route, $label, $desc, $defIcon, $defTone, $routes] = $built[$r['key']];
                if (! Route::has($route) || ! Features::allowsLink($route)) {
                    continue;
                }
                $out[] = [
                    'key' => $r['key'], 'label' => (string) (($r['label'] ?? null) ?: $label), 'desc' => (string) (($r['description'] ?? null) ?: $desc),
                    'url' => route($route), 'icon' => IconLibrary::renderable($icon) ? $icon : $defIcon,
                    'grad' => IconLibrary::gradient(($r['tone'] ?? null) ?: $defTone, $r['color'] ?? null),
                    'image' => $img ?: SiteTheme::img('care-'.$r['key']), 'in_menu' => (bool) ($r['in_menu'] ?? true), 'routes' => $routes,
                ];
            } elseif (filled($r['label'] ?? null) && filled($r['url'] ?? null)) {
                $url = (string) $r['url'];
                $out[] = [
                    'key' => 'c'.$r['id'], 'label' => (string) $r['label'], 'desc' => (string) ($r['description'] ?? ''),
                    'url' => str_starts_with($url, '/') ? url($url) : $url, 'icon' => IconLibrary::renderable($icon) ? $icon : 'pa-heart-pulse',
                    'grad' => IconLibrary::gradient($r['tone'] ?? 'blue', $r['color'] ?? null),
                    'image' => $img, 'in_menu' => (bool) ($r['in_menu'] ?? true), 'routes' => [],
                ];
            }
        }

        return $out;
    }

    /** Header search targets: key => [label, url]. */
    public static function searchTargets(): array
    {
        $t = [
            'doctors' => ['Doctors', 'doctors.index'],
            'clinics' => ['Clinics', 'clinics.index'],
            'pharmacies' => ['Pharmacies', 'pharmacies.index'],
            'shop' => ['Medicine & products', 'shop.index'],
            'laboratories' => ['Laboratories', 'laboratories.index'],
            'radiology' => ['Radiology', 'radiology.index'],
            'allied' => ['Allied health', 'allied.index'],
        ];
        $out = [];
        foreach ($t as $k => [$label, $route]) {
            if (Route::has($route) && Features::allowsLink($route)) {
                $out[$k] = [$label, route($route)];
            }
        }

        return $out;
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim(preg_replace('/^(dr|prof)\.?\s+/i', '', $name))) ?: [];

        return mb_strtoupper(collect($parts)->filter()->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('')) ?: '•';
    }

    /** Stable gradient per name, so a provider keeps its colour. */
    public static function gradFor(string $name): string
    {
        $g = array_values(self::GRADIENTS);

        return $g[abs(crc32($name)) % count($g)];
    }
}
