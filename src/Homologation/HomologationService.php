<?php

namespace Homlity\PluginInmobiliario\Homologation;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Central homologation service for the Homlity Plugin.
 *
 * This service is the single source of truth that maps external data
 * (from any CRM or integration) to canonical WordPress taxonomy terms.
 *
 * When you connect a new CRM or switch between CRMs, all data flows
 * through this service so that terms remain consistent across sources.
 *
 * Usage from an external plugin/adapter:
 *
 *   if (class_exists('\Homlity\PluginInmobiliario\Homologation\HomologationService')) {
 *       $svc = new \Homlity\PluginInmobiliario\Homologation\HomologationService();
 *       $termId = $svc->resolveOrCreate('city', 'property_city', 'my_crm', 'crm-id-123', 'Medellín', $parentId);
 *   }
 */
class HomologationService
{
    public function __construct(
        private readonly HomologationRepository $repository = new HomologationRepository(),
    ) {}

    /**
     * Resolve a source term ID to its canonical WordPress term_id.
     * Returns null if no mapping exists yet.
     */
    public function resolveToCanonical(string $entityType, string $source, string $sourceId): ?int
    {
        $row = $this->repository->findBySource($entityType, $source, $sourceId);

        if ($row === null) {
            return null;
        }

        $termId = (int) $row->canonical_term_id;

        return $termId > 0 ? $termId : null;
    }

    /**
     * Register (or update) a source → canonical mapping explicitly.
     *
     * Use this when you already have the canonical term_id and just want
     * to record the mapping (e.g. manual admin overrides).
     *
     * @return int The homologation row ID.
     */
    public function register(
        string $entityType,
        string $source,
        string $sourceId,
        string $sourceName,
        int    $canonicalTermId,
        string $canonicalName  = '',
        string $canonicalSlug  = '',
        string $sourceSlug     = '',
    ): int {
        if ($canonicalName === '') {
            $term = get_term($canonicalTermId);

            if ($term instanceof \WP_Term) {
                $canonicalName = $term->name;
                $canonicalSlug = $term->slug;
            }
        }

        return $this->repository->upsert(
            entityType:      $entityType,
            source:          $source,
            sourceId:        $sourceId,
            sourceName:      $sourceName,
            canonicalTermId: $canonicalTermId,
            canonicalName:   $canonicalName,
            canonicalSlug:   $canonicalSlug,
            sourceSlug:      $sourceSlug,
        );
    }

    /**
     * Main workhorse for CRM adapters and sync plugins.
     *
     * Given a source term, returns the canonical WordPress term_id — creating
     * the term and registering the mapping if neither exists yet.
     *
     * Resolution order:
     *  1. Lookup homologation table by (entityType, source, sourceId)
     *  2. Verify the resolved term still exists in WordPress
     *  3. If not found, search WordPress terms by name + parent
     *  4. If still not found, create the WordPress term
     *  5. Register the mapping and return the term_id
     *
     * @param string $entityType   One of the EntityType::* constants
     * @param string $taxonomy     WordPress taxonomy slug (e.g. 'property_city')
     * @param string $source       Source key identifying the external system (e.g. 'homlity_web')
     * @param string $sourceId     Stable ID of the term in the source system
     * @param string $sourceName   Human-readable name from the source system
     * @param int    $parentTermId WordPress term_id of the parent (0 = root)
     *
     * @return int WordPress term_id, or 0 on failure.
     */
    public function resolveOrCreate(
        string $entityType,
        string $taxonomy,
        string $source,
        string $sourceId,
        string $sourceName,
        int    $parentTermId = 0,
    ): int {
        // 1. Try to resolve via existing mapping
        if ($sourceId !== '') {
            $canonicalId = $this->resolveToCanonical($entityType, $source, $sourceId);

            if ($canonicalId !== null) {
                $term = get_term($canonicalId, $taxonomy);

                if ($term instanceof \WP_Term) {
                    return $canonicalId;
                }

                // Term was deleted in WordPress — remove stale mapping so we recreate
                $staleRow = $this->repository->findBySource($entityType, $source, $sourceId);
                if ($staleRow !== null) {
                    $this->repository->delete((int) $staleRow->id);
                }
            }
        }

        // 2. Search for the term in WordPress by name (respecting hierarchy)
        $termId = $this->findTermByName($sourceName, $taxonomy, $parentTermId);

        // 3. Create the term if it does not exist
        if ($termId === 0) {
            $termId = $this->createTerm($sourceName, $taxonomy, $parentTermId);
        }

        if ($termId === 0) {
            return 0;
        }

        // 4. Register the mapping so future lookups are instant
        $term = get_term($termId, $taxonomy);

        $this->repository->upsert(
            entityType:      $entityType,
            source:          $source,
            sourceId:        $sourceId !== '' ? $sourceId : sanitize_title($sourceName),
            sourceName:      $sourceName,
            canonicalTermId: $termId,
            canonicalName:   $term instanceof \WP_Term ? $term->name : $sourceName,
            canonicalSlug:   $term instanceof \WP_Term ? $term->slug : '',
        );

        return $termId;
    }

