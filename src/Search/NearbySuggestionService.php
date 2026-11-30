<?php

declare(strict_types=1);

namespace Homlity\PluginInmobiliario\Search;

use Homlity\Developer\Support\Hooks;
use Homlity\PluginInmobiliario\Services\LocalityPostType;
use Homlity\PluginInmobiliario\Services\PropertySearchService;
use Homlity\PluginInmobiliario\Services\PropertyTaxonomies;
use Homlity\PluginInmobiliario\Services\SearchLocationDefaults;
use Homlity\PluginInmobiliario\Services\SeoGeoSettingsService;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Finds useful, visible properties when the exact search has no matches.
 *
 * The service deliberately runs only after the primary query is empty. This
 * keeps the normal listing path at zero additional queries.
 *
 * @since 3.0.0
 */
final class NearbySuggestionService
{
    private PropertySearchService $search;

    public function __construct(?PropertySearchService $search = null)
    {
        $this->search = $search ?? new PropertySearchService();
    }

    /**
     * @return array{query:\WP_Query,level:string,anchor:array{lat:float,lng:float,label:string,source:string}|null,radius_km:float|null,distances:array<int,float>,relaxed:list<string>,notice:string}|null
     * @since 3.0.0
     */
    public function suggest(array $params, \WP_Query $primary): ?array
    {
        if ((int) $primary->found_posts > 0 || max(1, (int) ($params['page'] ?? 1)) > 1) {
            return null;
        }
        if (($params['query_mode'] ?? '') === 'related_current') {
            return null;
        }

        $enabled = !array_key_exists('nearby_suggestions', $params) || (bool) $params['nearby_suggestions'];
        $enabled = (bool) apply_filters(Hooks::FILTER_NEARBY_SUGGESTIONS_ENABLED, $enabled, $params);
        if (!$enabled) {
            return null;
        }

        $target = min(24, max(1, (int) ($params['per_page'] ?? 12)));
        $radii = $this->radii($params);
        $anchor = apply_filters(Hooks::FILTER_NEARBY_ANCHOR, $this->resolveAnchor($params), $params);
        $used = [];
        $distances = [];
        $radius = null;
        $relaxed = [];
        $level = 'nearby';
        $ids = [];

        if ($anchor !== null) {
            foreach ($radii as $candidateRadius) {
                $found = $this->queryNearby($params, $anchor, $candidateRadius, $used, $target - count($ids));
                $this->merge($found, $ids, $used, $distances);
                if (count($ids) >= $target) {
                    $radius = $candidateRadius;
                    break;
                }
            }

            if (count($ids) < $target) {
                $level = 'nearby_relaxed';
                foreach ($this->relaxations($params) as $relaxation) {
                    $relaxed[] = $relaxation['label'];
                    foreach ($radii as $candidateRadius) {
                        $found = $this->queryNearby($relaxation['params'], $anchor, $candidateRadius, $used, $target - count($ids));
                        $this->merge($found, $ids, $used, $distances);
                        if (count($ids) >= $target) {
                            $radius = $candidateRadius;
                            break 2;
                        }
                    }
                }
            }
        }

        if (count($ids) < $target) {
            $level = 'same_area';
            $found = $this->queryArea($params, $used, $target - count($ids));
            $this->merge($found, $ids, $used, $distances);
        }

        if (count($ids) < $target) {
            $level = 'latest';
            $latestParams = $params;
            $latestParams['orderby'] = 'date';
            $latestParams['featured'] = true;
            $found = $this->queryLatest($latestParams, $used, $target - count($ids));
            $this->merge($found, $ids, $used, $distances);
            if (count($ids) < $target) {
                $latestParams['featured'] = false;
                unset($latestParams['operation'], $latestParams['preset_operation']);
                $found = $this->queryLatest($latestParams, $used, $target - count($ids));
                $this->merge($found, $ids, $used, $distances);
                if (!in_array(__('gestión', 'homlity-real-estate'), $relaxed, true)) {
                    $relaxed[] = __('gestión', 'homlity-real-estate');
                }
            }
        }

        if ($ids === []) {
            return null;
        }

        $args = $this->search->buildQueryArgs([
            'per_page' => count($ids),
            'page' => 1,
            'post__in' => $ids,
            'orderby' => 'date',
        ]);
        $args['post__in'] = $ids;
        $args['orderby'] = 'post__in';
        $args['posts_per_page'] = count($ids);
        $args['paged'] = 1;
        $args['no_found_rows'] = true;
        $query = new \WP_Query($args);
        $query->found_posts = count($ids);
        $query->max_num_pages = 1;

        $label = $anchor['label'] ?? $this->locationLabel($params);
        $notice = $level === 'latest'
            ? __('No encontramos coincidencias. Estos son los inmuebles más recientes.', 'homlity-real-estate')
            : sprintf(__('No encontramos inmuebles en %1$s. Te mostramos opciones cercanas.', 'homlity-real-estate'), $label ?: __('la zona buscada', 'homlity-real-estate'));
        if (!empty($params['nearby_notice'])) {
            $notice = str_replace(['{lugar}', '{radio}'], [$label ?: __('la zona buscada', 'homlity-real-estate'), (string) ($radius ?? '')], (string) $params['nearby_notice']);
        }

        do_action(Hooks::ACTION_NEARBY_SUGGESTIONS_SHOWN, $level, $params, $ids);
        return compact('query', 'level', 'anchor', 'radius', 'distances', 'relaxed', 'notice');
    }

