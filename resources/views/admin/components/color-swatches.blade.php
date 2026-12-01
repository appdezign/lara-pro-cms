@php
    $fieldWrapperView = $getFieldWrapperView();
    $hasInlineLabel = $hasInlineLabel();
    $isDisabled = $isDisabled();
    $isRequired = $isRequired();
    $statePath = $getStatePath();
    $swatches = $getSwatches();
    $offPalette = $getOffPaletteValue();
@endphp

<x-dynamic-component
    :component="$fieldWrapperView"
    :field="$field"
    :has-inline-label="$hasInlineLabel"
    class="fi-fo-color-swatches-wrp"
>
    <div
        x-data="{
            state: $wire.$entangle('{{ $statePath }}'),
            isActive(color) {
                return (this.state ?? '').toString().toLowerCase() === (color ?? '').toString().toLowerCase()
            },
        }"
        {{ $getExtraAttributeBag()->class(['fi-fo-color-swatches']) }}
        style="display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center;"
        id="{{ $getId() }}"
        role="radiogroup"
    >
        @foreach ($swatches as $swatch)
            <button
                type="button"
                role="radio"
                title="{{ $swatch }}"
                aria-label="{{ $swatch }}"
                x-bind:aria-checked="isActive(@js($swatch)) ? 'true' : 'false'"
                @if ($isDisabled) disabled @else x-on:click="state = @js($swatch)" @endif
                {{-- object syntax: Alpine merges it into the style attribute (a string would replace it) --}}
                x-bind:style="isActive(@js($swatch))
                    ? { outline: '3px solid var(--primary-600, #2563eb)', outlineOffset: '2px' }
                    : { outline: '1px solid rgba(0, 0, 0, 0.15)', outlineOffset: '0px' }"
                style="width: 2.5rem; height: 2.5rem; border-radius: 0.375rem; background-color: {{ $swatch }}; cursor: {{ $isDisabled ? 'not-allowed' : 'pointer' }};"
            ></button>
        @endforeach

        @if ($offPalette !== null)
            {{-- a stored colour the palette lacks: shown, and kept until another one is chosen --}}
            <button
                type="button"
                role="radio"
                title="{{ $offPalette }} ({{ _q('lara-admin::default.colorswatches.off_palette') }})"
                aria-label="{{ $offPalette }}"
                x-bind:aria-checked="isActive(@js($offPalette)) ? 'true' : 'false'"
                @if ($isDisabled) disabled @else x-on:click="state = @js($offPalette)" @endif
                x-bind:style="isActive(@js($offPalette))
                    ? { outline: '3px solid var(--primary-600, #2563eb)', outlineOffset: '2px' }
                    : { outline: '1px dashed rgba(0, 0, 0, 0.4)', outlineOffset: '0px' }"
                style="width: 2.5rem; height: 2.5rem; border-radius: 0.375rem; background-color: {{ $offPalette }}; background-image: repeating-linear-gradient(45deg, transparent 0 6px, rgba(0, 0, 0, 0.08) 6px 8px);"
            ></button>
        @endif

        @if (! $isRequired && ! $isDisabled)
            <button
                type="button"
                title="{{ _q('lara-admin::default.colorswatches.none') }}"
                aria-label="{{ _q('lara-admin::default.colorswatches.none') }}"
                x-on:click="state = null"
                x-show="state"
                style="width: 1.75rem; height: 1.75rem; font-size: 1rem; line-height: 1; opacity: 0.6;"
            >&#10005;</button>
        @endif

        <span
            x-show="state"
            x-text="state"
            style="font-size: 0.875rem; font-family: ui-monospace, monospace; opacity: 0.7;"
        ></span>
    </div>
</x-dynamic-component>
