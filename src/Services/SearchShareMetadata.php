<?php
// phpcs:disable WordPress.Security.NonceVerification.Recommended
/**
 * Lo que se ve al compartir un enlace de búsqueda de inmuebles.
 *
 * Al compartir /inmuebles/?tipo=casa&ciudad=medellin, WhatsApp y las redes
 * leen las etiquetas Open Graph de la página. Sin este servicio salían las de
 * la página genérica: Rank Math toma la imagen del primer <img> guardado en el
 * contenido (inmuebles que estaban en el listado el día que se guardó la
 * página en Elementor) y como og:url la canónica sin filtros. El resultado era
 * una previsualización con inmuebles que no cumplen el filtro.
 *
 * Aquí se arma título, descripción, URL e imagen con la misma búsqueda que
 * hace el listado: la imagen es la del primer resultado real.
 */

namespace Homlity\PluginInmobiliario\Services;

if (!defined('ABSPATH')) {
    exit;
}

final class SearchShareMetadata
{
    /** Parámetros de la URL que cambian el resultado de la búsqueda. */
    public const FILTER_KEYS = [
        'q', 's',
        'categoria', 'property_category',
        'gestion', 'property_operation',
        'tipo', 'property_type',
        'etiquetas', 'property_tag',
        'caracteristica', 'property_feature',
        'pais', 'property_country',
        'departamento', 'property_state',
        'ciudad', 'property_city',
        'localidades', 'property_locality',
        'barrios', 'property_neighborhood',
        'cercanias', 'property_nearby',
        'precio_min', 'price_min',
        'precio_max', 'price_max',
        'alcobas', 'bedrooms',
        'banos', 'bathrooms',
        'garajes', 'parking',
        'area_min', 'area_max',
    ];

    /** Rutas amigables: /inmuebles/gestion/venta/tipo/casa/... */
    private const SEO_QUERY_VARS = ['gestion', 'tipo', 'ciudad', 'barrios'];

    /** @var callable|null fn(): array  Parámetros de búsqueda de la petición. */
    private $paramsResolver;

    /** @var callable|null fn(array $args): array{0:int,1:int}  [primer id, total]. */
    private $resultResolver;

    /** @var array{params:array,post_id:int,total:int}|null */
    private ?array $resolved = null;

    public function __construct(?callable $paramsResolver = null, ?callable $resultResolver = null)
    {
        $this->paramsResolver = $paramsResolver;
        $this->resultResolver = $resultResolver;
    }

    /**
     * Página que muestra resultados de búsqueda de inmuebles: el archivo
     * (/inmuebles/ y sus rutas amigables), la página de archivo configurada o
     * cualquier otra página a la que el filtro envíe sus parámetros.
     */
    public function isSearchRequest(): bool
    {
        if (is_admin() || is_singular(PropertyPostType::POST_TYPE)) {
            return false;
        }
        if (!empty($GLOBALS['homlity_property_recovery_context'])) {
            return false;
        }
        if (is_post_type_archive(PropertyPostType::POST_TYPE)
            || (string) get_query_var('homlity_property_archive', '') === '1') {
            return true;
        }
        $archivePageId = (int) get_option('homlity_plugin_archive_page_id', 0);
        if ($archivePageId > 0 && is_page($archivePageId)) {
            return true;
        }

        return is_singular() && $this->hasFilters();
    }

    public function hasFilters(): bool
    {
        foreach (self::FILTER_KEYS as $key) {
            if ($this->requestValue($key) !== null) {
                return true;
            }
        }
        foreach (self::SEO_QUERY_VARS as $var) {
            if ((string) get_query_var($var, '') !== '') {
                return true;
            }
        }

        return false;
    }

    /** Foto del primer inmueble que devuelve la búsqueda; vacío si no hay. */
    public function imageUrl(): string
    {
        $postId = $this->resolve()['post_id'];

        return $postId > 0 ? SeoService::propertyImageUrl($postId) : '';
    }

    public function total(): int
    {
        return $this->resolve()['total'];
    }