    /** @return list<float> */
    private function radii(array $params): array
    {
        $raw = $params['nearby_radii_km'] ?? [1, 2, 5, 10, 20];
        if (is_string($raw)) {
            $raw = preg_split('/[,;\s]+/', $raw) ?: [];
        }
        $radii = array_values(array_unique(array_filter(array_map('floatval', (array) $raw), static fn(float $v): bool => $v > 0)));
        sort($radii, SORT_NUMERIC);
        $radii = $radii ?: [1.0, 2.0, 5.0, 10.0, 20.0];
        return array_values(array_map('floatval', apply_filters(Hooks::FILTER_NEARBY_RADII, $radii, $params)));
    }

    /** @return array{lat:float,lng:float,label:string,source:string}|null */
    private function resolveAnchor(array $params): ?array
    {
        $neighborhoodIds = $this->termIds($params, 'neighborhood');
        if ($neighborhoodIds === [] && !empty($params['locality'])) {
            foreach (LocalityPostType::resolvePublishedIds($params['locality']) as $localityId) {
                $neighborhoodIds = array_merge($neighborhoodIds, LocalityPostType::neighborhoodIds($localityId));
            }
        }
        if ($neighborhoodIds !== []) {
            $anchor = $this->termsAnchor($neighborhoodIds, PropertyTaxonomies::TAXONOMY_NEIGHBORHOOD, 'neighborhood');
            if ($anchor !== null) return $anchor;
        }

        $cityIds = $this->termIds($params, 'city');
        if ($cityIds === [] && $neighborhoodIds !== []) {
            foreach ($neighborhoodIds as $id) {
                $parent = absint(get_term_meta($id, '_parent_city', true));
                if ($parent) $cityIds[] = $parent;
            }
        }
        if ($cityIds !== []) {
            $anchor = $this->termsAnchor(array_values(array_unique($cityIds)), PropertyTaxonomies::TAXONOMY_CITY, 'city');
            if ($anchor !== null) return $anchor;
        }

        foreach (SearchLocationDefaults::slugs() as $level => $slug) {
            $constant = 'Homlity\\PluginInmobiliario\\Services\\PropertyTaxonomies::TAXONOMY_' . strtoupper($level);
            $taxonomy = defined($constant) ? constant($constant) : '';
            if ($taxonomy === '') continue;
            $term = get_term_by('slug', (string) $slug, $taxonomy);
            if ($term instanceof \WP_Term) {
                $anchor = $this->termsAnchor([(int) $term->term_id], $taxonomy, $level);
                if ($anchor !== null) return $anchor;
            }
        }

        $lat = (float) SeoGeoSettingsService::get('geo_latitude', 0);
        $lng = (float) SeoGeoSettingsService::get('geo_longitude', 0);
        return $this->validCoordinate($lat, $lng) ? ['lat' => $lat, 'lng' => $lng, 'label' => __('la ubicación de la agencia', 'homlity-real-estate'), 'source' => 'agency'] : null;
    }

    /** @return list<int> */
    private function termIds(array $params, string $key): array
    {
        $raw = !empty($params['preset_' . $key]) ? $params['preset_' . $key] : ($params[$key] ?? []);
        return array_values(array_filter(array_map('absint', is_array($raw) ? $raw : [$raw])));
    }

    /** @return array{lat:float,lng:float,label:string,source:string}|null */
    private function termsAnchor(array $ids, string $taxonomy, string $source): ?array
    {
        $points = [];
        $labels = [];
        foreach ($ids as $id) {
            $term = get_term($id, $taxonomy);
            if (!$term instanceof \WP_Term) continue;
            $labels[] = (string) $term->name;
            $lat = (float) get_term_meta($id, '_homlity_latitude', true);
            $lng = (float) get_term_meta($id, '_homlity_longitude', true);
            if ($this->validCoordinate($lat, $lng)) $points[] = [$lat, $lng];
        }
        if ($points === []) {
            foreach ($ids as $id) {
                $args = ['post_type' => 'property', 'post_status' => 'publish', 'posts_per_page' => 300, 'fields' => 'ids', 'no_found_rows' => true, 'tax_query' => [['taxonomy' => $taxonomy, 'field' => 'term_id', 'terms' => [$id]]], 'meta_query' => [['key' => '_property_latitude', 'compare' => 'EXISTS'], ['key' => '_property_longitude', 'compare' => 'EXISTS']]];
                $posts = (new \WP_Query($args))->posts;
                foreach ((array) $posts as $postId) {
                    $lat = (float) get_post_meta((int) $postId, '_property_latitude', true);
                    $lng = (float) get_post_meta((int) $postId, '_property_longitude', true);
                    if ($this->validCoordinate($lat, $lng)) $points[] = [$lat, $lng];
                }
            }
        }
        if ($points === []) return null;
        return ['lat' => array_sum(array_column($points, 0)) / count($points), 'lng' => array_sum(array_column($points, 1)) / count($points), 'label' => implode(', ', $labels), 'source' => $source];
    }

