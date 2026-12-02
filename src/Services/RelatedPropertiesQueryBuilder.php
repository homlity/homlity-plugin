<?php
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_tax_query,WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
/**
 * Builds WP_Query args for "related properties" based on a source property's taxonomy terms.
 *
 * Three strategies
 * ─────────────────
 * any        – OR relation: results share at least one term in any of the selected taxonomies.
 * all        – AND relation: results share terms in ALL selected taxonomies.
 * tags_first – tries a tag-only OR query first; if empty, degrades to 'any'.
 *
 * Four fallbacks (used when the primary query yields 0 results)
 * ─────────────────────────────────────────────────────────────
 * recent    – return the most-recent published properties (no taxonomy filter).
 * same_city – return properties in the same city; degrades to 'recent' if empty.
 * hide      – caller hides the section entirely (no output).
 * empty     – caller shows the configured empty message.
 */

namespace Homlity\PluginInmobiliario\Services;

if (!defined('ABSPATH')) {
    exit;
}

class RelatedPropertiesQueryBuilder
{
    public const MAX_RESULTS = 10;

    // ── Strategy constants ────────────────────────────────────────────────────
    public const STRATEGY_ANY        = 'any';
    public const STRATEGY_ALL        = 'all';
    public const STRATEGY_TAGS_FIRST = 'tags_first';

    // ── Fallback constants ────────────────────────────────────────────────────
    public const FALLBACK_RECENT    = 'recent';
    public const FALLBACK_SAME_CITY = 'same_city';
    public const FALLBACK_HIDE      = 'hide';
    public const FALLBACK_EMPTY     = 'empty';

    /**
     * Taxonomies eligible for the related query (ordered by relevance priority).
     * Overridden via the $taxonomies parameter; empty list = all of these.
     */
    private static function allowedTaxonomies(): array
    {
        return [
            PropertyTaxonomies::TAXONOMY_TAG,
            PropertyTaxonomies::TAXONOMY_TYPE,
            PropertyTaxonomies::TAXONOMY_OPERATION,
            PropertyTaxonomies::TAXONOMY_CATEGORY,
            PropertyTaxonomies::TAXONOMY_CITY,
            PropertyTaxonomies::TAXONOMY_STATE,
            PropertyTaxonomies::TAXONOMY_COUNTRY,
            PropertyTaxonomies::TAXONOMY_NEIGHBORHOOD,
        ];
    }

    /**
     * Build WP_Query args for related properties.
     *
     * @param int    $propertyId    Source property post ID.
     * @param int    $postsPerPage  Maximum number of results.
     * @param array  $taxonomies    Taxonomy slugs to match (empty = all allowed).
     * @param string $strategy      'any' | 'all' | 'tags_first'.
     * @param string $fallback      'recent' | 'same_city' | 'hide' | 'empty'.
     * @param bool   $excludeCurrent Whether to exclude $propertyId from results.
     *
     * @return array{args: array, fallback_type: string}
     *   - args:          WP_Query args ready to pass to new \WP_Query().
     *   - fallback_type: 'none' | 'recent' | 'same_city' | 'hide' | 'empty'.
     *                    'none' = primary query succeeded.
     */
    public function build(
        int    $propertyId,
        int    $postsPerPage,
        array  $taxonomies     = [],
        string $strategy       = self::STRATEGY_ANY,
        string $fallback       = self::FALLBACK_RECENT,
        bool   $excludeCurrent = true
    ): array {
        $taxonomies = $this->sanitizeTaxonomies($taxonomies);
        $base       = $this->baseArgs($propertyId, $postsPerPage, $excludeCurrent);

        // ── tags_first: attempt a tag-only OR query before the full strategy ──
        if ($strategy === self::STRATEGY_TAGS_FIRST) {
            if (in_array(PropertyTaxonomies::TAXONOMY_TAG, $taxonomies, true)) {
                $tagArgs = $this->buildTaxQuery($base, [PropertyTaxonomies::TAXONOMY_TAG], $propertyId, 'OR');
                if ($this->probeHasResults($tagArgs)) {
                    return ['args' => $tagArgs, 'fallback_type' => 'none'];
                }
            }
            $strategy = self::STRATEGY_ANY; // degrade
        }

        // ── Primary query ─────────────────────────────────────────────────────
        $relation    = ($strategy === self::STRATEGY_ALL) ? 'AND' : 'OR';
        $primaryArgs = $this->buildTaxQuery($base, $taxonomies, $propertyId, $relation);

        if ($this->probeHasResults($primaryArgs)) {
            return ['args' => $primaryArgs, 'fallback_type' => 'none'];
        }

        // ── Fallback ──────────────────────────────────────────────────────────
        return $this->runFallback($base, $propertyId, $fallback);
    }