    /**
     * Terms of a taxonomy that share a name once accents and case are
     * ignored ("Bogotá" / "Bogota"), largest first inside each group.
     *
     * Neighborhoods legitimately repeat across cities ("El Centro"), so for
     * them only terms of the same city count as duplicates.
     *
     * @return array<int, list<\WP_Term>>
     */
    public function duplicateGroups(string $taxonomy): array
    {
        if (!taxonomy_exists($taxonomy)) {
            return [];
        }

        $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'fields' => 'all']);
        if (is_wp_error($terms)) {
            return [];
        }

        $perCity = $taxonomy === EntityType::TAXONOMY_MAP[EntityType::NEIGHBORHOOD];
        $groups  = [];
        foreach ($terms as $term) {
            if (!$term instanceof \WP_Term) {
                continue;
            }
            $key = sanitize_title($term->name);
            if ($perCity) {
                $key .= '|' . (int) get_term_meta((int) $term->term_id, '_parent_city', true);
            }
            $groups[$key][] = $term;
        }

        $groups = array_values(array_filter($groups, static fn(array $group): bool => count($group) > 1));
        foreach ($groups as &$group) {
            usort($group, static fn(\WP_Term $a, \WP_Term $b): int => [(int) ($b->count ?? 0), $a->term_id] <=> [(int) ($a->count ?? 0), $b->term_id]);
        }
        unset($group);

        return $groups;
    }

    /**
     * Fold a duplicated term into the one that stays.
     *
     * Moves the properties, the CRM mappings, the child terms (neighborhoods
     * hang from cities, cities from states), the localities and the base
     * search location over to $intoId, then deletes $fromId.
     *
     * @return array{posts:int,mappings:int,children:int,localities:int}|\WP_Error
     */
    public function mergeTerms(string $taxonomy, int $fromId, int $intoId): array|\WP_Error
    {
        $from = get_term($fromId, $taxonomy);
        $into = get_term($intoId, $taxonomy);
        if (!$from instanceof \WP_Term || !$into instanceof \WP_Term) {
            return new \WP_Error('homlity_merge_missing', __('Alguno de los dos términos no existe en esa taxonomía.', 'homlity-real-estate'));
        }
        if ($fromId === $intoId) {
            return new \WP_Error('homlity_merge_same', __('No se puede fusionar un término consigo mismo.', 'homlity-real-estate'));
        }

        $result = ['posts' => 0, 'mappings' => 0, 'children' => 0, 'localities' => 0];

        $objects = get_objects_in_term($fromId, $taxonomy);
        foreach (is_wp_error($objects) ? [] : $objects as $objectId) {
            wp_remove_object_terms((int) $objectId, $fromId, $taxonomy);
            wp_set_object_terms((int) $objectId, [$intoId], $taxonomy, true);
            $result['posts']++;
        }

        $entityType = array_search($taxonomy, EntityType::TAXONOMY_MAP, true);
        if (is_string($entityType)) {
            foreach ($this->repository->findByCanonical($entityType, $fromId) as $row) {
                $this->repository->upsert(
                    entityType:      $entityType,
                    source:          (string) $row->source,
                    sourceId:        (string) $row->source_id,
                    sourceName:      (string) $row->source_name,
                    canonicalTermId: $intoId,
                    canonicalName:   $into->name,
                    canonicalSlug:   $into->slug,
                    sourceSlug:      (string) ($row->source_slug ?? ''),
                );
                $result['mappings']++;
            }
        }

        $metaKey = match ($taxonomy) {
            EntityType::TAXONOMY_MAP[EntityType::COUNTRY] => '_parent_country',
            EntityType::TAXONOMY_MAP[EntityType::STATE]   => '_parent_state',
            EntityType::TAXONOMY_MAP[EntityType::CITY]    => '_parent_city',
            default                                       => null,
        };
        $geoTaxonomies = [
            EntityType::TAXONOMY_MAP[EntityType::STATE],
            EntityType::TAXONOMY_MAP[EntityType::CITY],
            EntityType::TAXONOMY_MAP[EntityType::NEIGHBORHOOD],
        ];
        foreach (array_unique(array_merge([$taxonomy], $geoTaxonomies)) as $childTaxonomy) {
            if (!taxonomy_exists($childTaxonomy)) {
                continue;
            }
            // Geo terms point at their parent from another taxonomy through
            // `parent` (set on creation) and through the `_parent_*` meta.
            $children = get_terms(['taxonomy' => $childTaxonomy, 'parent' => $fromId, 'hide_empty' => false, 'fields' => 'all']);
            foreach (is_wp_error($children) ? [] : $children as $child) {
                wp_update_term((int) $child->term_id, $childTaxonomy, ['parent' => $intoId]);
                $result['children']++;
            }
            if ($metaKey === null) {
                continue;
            }
            $linked = get_terms(['taxonomy' => $childTaxonomy, 'meta_key' => $metaKey, 'meta_value' => (string) $fromId, 'hide_empty' => false, 'fields' => 'all']);
            foreach (is_wp_error($linked) ? [] : $linked as $child) {
                update_term_meta((int) $child->term_id, $metaKey, $intoId);
            }
        }

        if ($taxonomy === EntityType::TAXONOMY_MAP[EntityType::CITY]) {
            $localities = get_posts([
                'post_type'      => \Homlity\PluginInmobiliario\Services\LocalityPostType::POST_TYPE,
                'post_status'    => 'any',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'meta_key'       => \Homlity\PluginInmobiliario\Services\LocalityPostType::META_CITY_ID,
                'meta_value'     => (string) $fromId,
            ]);
            foreach ($localities as $localityId) {
                update_post_meta((int) $localityId, \Homlity\PluginInmobiliario\Services\LocalityPostType::META_CITY_ID, $intoId);
                $result['localities']++;
            }
        }

        $settings = get_option(HOMLITY_PLUGIN_SETTINGS_OPTION, []);
        if (is_array($settings)) {
            $changed = false;
            foreach (['default_country', 'default_state', 'default_city', 'default_neighborhood'] as $key) {
                if (absint($settings[$key] ?? 0) === $fromId) {
                    $settings[$key] = $intoId;
                    $changed = true;
                }
            }
            if ($changed) {
                update_option(HOMLITY_PLUGIN_SETTINGS_OPTION, $settings);
            }
        }

        wp_delete_term($fromId, $taxonomy);

        return $result;
    }

    // ─── Admin helpers ────────────────────────────────────────────────────────

    /**
     * @return object[]
     */
    public function getMappings(
        ?string $entityType = null,
        ?string $source     = null,
        int     $page       = 1,
        int     $perPage    = 50,
    ): array {
        return $this->repository->getAll($entityType, $source, $page, $perPage);
    }

    public function getTotal(?string $entityType = null, ?string $source = null): int
    {
        return $this->repository->getTotal($entityType, $source);
    }

    /** @return string[] */
    public function getSources(): array
    {
        return $this->repository->getSources();
    }

    /** @return array<string, array<string, int>> */
    public function getStats(): array
    {
        return $this->repository->getStats();
    }

    public function deleteMapping(int $id): bool
    {
        return $this->repository->delete($id);
    }

    // ─── Private helpers ──────────────────────────────────────────────────────

    private function findTermByName(string $name, string $taxonomy, int $parent = 0): int
    {
        if (!taxonomy_exists($taxonomy)) {
            return 0;
        }

        // Exact match with parent constraint
        $terms = get_terms([
            'taxonomy'   => $taxonomy,
            'name'       => $name,
            'parent'     => $parent,
            'hide_empty' => false,
            'number'     => 1,
        ]);

        if (!is_wp_error($terms) && !empty($terms)) {
            return (int) $terms[0]->term_id;
        }

        // Same parent, same name written with or without accents
        // ("Bogotá" / "Bogota"): both normalise to the same slug.
        $sameParent = $this->findTermBySlugOfName($name, $taxonomy, $parent);
        if ($sameParent > 0) {
            return $sameParent;
        }

        // For root-level terms, also try without parent restriction
        if ($parent === 0) {
            $existing = get_term_by('name', $name, $taxonomy);
            if ($existing instanceof \WP_Term) {
                return $existing->term_id;
            }

            return 0;
        }

        // A root term is not tied to any place yet: it was seeded by the
        // plugin or created by hand. A source that brings the parent adopts it
        // instead of creating "bogota-2" next to it, and the adoption anchors
        // it, so the same name under a different parent still gets its own term.
        $orphan = $this->findTermBySlugOfName($name, $taxonomy, 0);
        if ($orphan > 0) {
            wp_update_term($orphan, $taxonomy, ['parent' => $parent]);
            return $orphan;
        }

        return 0;
    }

    private function findTermBySlugOfName(string $name, string $taxonomy, int $parent): int
    {
        $key = sanitize_title($name);
        if ($key === '') {
            return 0;
        }

        $terms = get_terms([
            'taxonomy'   => $taxonomy,
            'parent'     => $parent,
            'hide_empty' => false,
            'fields'     => 'all',
        ]);
        if (is_wp_error($terms)) {
            return 0;
        }

        foreach ($terms as $term) {
            if ($term instanceof \WP_Term && sanitize_title($term->name) === $key) {
                return (int) $term->term_id;
            }
        }

        return 0;
    }

    private function createTerm(string $name, string $taxonomy, int $parent = 0): int
    {
        if (!taxonomy_exists($taxonomy)) {
            return 0;
        }

        $args = [];
        if ($parent > 0) {
            $args['parent'] = $parent;
        }

        $result = wp_insert_term($name, $taxonomy, $args);

        if (is_wp_error($result)) {
            // term_exists → WordPress returns the existing term_id in the error data
            if ($result->get_error_code() === 'term_exists') {
                $existingId = $result->get_error_data();
                return is_numeric($existingId) ? (int) $existingId : 0;
            }

            return 0;
        }

        return (int) ($result['term_id'] ?? 0);
    }
}