    /** Ej.: «Casa, Apartamento en Venta en Medellín · desde 3 alcobas | Mi Inmobiliaria». */
    public function title(): string
    {
        $params = $this->resolve()['params'];

        $what = $this->names($params, ['type', 'category']);
        $title = $what !== [] ? implode(', ', $what) : __('Inmuebles', 'homlity-real-estate');

        $operations = $this->names($params, ['operation']);
        if ($operations !== []) {
            $title .= ' ' . __('en', 'homlity-real-estate') . ' ' . implode(', ', $operations);
        }

        $places = $this->names($params, ['neighborhood', 'locality', 'city', 'state', 'country']);
        if ($places !== []) {
            $title .= ' ' . __('en', 'homlity-real-estate') . ' ' . implode(', ', $places);
        }

        $search = trim((string) ($params['search'] ?? ''));
        if ($search !== '') {
            $title .= ' · «' . $search . '»';
        }

        $rooms = $this->roomDetails($params);
        if ($rooms !== []) {
            $title .= ' · ' . implode(', ', $rooms);
        }

        return $title . ' | ' . get_bloginfo('name');
    }

    /** Ej.: «24 inmuebles encontrados en Mi Inmobiliaria. Precio entre $100.000.000 y $300.000.000.» */
    public function description(): string
    {
        $params = $this->resolve()['params'];
        $total = $this->total();
        $site = get_bloginfo('name');

        if ($total <= 0) {
            $text = sprintf(__('Búsqueda de inmuebles en %s.', 'homlity-real-estate'), $site);
        } else {
            $text = sprintf(
                /* translators: 1: number of properties, 2: site name */
                _n('%1$s inmueble encontrado en %2$s.', '%1$s inmuebles encontrados en %2$s.', $total, 'homlity-real-estate'),
                number_format_i18n($total),
                $site
            );
        }

        $details = array_merge($this->roomDetails($params), $this->rangeDetails($params));
        if ($details !== []) {
            $text .= ' ' . ucfirst(implode(', ', $details)) . '.';
        }

        return $text;
    }

    /**
     * URL que se está compartiendo, con sus filtros. Solo se conservan los
     * parámetros de búsqueda: nada de utm_, fbclid ni paginación.
     */
    public function url(): string
    {
        $requestUri = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        $path = (string) wp_parse_url($requestUri, PHP_URL_PATH);
        $url = home_url($path !== '' ? $path : '/');

        $args = [];
        foreach (self::FILTER_KEYS as $key) {
            $value = $this->requestValue($key);
            if ($value !== null) {
                $args[$key] = $value;
            }
        }
        if (isset($_GET['orden']) && is_scalar($_GET['orden']) && $_GET['orden'] !== '') {
            $args['orden'] = sanitize_key(wp_unslash((string) $_GET['orden']));
        }

        if ($args === []) {
            return $url;
        }
        // Los valores múltiples salen como tipo[]=a&tipo[]=b, igual que el formulario.
        $query = (string) preg_replace('/%5B\d+%5D=/', '%5B%5D=', http_build_query($args, '', '&', PHP_QUERY_RFC3986));

        return $url . (str_contains($url, '?') ? '&' : '?') . $query;
    }

    /**
     * @return string|array<int,string>|null
     */
    private function requestValue(string $key)
    {
        if (!isset($_GET[$key])) {
            return null;
        }
        $raw = wp_unslash($_GET[$key]);
        if (is_array($raw)) {
            $values = array_values(array_filter(array_map(
                static fn ($item): string => is_scalar($item) ? sanitize_text_field((string) $item) : '',
                $raw
            ), static fn (string $item): bool => $item !== ''));

            return $values !== [] ? $values : null;
        }
        $value = is_scalar($raw) ? sanitize_text_field((string) $raw) : '';

        return $value !== '' ? $value : null;
    }

