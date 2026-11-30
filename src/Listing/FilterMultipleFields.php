<?php

declare(strict_types=1);

/**
 * "Allow several options" switches for the property filter widget.
 *
 * Shared by every page builder integration (Elementor, WPBakery, Divi) so the
 * controls and the template agree on the same setting keys. Off by default:
 * the field picks a single term (one city, one neighborhood…) until the
 * editor turns multiple selection on.
 *
 * Operation, type and tag predate this list and keep their own controls in
 * each widget, with the defaults sites already rely on.
 */

namespace Homlity\PluginInmobiliario\Listing;

if (!defined('ABSPATH')) {
    exit;
}

final class FilterMultipleFields
{
    /**
     * Setting key => label shown in the builder and the visibility switcher
     * the control depends on.
     *
     * @return array<string, array{label: string, toggle: string}>
     */
    public static function definitions(): array
    {
        return [
            'multiple_category' => [
                'label' => __('Categoría múltiple', 'homlity-real-estate'),
                'toggle' => 'show_category',
            ],
            'multiple_country' => [
                'label' => __('País múltiple', 'homlity-real-estate'),
                'toggle' => 'show_country',
            ],
            'multiple_state' => [
                'label' => __('Departamento / Provincia múltiple', 'homlity-real-estate'),
                'toggle' => 'show_state',
            ],
            'multiple_city' => [
                'label' => __('Ciudad múltiple', 'homlity-real-estate'),
                'toggle' => 'show_city',
            ],
            'multiple_locality' => [
                'label' => __('Localidad múltiple', 'homlity-real-estate'),
                'toggle' => 'show_locality',
            ],
            'multiple_neighborhood' => [
                'label' => __('Barrio múltiple', 'homlity-real-estate'),
                'toggle' => 'show_neighborhood',
            ],
            'multiple_nearby' => [
                'label' => __('Lugar cercano múltiple', 'homlity-real-estate'),
                'toggle' => 'show_nearby',
            ],
        ];
    }

    /**
     * Whether the widget lets the visitor pick several options in a field.
     *
     * @param array<string,mixed> $settings
     */
    public static function enabled(array $settings, string $key): bool
    {
        $value = $settings[$key] ?? '';

        return $value === 'yes' || $value === true || $value === 'on' || $value === '1' || $value === 1;
    }
}
