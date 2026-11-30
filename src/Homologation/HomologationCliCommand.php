<?php

declare(strict_types=1);

namespace Homlity\PluginInmobiliario\Homologation;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lista y fusiona términos duplicados ("Bogotá" / "Bogota").
 */
class HomologationCliCommand
{
    public function __construct(
        private readonly HomologationService $service = new HomologationService(),
    ) {}

    /**
     * Lista los grupos de términos duplicados de una entidad.
     *
     * ## OPTIONS
     *
     * [--entity=<entity>]
     * : city, state, country, neighborhood, type, operation, category o feature.
     * ---
     * default: city
     * ---
     *
     * ## EXAMPLES
     *
     *     wp homlity homologation duplicates --entity=city
     *
     * @param array<int,string>    $args
     * @param array<string,string> $assocArgs
     */
    public function duplicates(array $args, array $assocArgs): void
    {
        $taxonomy = $this->taxonomy($assocArgs);
        $rows = [];
        foreach ($this->service->duplicateGroups($taxonomy) as $index => $group) {
            foreach ($group as $term) {
                $rows[] = [
                    'group'   => $index + 1,
                    'term_id' => $term->term_id,
                    'name'    => $term->name,
                    'slug'    => $term->slug,
                    'count'   => (int) ($term->count ?? 0),
                ];
            }
        }

        if (!$rows) {
            \WP_CLI::success('No hay duplicados.');
            return;
        }

        \WP_CLI\Utils\format_items('table', $rows, ['group', 'term_id', 'name', 'slug', 'count']);
    }

    /**
     * Fusiona un término en otro y borra el primero.
     *
     * ## OPTIONS
     *
     * <from>
     * : ID del término que desaparece.
     *
     * <into>
     * : ID del término que se conserva.
     *
     * [--entity=<entity>]
     * : Entidad de ambos términos.
     * ---
     * default: city
     * ---
     *
     * [--yes]
     * : No pedir confirmación.
     *
     * ## EXAMPLES
     *
     *     wp homlity homologation merge 812 45 --entity=city
     *
     * @param array<int,string>    $args
     * @param array<string,string> $assocArgs
     */
    public function merge(array $args, array $assocArgs): void
    {
        $taxonomy = $this->taxonomy($assocArgs);
        $fromId = absint($args[0] ?? 0);
        $intoId = absint($args[1] ?? 0);

        \WP_CLI::confirm(sprintf('¿Fusionar el término %d en el %d (%s)? No se puede deshacer.', $fromId, $intoId, $taxonomy), $assocArgs);

        $result = $this->service->mergeTerms($taxonomy, $fromId, $intoId);
        if (is_wp_error($result)) {
            \WP_CLI::error($result->get_error_message());
        }

        \WP_CLI::success(sprintf(
            'Fusionado: %d inmuebles, %d mapeos, %d términos hijos, %d localidades.',
            $result['posts'],
            $result['mappings'],
            $result['children'],
            $result['localities']
        ));
    }

    /** @param array<string,string> $assocArgs */
    private function taxonomy(array $assocArgs): string
    {
        $taxonomy = EntityType::taxonomy((string) ($assocArgs['entity'] ?? EntityType::CITY));
        if ($taxonomy === null) {
            \WP_CLI::error('Entidad no válida.');
        }

        return (string) $taxonomy;
    }
}
