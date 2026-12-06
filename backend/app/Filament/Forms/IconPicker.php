<?php

namespace App\Filament\Forms;

use App\Support\Icons\IconLibrary;
use Closure;
use Filament\Forms\Components\Field;

/**
 * Pick an icon from the Prompt Aid library plus the disc colour (a tone, or a custom
 * colour), with a live preview of the round icon exactly as the website shows it.
 * The field's own state is the icon name; the tone and colour are sibling fields.
 *
 *   IconPicker::make('icon')->toneField('tone')->colorField('color')->previewLabelField('label')
 */
class IconPicker extends Field implements \Filament\Support\Components\Contracts\HasEmbeddedView
{
    protected string $toneField = 'tone';

    protected string $colorField = 'color';

    protected ?string $previewLabelField = null;

    protected string|Closure|null $previewFallback = null;

    public function toneField(string $name): static
    {
        $this->toneField = $name;

        return $this;
    }

    public function colorField(string $name): static
    {
        $this->colorField = $name;

        return $this;
    }

    public function previewLabelField(?string $name, string|Closure|null $fallback = null): static
    {
        $this->previewLabelField = $name;
        $this->previewFallback = $fallback;

        return $this;
    }

    public function sibling(string $name): string
    {
        $path = $this->getStatePath();

        return str_contains($path, '.') ? substr($path, 0, strrpos($path, '.') + 1).$name : $name;
    }

    public function toEmbeddedHtml(): string
    {
        $icons = array_map(function (array $i) {
            $i['svg'] = IconLibrary::svg($i['name']);

            return $i;
        }, IconLibrary::icons());

        $html = view('filament.forms.icon-picker', [
            'statePath' => $this->getStatePath(),
            'tonePath' => $this->sibling($this->toneField),
            'colorPath' => $this->sibling($this->colorField),
            'labelPath' => $this->previewLabelField ? $this->sibling($this->previewLabelField) : null,
            'labelFallback' => (string) ($this->evaluate($this->previewFallback) ?? ''),
            'icons' => $icons,
            'groups' => IconLibrary::GROUPS,
            'tones' => array_map(fn ($t) => ['label' => $t[0], 'grad' => "linear-gradient(135deg,{$t[1]},{$t[2]})"], IconLibrary::TONES),
            'disabled' => $this->isDisabled(),
            'id' => $this->getId(),
        ])->render();

        return $this->wrapEmbeddedHtml($html);
    }
}
