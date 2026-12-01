<?php

namespace Lara\Admin\Components;

use Closure;
use Filament\Forms\Components\Field;

/**
 * A choice from a fixed palette, shown as clickable colour swatches (custom field type
 * colorswatches; nsd: the brand colours of a background). Stores the hex value. A stored
 * value that is not in the palette is shown as an extra swatch, so it stays visible and is
 * kept on save until another colour is chosen.
 */
class ColorSwatches extends Field
{
    protected string $view = 'lara-admin::components.color-swatches';

    /** @var array<int, string>|Closure */
    protected array|Closure $swatches = [];

    /**
     * @param  array<int, string>|Closure  $swatches  hex values (#RRGGBB)
     */
    public function swatches(array|Closure $swatches): static
    {
        $this->swatches = $swatches;

        return $this;
    }

    /**
     * @return array<int, string>
     */
    public function getSwatches(): array
    {
        return array_values(array_filter(
            array_map(fn ($swatch): string => trim((string) $swatch), (array) $this->evaluate($this->swatches)),
            fn (string $swatch): bool => $swatch !== ''
        ));
    }

    /**
     * The stored value when the palette lacks it (compared case-insensitively), or null.
     */
    public function getOffPaletteValue(): ?string
    {
        $state = trim((string) $this->getState());

        if ($state === '') {
            return null;
        }

        $palette = array_map('strtolower', $this->getSwatches());

        return in_array(strtolower($state), $palette, true) ? null : $state;
    }
}
