# Sugerencias de inmuebles cercanos

Cuando una búsqueda de página 1 devuelve cero resultados, `NearbySuggestionService`
intenta conservar la gestión y los filtros duros, y relaja progresivamente filtros
blandos hasta alcanzar `per_page` (máximo 24). Las páginas posteriores y
`related_current` no activan este mecanismo.

El anclaje se elige en este orden: coordenadas manuales del barrio, centroide de
sus inmuebles publicados, ciudad buscada o padre del barrio, ubicación base y,
finalmente, coordenadas de la agencia configuradas en SEO & GEO. Nunca se hace
geocodificación durante una petición pública.

Los widgets de Elementor, Divi y WPBakery comparten `nearby_suggestions`,
`nearby_radii_km`, `nearby_notice` y `nearby_show_distance`. El shortcode acepta
los mismos nombres; por ejemplo:

`[homlity_listing nearby_suggestions="no" nearby_radii_km="2,5,10"]`

Hooks públicos:

- `homlity/search/nearby_suggestions_enabled` — activa o desactiva la función.
- `homlity/search/nearby_radii` — modifica los radios en kilómetros.
- `homlity/search/nearby_anchor` — suministra un anclaje `{lat,lng,label,source}`.
- `homlity/search/nearby_suggestions_shown` — recibe nivel, parámetros e IDs.

El `total` de la búsqueda AJAX permanece en cero; las sugerencias solo se
representan como contenido alternativo y no cambian las señales `noindex`.