    /**
     * Cuántos candidatos se puntúan como máximo. Con "al menos una
     * coincidencia" sobre país u operación casi todo el catálogo coincide;
     * se puntúan los más recientes de ese conjunto.
     */
    public const RANK_POOL = 200;

    /**
     * Peso de compartir término en cada taxonomía. El país casi siempre es el
     * mismo para todo el catálogo, así que no aporta relevancia.
     */
    private const RANK_WEIGHTS = [
        PropertyTaxonomies::TAXONOMY_NEIGHBORHOOD => 6.0,
        PropertyTaxonomies::TAXONOMY_CITY         => 4.0,
        PropertyTaxonomies::TAXONOMY_TYPE         => 4.0,
        PropertyTaxonomies::TAXONOMY_OPERATION    => 4.0,
        PropertyTaxonomies::TAXONOMY_TAG          => 2.0, // por etiqueta compartida, máx. 3
        PropertyTaxonomies::TAXONOMY_CATEGORY     => 2.0,
        PropertyTaxonomies::TAXONOMY_STATE        => 1.0,
        PropertyTaxonomies::TAXONOMY_COUNTRY      => 0.0,
    ];

    private const RANK_MAX_SHARED_TAGS = 3;
    private const RANK_PRICE_WEIGHT    = 3.0;

    /**
     * Ordena los resultados por parecido real con el inmueble de origen.
     *
     * La consulta por taxonomías con OR devuelve casi todo el catálogo (basta
     * con compartir país o gestión) ordenado por fecha, así que todas las
     * fichas mostraban los mismos inmuebles recientes. Aquí se puntúa cada
     * candidato por los términos que comparte (barrio, ciudad, tipo, gestión,
     * etiquetas…) y por cercanía de precio, y se devuelven los mejores en ese
     * orden mediante post__in.
     *
     * @param array<string,mixed> $args WP_Query args devueltos por build().
     * @return array<string,mixed>
     */
    public function rank(array $args, int $propertyId): array
    {
        $limit = max(1, (int) ($args['posts_per_page'] ?? 1));

        $candidateQuery = new \WP_Query(array_merge($args, [
            'posts_per_page'         => self::RANK_POOL,
            'fields'                 => 'ids',
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]));
        $candidates = array_values(array_filter(array_map('absint', (array) $candidateQuery->posts)));
        if (count($candidates) < 2) {
            return $args;
        }

        $taxonomies = array_keys(self::RANK_WEIGHTS);
        $sourceTerms = [];
        foreach ($taxonomies as $taxonomy) {
            $ids = wp_get_post_terms($propertyId, $taxonomy, ['fields' => 'ids']);
            if (!is_wp_error($ids) && $ids) {
                $sourceTerms[$taxonomy] = array_map('absint', $ids);
            }
        }
        if (!$sourceTerms) {
            return $args;
        }

        // Una sola consulta para los términos de todos los candidatos.
        $candidateTerms = [];
        $terms = wp_get_object_terms($candidates, array_keys($sourceTerms), ['fields' => 'all_with_object_id']);
        if (!is_wp_error($terms)) {
            foreach ((array) $terms as $term) {
                if (!is_object($term) || !isset($term->object_id, $term->taxonomy, $term->term_id)) {
                    continue;
                }
                $candidateTerms[(int) $term->object_id][(string) $term->taxonomy][] = (int) $term->term_id;
            }
        }

        if (function_exists('update_meta_cache')) {
            update_meta_cache('post', $candidates);
        }
        $sourcePrices = $this->prices($propertyId);

        $scores = [];
        foreach ($candidates as $position => $candidateId) {
            $score = 0.0;
            foreach ($sourceTerms as $taxonomy => $ids) {
                $shared = count(array_intersect($ids, $candidateTerms[$candidateId][$taxonomy] ?? []));
                if ($shared === 0) {
                    continue;
                }
                $score += $taxonomy === PropertyTaxonomies::TAXONOMY_TAG
                    ? self::RANK_WEIGHTS[$taxonomy] * min($shared, self::RANK_MAX_SHARED_TAGS)
                    : self::RANK_WEIGHTS[$taxonomy];
            }
            $score += self::RANK_PRICE_WEIGHT * $this->priceCloseness($sourcePrices, $this->prices($candidateId));

            // A igual puntuación manda el orden original (más reciente primero).
            $scores[$candidateId] = [$score, $position];
        }

        uasort($scores, static fn(array $a, array $b): int => $b[0] <=> $a[0] ?: $a[1] <=> $b[1]);
        $ids = array_slice(array_keys($scores), 0, $limit);

        unset($args['tax_query']);
        $args['post__in'] = $ids;
        $args['orderby']  = 'post__in';
        unset($args['order']);

        return $args;
    }