    /**
     * @return array{params:array,post_id:int,total:int}
     */
    private function resolve(): array
    {
        if ($this->resolved !== null) {
            return $this->resolved;
        }

        $search = null;
        if ($this->paramsResolver !== null) {
            $params = (array) ($this->paramsResolver)();
        } else {
            $search = new PropertySearchService();
            $params = $search->currentQueryParams();
        }

        $params['page'] = 1;
        $params['per_page'] = 1;
        if (isset($_GET['orden']) && is_scalar($_GET['orden'])) {
            $order = sanitize_key(wp_unslash((string) $_GET['orden']));
            if (in_array($order, ['date', 'price_asc', 'price_desc', 'title'], true)) {
                $params['orderby'] = $order;
            }
        }

        if ($this->resultResolver !== null) {
            [$postId, $total] = ($this->resultResolver)($params);
        } else {
            $search = $search ?? new PropertySearchService();
            $args = $search->buildQueryArgs($params);
            $args['ignore_sticky_posts'] = true;
            $query = new \WP_Query($args);
            $first = $query->posts[0] ?? null;
            $postId = $first instanceof \WP_Post ? (int) $first->ID : (int) $first;
            $total = (int) $query->found_posts;
        }

        return $this->resolved = [
            'params' => $params,
            'post_id' => max(0, (int) $postId),
            'total' => max(0, (int) $total),
        ];
    }

    /**
     * Nombres de los términos (o localidades) elegidos en los parámetros dados.
     *
     * @param array<string,mixed> $params
     * @param string[] $keys
     * @return string[]
     */
    private function names(array $params, array $keys): array
    {
        $taxonomies = [
            'category' => PropertyTaxonomies::TAXONOMY_CATEGORY,
            'operation' => PropertyTaxonomies::TAXONOMY_OPERATION,
            'type' => PropertyTaxonomies::TAXONOMY_TYPE,
            'country' => PropertyTaxonomies::TAXONOMY_COUNTRY,
            'state' => PropertyTaxonomies::TAXONOMY_STATE,
            'city' => PropertyTaxonomies::TAXONOMY_CITY,
            'neighborhood' => PropertyTaxonomies::TAXONOMY_NEIGHBORHOOD,
        ];

        $names = [];
        foreach ($keys as $key) {
            $ids = array_filter(array_map('absint', (array) ($params[$key] ?? [])));
            foreach ($ids as $id) {
                $name = '';
                if ($key === 'locality') {
                    $name = (string) get_the_title($id);
                } elseif (isset($taxonomies[$key])) {
                    $term = get_term($id, $taxonomies[$key]);
                    $name = $term instanceof \WP_Term ? (string) $term->name : '';
                }
                $name = trim(wp_strip_all_tags(html_entity_decode($name, ENT_QUOTES, 'UTF-8')));
                if ($name !== '') {
                    $names[] = $name;
                }
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @param array<string,mixed> $params
     * @return string[]
     */
    private function roomDetails(array $params): array
    {
        $details = [];
        foreach ([
            'bedrooms' => __('desde %s alcobas', 'homlity-real-estate'),
            'bathrooms' => __('desde %s baños', 'homlity-real-estate'),
            'parking' => __('desde %s garajes', 'homlity-real-estate'),
        ] as $key => $format) {
            $value = absint($params[$key] ?? 0);
            if ($value > 0) {
                $details[] = sprintf($format, number_format_i18n($value));
            }
        }

        return $details;
    }

    /**
     * @param array<string,mixed> $params
     * @return string[]
     */
    private function rangeDetails(array $params): array
    {
        $details = [];
        $price = $this->range(absint($params['price_min'] ?? 0), absint($params['price_max'] ?? 0), '$', '');
        if ($price !== '') {
            $details[] = sprintf(__('precio %s', 'homlity-real-estate'), $price);
        }
        $area = $this->range(absint($params['area_min'] ?? 0), absint($params['area_max'] ?? 0), '', ' m²');
        if ($area !== '') {
            $details[] = sprintf(__('área %s', 'homlity-real-estate'), $area);
        }

        return $details;
    }

    private function range(int $min, int $max, string $prefix, string $suffix): string
    {
        $format = static fn (int $value): string => $prefix . number_format_i18n($value) . $suffix;
        if ($min > 0 && $max > 0) {
            return sprintf(__('entre %1$s y %2$s', 'homlity-real-estate'), $format($min), $format($max));
        }
        if ($min > 0) {
            return sprintf(__('desde %s', 'homlity-real-estate'), $format($min));
        }
        if ($max > 0) {
            return sprintf(__('hasta %s', 'homlity-real-estate'), $format($max));
        }

        return '';
    }
}
