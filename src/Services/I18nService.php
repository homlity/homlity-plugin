<?php
/**
 * Handles translations and multi-language helpers.
 */

namespace Homlity\PluginInmobiliario\Services;

use Homlity\PluginInmobiliario\Core\Contracts\ServiceInterface;

if (!defined('ABSPATH')) {
    exit;
}

class I18nService implements ServiceInterface
{
    public function register(): void
    {
        add_action('init', [$this, 'registerTranslatableStrings'], 12);

        // Elementor widgets can contain text entered by the site owner (for
        // example button labels and placeholders). Those values are not
        // gettext strings, so TranslatePress cannot translate them until the
        // widget has rendered its HTML.
        add_filter('elementor/widget/render_content', [$this, 'translateElementorWidgetContent'], 20, 2);
    }

    public function registerTranslatableStrings(): void
    {
        $strings = [
            'property' => __('Propiedad', 'homlity-real-estate'),
            'properties' => __('Propiedades', 'homlity-real-estate'),
            'base_currency' => __('Moneda base', 'homlity-real-estate'),
            'price_label' => __('Precio', 'homlity-real-estate'),
        ];

        foreach ($strings as $key => $string) {
            if (function_exists('pll_register_string')) {
                pll_register_string($key, $string, 'homlity-real-estate');
            }
            if (function_exists('icl_register_string')) {
                icl_register_string('homlity-real-estate', $key, $string);
            }
        }
    }

    /**
     * Translate arbitrary frontend content when TranslatePress is active.
     *
     * The third argument is deliberately false. The returned markup is still
     * allowed to be processed by TranslatePress' normal frontend translator,
     * and wrapping the complete widget in data-no-translation would prevent
     * translating strings inserted later by a widget script.
     */
    public static function translateFrontendContent(string $content): string
    {
        if ($content === '' || !function_exists('trp_translate')) {
            return $content;
        }

        $translated = trp_translate($content, null, false);

        return is_string($translated) ? $translated : $content;
    }

    /**
     * Translate string values nested in configuration passed to JavaScript.
     * Keys and non-text values are kept unchanged.
     */
    public static function translateValue(mixed $value): mixed
    {
        if (is_string($value)) {
            return self::translateFrontendContent($value);
        }

        if (!is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            $value[$key] = self::translateValue($item);
        }

        return $value;
    }

    /**
     * Translate the final HTML of Homlity Elementor widgets.
     *
     * Elementor also calls this filter in its editor/preview requests. Those
     * requests must remain in the editor language so the builder controls are
     * not modified while editing a template.
     *
     * @param string $content Rendered widget HTML.
     * @param mixed  $widget  Elementor widget instance.
     */
    public function translateElementorWidgetContent(string $content, $widget): string
    {
        if (is_admin() || !is_object($widget) || !method_exists($widget, 'get_name')) {
            return $content;
        }

        $name = (string) $widget->get_name();
        if ($name === '' || (strpos($name, 'property_') !== 0 && $name !== 'simulator')) {
            return $content;
        }

        return self::translateFrontendContent($content);
    }
}