    private function validCoordinate(float $lat, float $lng): bool { return $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180 && ($lat !== 0.0 || $lng !== 0.0); }

    /** @return array<int,float> */
    private function queryNearby(array $params, array $anchor, float $radius, array $used, int $limit): array
    {
        if ($limit <= 0) return [];
        $queryParams = $this->withoutLocations($params);
        $queryParams['geo_latitude'] = $anchor['lat']; $queryParams['geo_longitude'] = $anchor['lng']; $queryParams['geo_radius_km'] = $radius; $queryParams['per_page'] = 300; $queryParams['page'] = 1;
        $args = $this->search->buildQueryArgs($queryParams); $args['fields'] = 'ids'; $args['posts_per_page'] = 300; $args['no_found_rows'] = true; $args['post__not_in'] = array_keys($used);
        $out = [];
        foreach ((array) (new \WP_Query($args))->posts as $id) {
            $lat = (float) get_post_meta((int) $id, '_property_latitude', true); $lng = (float) get_post_meta((int) $id, '_property_longitude', true);
            if (!$this->validCoordinate($lat, $lng)) continue;
            $out[(int) $id] = self::haversine($anchor['lat'], $anchor['lng'], $lat, $lng);
        }
        asort($out, SORT_NUMERIC); return array_slice($out, 0, $limit, true);
    }

    /** @return array<int,float> */
    private function queryArea(array $params, array $used, int $limit): array
    {
        $queryParams = $params;
        foreach (['country', 'locality', 'neighborhood', 'nearby', 'preset_country', 'preset_locality', 'preset_neighborhood', 'preset_nearby'] as $key) unset($queryParams[$key]);
        $queryParams['per_page'] = $limit; $queryParams['page'] = 1;
        $args = $this->search->buildQueryArgs($queryParams); $args['fields'] = 'ids'; $args['no_found_rows'] = true; $args['post__not_in'] = array_keys($used);
        return array_fill_keys(array_map('intval', (array) (new \WP_Query($args))->posts), INF);
    }

    /** @return array<int,float> */
    private function queryLatest(array $params, array $used, int $limit): array
    {
        $queryParams = $params; $queryParams['per_page'] = $limit; $queryParams['page'] = 1; $args = $this->search->buildQueryArgs($queryParams); $args['fields'] = 'ids'; $args['no_found_rows'] = true; $args['post__not_in'] = array_keys($used); $args['posts_per_page'] = $limit;
        return array_fill_keys(array_map('intval', (array) (new \WP_Query($args))->posts), INF);
    }

    /** @return list<array{params:array,label:string}> */
    private function relaxations(array $params): array
    {
        $out = [];
        foreach ([['price_min', 'price_max', __('precio', 'homlity-real-estate')], ['area_min', 'area_max', __('área', 'homlity-real-estate')], ['bedrooms', null, __('alcobas', 'homlity-real-estate')], ['bathrooms', null, __('baños', 'homlity-real-estate')], ['parking', null, __('garajes', 'homlity-real-estate')], ['preset_type', null, __('tipo de inmueble', 'homlity-real-estate')]] as [$min, $max, $label]) {
            if (empty($params[$min]) && ($max === null || empty($params[$max]))) continue;
            $copy = $params;
            if ($min === 'price_min' && !empty($params['price_min']) && !empty($params['price_max'])) { $mid = ((int) $params['price_min'] + (int) $params['price_max']) / 2; $span = max(1, $mid * 0.2); $copy['price_min'] = (int) max(0, $mid - $span); $copy['price_max'] = (int) ($mid + $span); }
            else { $copy[$min] = 0; if ($max !== null) $copy[$max] = 0; }
            $out[] = ['params' => $copy, 'label' => $label];
        }
        return $out;
    }

    private function withoutLocations(array $params): array
    {
        foreach (['country', 'state', 'city', 'locality', 'neighborhood', 'nearby', 'preset_country', 'preset_state', 'preset_city', 'preset_locality', 'preset_neighborhood', 'preset_nearby'] as $key) unset($params[$key]);
        return $params;
    }

    /** @param array<int,float> $found */
    private function merge(array $found, array &$ids, array &$used, array &$distances): void
    {
        foreach ($found as $id => $distance) { if (isset($used[$id])) continue; $used[$id] = true; $ids[] = (int) $id; $distances[(int) $id] = (float) $distance; }
    }

    private function locationLabel(array $params): string { return (string) ($params['neighborhood_label'] ?? $params['city_label'] ?? __('la zona buscada', 'homlity-real-estate')); }

    public static function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371.0088; $dLat = deg2rad($lat2 - $lat1); $dLng = deg2rad($lng2 - $lng1); $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return $earth * 2 * asin(min(1, sqrt($a)));
    }
}