    /** @return array{sale: float, rent: float} */
    private function prices(int $postId): array
    {
        return [
            'sale' => (float) get_post_meta($postId, '_property_price_sale', true),
            'rent' => (float) get_post_meta($postId, '_property_price_rent', true),
        ];
    }

    /**
     * 1 = mismo precio, 0 = el doble o más de diferencia (o sin precio comparable).
     *
     * @param array{sale: float, rent: float} $source
     * @param array{sale: float, rent: float} $candidate
     */
    private function priceCloseness(array $source, array $candidate): float
    {
        foreach (['sale', 'rent'] as $key) {
            if ($source[$key] > 0 && $candidate[$key] > 0) {
                return max(0.0, 1.0 - abs($source[$key] - $candidate[$key]) / $source[$key]);
            }
        }

        return 0.0;
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    /**
     * Filter to allowed slugs; empty input returns the full allowed list.
     */
    private function sanitizeTaxonomies(array $taxonomies): array
    {
        $allowed = self::allowedTaxonomies();
        if (empty($taxonomies)) {
            return $allowed;
        }
        return array_values(array_intersect(
            array_map('sanitize_key', $taxonomies),
            $allowed
        ));
    }

    /**
     * Shared base args (post type, status, per_page, exclusion).
     */
    private function baseArgs(int $propertyId, int $postsPerPage, bool $excludeCurrent): array
    {
        $postsPerPage = min(self::MAX_RESULTS, max(1, $postsPerPage));

        $args = [
            'post_type'      => PropertyPostType::POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => $postsPerPage,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ];
        if ($excludeCurrent && $propertyId > 0) {
            $args['post__not_in'] = [$propertyId];
        }
        return $args;
    }

    /**
     * Clone $base and attach a tax_query built from the source property's terms.
     * If the property has no terms in the selected taxonomies, forces 0 results
     * by setting post__in => [0].
     */
    private function buildTaxQuery(array $base, array $taxonomies, int $propertyId, string $relation): array
    {
        $clauses = [];
        foreach ($taxonomies as $taxonomy) {
            $termIds = wp_get_post_terms($propertyId, $taxonomy, ['fields' => 'ids']);
            if (is_wp_error($termIds) || empty($termIds)) {
                continue;
            }
            $termIds = array_values(array_filter(array_map('absint', $termIds)));
            if (!$termIds) {
                continue;
            }
            $clauses[] = [
                'taxonomy' => $taxonomy,
                'field'    => 'term_id',
                'terms'    => $termIds,
                'operator' => 'IN',
            ];
        }

        if (empty($clauses)) {
            // No terms found on source property for the given taxonomies.
            // post__in with a non-existent ID guarantees 0 results without SQL errors.
            $base['post__in'] = [0];
            return $base;
        }

        $base['tax_query'] = count($clauses) === 1
            ? $clauses
            : array_merge(['relation' => $relation], $clauses);

        return $base;
    }

    /**
     * Run a cheap 1-post probe to decide whether args will produce results.
     */
    private function probeHasResults(array $args): bool
    {
        $probe = array_merge($args, [
            'posts_per_page'         => 1,
            'fields'                 => 'ids',
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ]);
        $q = new \WP_Query($probe);
        return $q->post_count > 0;
    }

    /**
     * @return array{args: array, fallback_type: string}
     */
    private function runFallback(array $base, int $propertyId, string $fallback): array
    {
        // hide / empty: force 0 results and signal the caller
        if ($fallback === self::FALLBACK_HIDE || $fallback === self::FALLBACK_EMPTY) {
            $base['post__in'] = [0];
            return ['args' => $base, 'fallback_type' => $fallback];
        }

        // same_city: try a city-term query, degrade to recent if empty
        if ($fallback === self::FALLBACK_SAME_CITY) {
            $cityIds = wp_get_post_terms($propertyId, PropertyTaxonomies::TAXONOMY_CITY, ['fields' => 'ids']);
            if (!is_wp_error($cityIds) && !empty($cityIds)) {
                $cityIds = array_values(array_filter(array_map('absint', $cityIds)));
                if ($cityIds) {
                    $cityArgs              = $base;
                    $cityArgs['tax_query'] = [[
                        'taxonomy' => PropertyTaxonomies::TAXONOMY_CITY,
                        'field'    => 'term_id',
                        'terms'    => $cityIds,
                        'operator' => 'IN',
                    ]];
                    if ($this->probeHasResults($cityArgs)) {
                        return ['args' => $cityArgs, 'fallback_type' => self::FALLBACK_SAME_CITY];
                    }
                }
            }
            // no city results → fall through to recent
        }

        // recent: remove all taxonomy / post__in constraints
        unset($base['tax_query'], $base['post__in']);
        return ['args' => $base, 'fallback_type' => self::FALLBACK_RECENT];
    }
}
