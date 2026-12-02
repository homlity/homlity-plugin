<?php
/**
 * Indicativo de país global para los botones de WhatsApp y de llamada.
 */

namespace Homlity\PluginInmobiliario\Services;

if (!defined('ABSPATH')) {
    exit;
}

class PhoneNumberService
{
    public const SETTING_KEY = 'phone_country_code';

    /**
     * Indicativo configurado en los ajustes del plugin (solo dígitos, p. ej.
     * "57"). Vacío: los números se usan tal cual se guardaron.
     */
    public static function countryCode(): string
    {
        $settings = get_option(HOMLITY_PLUGIN_SETTINGS_OPTION, []);

        return is_array($settings)
            ? self::sanitizeCode((string) ($settings[self::SETTING_KEY] ?? ''))
            : '';
    }

    public static function sanitizeCode(string $code): string
    {
        return substr((string) preg_replace('/\D+/', '', $code), 0, 4);
    }

    /**
     * Número internacional, solo dígitos (formato de WhatsApp).
     *
     * - "+34 612…" o "0034 612…": ya es internacional, se respeta.
     * - "3001234567": número local, se le antepone el indicativo.
     * - "573001234567": ya empieza por el indicativo y es largo, no se duplica.
     * - "0300…": se quita el prefijo troncal nacional antes del indicativo.
     */
    public static function international(string $phone, ?string $countryCode = null): string
    {
        $phone = trim($phone);
        $digits = (string) preg_replace('/\D+/', '', $phone);
        if ($digits === '') {
            return '';
        }

        if (str_starts_with($phone, '+')) {
            return $digits;
        }
        if (str_starts_with($digits, '00')) {
            return (string) substr($digits, 2);
        }

        $code = $countryCode !== null ? self::sanitizeCode($countryCode) : self::countryCode();
        if ($code === '') {
            return $digits;
        }

        $local = ltrim($digits, '0');
        if ($local === '') {
            return $digits;
        }

        if (str_starts_with($local, $code) && strlen($local) >= strlen($code) + 8) {
            return $local;
        }

        return $code . $local;
    }

    /**
     * Enlace de llamada. Con indicativo configurado sale siempre en formato
     * internacional ("tel:+57…"); sin él, se conserva el número como venga
     * (con su "+" si lo tenía) quitando espacios y signos que rompen el marcado.
     * Devuelve '' si no hay número.
     */
    public static function telUri(string $phone, ?string $countryCode = null): string
    {
        $code = $countryCode !== null ? self::sanitizeCode($countryCode) : self::countryCode();
        $trimmed = trim($phone);
        $hasPlus = str_starts_with($trimmed, '+') || str_starts_with((string) preg_replace('/\D+/', '', $trimmed), '00');

        if ($code !== '' || $hasPlus) {
            $digits = self::international($trimmed, $code);

            return $digits !== '' ? 'tel:+' . $digits : '';
        }

        $digits = (string) preg_replace('/\D+/', '', $trimmed);

        return $digits !== '' ? 'tel:' . $digits : '';
    }
}
