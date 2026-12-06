<?php

namespace App\Support;

use Filament\Panel;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;

/**
 * The look shared by the staff, vendor and partner panels. 'premium' is the current design;
 * 'classic' is the earlier flat, square one (config app.admin_theme / PA_ADMIN_THEME).
 */
class PanelTheme
{
    public const VERSION = '3';

    public static function premium(): bool
    {
        return config('app.admin_theme', 'premium') !== 'classic';
    }

    public static function apply(Panel $panel): Panel
    {
        $css = fn (string $file) => fn (): string => '<link rel="stylesheet" href="'.asset('assets/css/'.$file).'?v='.self::VERSION.'">';
        $panel->renderHook(PanelsRenderHook::HEAD_END, $css('admin-components.css'));

        if (! self::premium()) {
            return $panel
                ->renderHook(PanelsRenderHook::HEAD_END, $css('filament-theme.css'))
                ->colors([
                    'primary' => Color::hex('#D0211C'), 'secondary' => Color::hex('#101012'), 'info' => Color::hex('#1F4E7A'), 'success' => Color::hex('#1F7A4C'),
                    'warning' => Color::hex('#F2C200'), 'danger' => Color::hex('#C8102E'), 'gray' => Color::hex('#6E6A62'),
                ])
                ->font('Lato');
        }

        return $panel
            ->renderHook(PanelsRenderHook::HEAD_END, $css('admin-premium.css'))
            // The website look (same font, colours, pill buttons and gradients as the public site).
            ->renderHook(PanelsRenderHook::HEAD_END, $css('admin-site.css'))
            ->colors([
                'primary' => Color::hex('#D0211C'),
                'secondary' => Color::Slate,
                'info' => Color::Blue,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'danger' => Color::Rose,
                'gray' => Color::Slate,
            ])
            ->font('Plus Jakarta Sans')
            // Pages use the full width of the screen (no empty margins on large monitors).
            ->maxContentWidth(\Filament\Support\Enums\Width::Full)
            ->brandLogoHeight('2.1rem')
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('17rem');
    }
}
