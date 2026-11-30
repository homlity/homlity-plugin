# Prompt: sugerencias de inmuebles cercanos cuando una búsqueda no tiene resultados

Prompt para Codex. Pégalo tal cual; las rutas son relativas a
`wp-content/plugins/homlity-real-estate`.

---

Actúa como desarrollador senior de WordPress/PHP. Vas a trabajar en el plugin
`homlity-real-estate` (inmobiliario: listado, buscador y fichas de inmuebles,
con widgets para Elementor, Divi y WPBakery).

## Objetivo

Cuando un visitante busca inmuebles (por ejemplo, en el barrio "Chapinero") y la
búsqueda **no devuelve ningún inmueble**, el listado no debe quedar vacío.
En su lugar se muestran **inmuebles cercanos**, ordenados por distancia a partir
de la latitud y longitud de la zona buscada, con un aviso claro de que son
sugerencias y no coincidencias exactas.

Regla de negocio: **siempre se le propone algo útil al visitante**. Mientras el
sitio tenga al menos un inmueble publicado y visible, el listado nunca muestra
solo el mensaje de "no hay resultados".

## Cómo funciona hoy (léelo antes de tocar nada)

- **Coordenadas.** Cada inmueble guarda `_property_latitude` y
  `_property_longitude` (post meta). El índice de búsqueda las copia en
  `latitude`/`longitude` `DECIMAL(10,6)` con `KEY geo (latitude, longitude)`
  (`src/Search/PropertyIndexSchema.php`, `src/Search/PropertyIndexer.php`;
  `coordinateOrNull()` ya descarta valores inválidos).
- **Construcción de la consulta.** `PropertySearchService::buildQueryArgs()`
  (`src/Services/PropertySearchService.php`, ~línea 104) traduce los parámetros
  (`operation`, `type`, `city`, `neighborhood`, `locality`, precio, área,
  alcobas, etc.) a `tax_query`/`meta_query` para `WP_Query`, y también a
  `homlity_index_filters` para el índice. Ya admite `geo_latitude`,
  `geo_longitude` y `geo_radius_km`, pero solo aplica un **rectángulo**
  (BETWEEN) y **no ordena por distancia**.
- **Índice.** `PropertyIndexQuery::applyClauses()` (`src/Search/PropertyIndexQuery.php`)
  hace `INNER JOIN` con la tabla del índice (alias `hpi`) cuando
  `PropertyIndexQuery::isActive()` es true. Si el índice está desactivado, todo
  va por `meta_query`. **La solución tiene que funcionar en los dos modos.**
- **Localidad.** No es una taxonomía: `localidades` se traduce a los barrios de
  esa localidad (`LocalityPostType::neighborhoodIds()`).
- **Jerarquía geo.** El barrio guarda su ciudad en el term meta `_parent_city`,
  y la ciudad su departamento en `_parent_state`.
- **Renderizado.** `ListingRenderer::render()` (`src/Listing/ListingRenderer.php`,
  ~líneas 226-247) ejecuta el `WP_Query` y llama a la plantilla del listado.
  Las plantillas `templates/parts/property-listing.php` y
  `templates/parts/property-listing-bootstrap.php` muestran
  `$config->emptyMessage()` cuando no hay posts.
- **AJAX.** La paginación, el orden y los filtros en vivo pasan por
  `PropertyAjaxService::handle()` (`src/Services/PropertyAjaxService.php`), que
  devuelve `html`, `total`, `pages` y `map_data`. En el cliente,
  `assets/js/property-listing.js` (~línea 420) pinta el mensaje vacío.
- **Otros consumidores del total.** `SearchRobotsService` marca `noindex` cuando
  `found_posts === 0` (ajuste `seo_noindex_empty`), y
  `PropertyResultsTitleWidget` (Elementor, Divi y WPBakery) calcula un total
  aparte.
- **Ubicación de la agencia.** `SeoGeoSettingsService` guarda `geo_latitude` y
  `geo_longitude` de la empresa, y `SearchLocationDefaults` la ciudad o barrio
  base de las búsquedas.
- **Geocodificación.** Ya existe `PropertyPostType::restGeocode()` (Nominatim),
  usado desde el admin.
- **Referencias de "fallback".** `RelatedPropertiesQueryBuilder` y
  `SimilarPropertiesQueryBuilder` (`src/Services/`) ya relajan criterios por
  niveles. Reutiliza su estilo, pero no los mezcles con esta función.

## Diseño que debes implementar

### 1. Servicio nuevo: `src/Search/NearbySuggestionService.php`

Método público principal (el nombre exacto es libre si mantienes la idea):

```php
/**
 * @return array{
 *   query: \WP_Query,
 *   level: string,          // ver niveles abajo
 *   anchor: array{lat: float, lng: float, label: string, source: string}|null,
 *   radius_km: float|null,
 *   distances: array<int,float>, // post_id => km
 *   relaxed: string[]       // filtros que se soltaron, para el aviso
 * }|null  // null = no hacía falta sugerir (la búsqueda sí tenía resultados)
 */
public function suggest(array $params, \WP_Query $primary): ?array
```

Solo se activa cuando:
- `$primary->found_posts === 0`,
- es la página 1 (en páginas posteriores un vacío es normal),
- la opción está activada en el widget (ver punto 5),
- y el modo de consulta no es `related_current` (ese modo tiene su propio
  fallback).

### 2. Punto de anclaje (lat/lng de lo que se buscó)

Resuelve el anclaje en este orden y quédate con el primero que exista:

1. **Barrio(s) buscados** (`neighborhood`, o los barrios de `locality`):
   - term meta `_homlity_latitude` / `_homlity_longitude` del barrio (nuevo,
     editable a mano, ver punto 6);
   - si no hay, el **centroide** (media) de las coordenadas de todos los
     inmuebles publicados de ese barrio, **ignorando el resto de filtros**.
     Calcúlalo con una sola consulta agregada y guárdalo en caché
     (transient de 12 h o term meta, invalidado cuando cambian
     inmuebles del barrio).
   - Si hay varios barrios, usa el centroide de sus centros.
2. **Ciudad** buscada, o la ciudad padre del barrio (`_parent_city`): con la
   misma lógica (term meta y, si no, centroide).
3. **Ubicación base**: `SearchLocationDefaults` y, si no hay, las coordenadas
   de la empresa en `SeoGeoSettingsService`.
4. Sin anclaje no hay etapa geográfica: pasa directamente al punto 3, nivel C.

**Nunca geocodifiques (Nominatim ni otro servicio) durante la petición de un
visitante.** Es lento, tiene límite de uso y bloquearía la página.

### 3. Escalera de relajación

El objetivo es reunir `target = per_page` sugerencias (máximo 24). Avanza de
nivel solo mientras falten resultados, y acumula sin repetir inmuebles:

- **Nivel A, `nearby`:** se mantienen todos los filtros salvo los de ubicación
  (barrio, localidad, ciudad, departamento, país). Se busca por radios
  crecientes, configurables, por defecto `[1, 2, 5, 10, 20]` km, alrededor del
  anclaje, y se ordena por distancia.
- **Nivel B, `nearby_relaxed`:** igual que A, pero soltando, en este orden y de
  uno en uno, los filtros "blandos": precio (primero un ±20 %, luego sin
  límite), área, alcobas, baños y garajes, tipo de inmueble. Cada filtro soltado
  se anota en `relaxed`.
- **Nivel C, `same_area`:** sin anclaje, o sin suficientes resultados con
  coordenadas: misma ciudad o departamento (si se conocen), conservando la
  gestión, y ordenado por fecha.
- **Nivel D, `latest`:** último recurso. Los más recientes, primero destacados,
  conservando la gestión si con ella hay resultados; si no, sin ella.

**La gestión (venta/arriendo) es un filtro duro hasta el nivel D.** Nunca
mezcles arriendos en una búsqueda de compra sin decirlo en el aviso.

Todo inmueble sugerido debe cumplir las mismas reglas de visibilidad que el
listado normal. Reutiliza `buildQueryArgs()` para construir cada nivel, para no
duplicar las cláusulas de `homlity_status`/`homlity_available` ni el
`FILTER_PROPERTY_QUERY_ARGS`.

### 4. Distancia y orden

- **Con el índice activo** (`PropertyIndexQuery::isActive()` y
  `PropertyIndexSchema::isReady()`): primero un rectángulo (BETWEEN, para usar
  `KEY geo`), luego la distancia Haversine en SQL sobre `hpi.latitude` y
  `hpi.longitude`, y `ORDER BY distancia ASC`. Hazlo con una consulta propia que
  devuelva `post_id` y `distance_km`, y después pide los posts con
  `post__in` + `orderby => post__in`.
- **Sin índice:** obtén candidatos del rectángulo vía postmeta (máximo 300),
  calcula la distancia en PHP, ordena y corta a `target`, y luego usa
  `post__in`.
- Excluye los inmuebles sin coordenadas válidas de los niveles A y B; sí pueden
  aparecer en C y D.
- Usa `$wpdb->prepare()` en todo el SQL. Nada de interpolar valores.

### 5. Configuración del widget de listado

Añade en `src/Integrations/Shared/PropertyListingControlsTrait.php` (así llega a
Elementor, Divi y WPBakery) y en `src/Listing/ListingConfig.php` (defaults,
`fromSettings`, `fromShortcode` y `toArray`/atributos `data-*` para AJAX):

- `nearby_suggestions` (switch, **activado por defecto**): "Sugerir inmuebles
  cercanos cuando no hay resultados".
- `nearby_radii_km` (texto, por defecto `1,2,5,10,20`).
- `nearby_notice` (texto). Por defecto: "No encontramos inmuebles en
  {lugar}. Te mostramos opciones cercanas." Admite `{lugar}` y `{radio}`.
- `nearby_show_distance` (switch, activado): muestra en la tarjeta "a 850 m" o
  "a 2,4 km".
- Controles de estilo mínimos para el aviso (fondo, texto, borde), en la
  pestaña de estilo, siguiendo el patrón del trait.

El shortcode debe aceptar los mismos ajustes (`nearby_suggestions="no"` para
desactivarlo).

### 6. Coordenadas del barrio y de la ciudad (admin)

- En las pantallas de edición de términos de `property_neighborhood` y
  `property_city`, añade campos Latitud/Longitud (`_homlity_latitude`,
  `_homlity_longitude`) y un botón "Obtener de la dirección" que use el endpoint
  REST de geocodificación que ya existe, desde el admin y nunca en el frontend.
- Valida rangos (−90..90, −180..180) y guarda `null` si el valor es inválido.

### 7. Integración en el flujo existente

- `ListingRenderer::render()`: tras el `WP_Query` principal, llama a
  `suggest()`. Si devuelve resultado, pasa a la plantilla `query` = la de
  sugerencias y un nuevo argumento `suggestion` (nivel, anclaje, radio,
  distancias, filtros relajados). **No** pises `rememberQueryTotal()` con el
  total de las sugerencias.
- `templates/parts/property-listing.php` y `property-listing-bootstrap.php`:
  - aviso encima de la grilla (`.property-listing__suggestion`, con
    `role="status"`), con el texto según el nivel. Por ejemplo, para el nivel D:
    "No encontramos coincidencias. Estos son los inmuebles más recientes.";
  - contador: "0 inmuebles en Chapinero · 8 opciones cercanas", nunca "8
    inmuebles encontrados";
  - **sin paginación** en el bloque de sugerencias;
  - la distancia por tarjeta, pasada a `property-card.php` como opción, sin
    romper plantillas sobrescritas por el tema (el parámetro tiene que ser
    opcional);
  - el mapa muestra las sugerencias (`getMapData()`) y, si es posible, un
    marcador distinto en el anclaje.
- `PropertyAjaxService::handle()`: misma lógica. La respuesta añade
  `suggestion` (nivel, texto del aviso ya traducido, radio, distancias) y
  `total` sigue siendo el de la búsqueda real (0).
  `assets/js/property-listing.js` pinta el aviso y oculta la paginación cuando
  llega `suggestion`.
- `PropertyResultsTitleWidget` (los 3 constructores): cuando el total real es 0
  y las sugerencias están activas, el título dice "Inmuebles cerca de
  {lugar}" en lugar de "0 inmuebles…".
- `SearchRobotsService`: **sin cambios de comportamiento**. Una búsqueda sin
  coincidencias sigue siendo `noindex` aunque muestre sugerencias, para no
  indexar páginas de "barrio" con contenido de otro barrio. Añade un test que lo
  fije.
- `templates/archive-property.php` (plantilla clásica): fuera de alcance, salvo
  que el cambio sea trivial. Si no lo tocas, dilo en el resumen.

### 8. Extensibilidad (en `src/Developer/Support/Hooks.php`, con `@since` y PHPDoc)

- Filtro `homlity/search/nearby_suggestions_enabled` (bool, $params).
- Filtro `homlity/search/nearby_radii` (float[], $params).
- Filtro `homlity/search/nearby_anchor` (anclaje|null, $params), para que un
  tema pueda dar sus propias coordenadas.
- Acción `homlity/search/nearby_suggestions_shown` ($level, $params, $postIds),
  para analítica.

### 9. Rendimiento

- Como mucho, una consulta de anclaje (cacheada) más una por radio o nivel
  probado. Corta en cuanto se alcanza `target`.
- Las consultas de prueba usan `fields => ids` y `no_found_rows => true`.
- No añadas trabajo cuando la búsqueda principal sí tiene resultados: el coste
  extra debe ser cero en ese caso.

## Restricciones

- PHP 8.0 como mínimo. `declare(strict_types=1)` en archivos nuevos, tipado
  completo, `if (!defined('ABSPATH')) { exit; }`, PHPDoc con `@since`.
  Comentarios que expliquen **por qué**, en el mismo idioma y estilo que el
  código que los rodea (ver `CONTRIBUTING.md`).
- Textos visibles traducibles con el text domain `homlity-real-estate`.
- No cambies el comportamiento cuando hay resultados. No cambies las URL SEO
  (`/gestion/…/ciudad/…/barrios/…`) ni los parámetros GET existentes.
- No rompas plantillas que un tema haya sobrescrito: los nuevos argumentos de
  plantilla son opcionales y con valor por defecto.
- No toques el modo `related_current` ni `RelatedPropertiesQueryBuilder`.

## Pruebas obligatorias

Las pruebas no necesitan WordPress (ver `tests/bootstrap.php`,
`tests/Support/WpStubs.php`, `tests/Support/wp-functions.php` y
`tests/Support/FakeSqlEngine.php`). Amplía los stubs si hace falta.

- `tests/Unit/Search/NearbySuggestionServiceTest.php`:
  - con resultados en la búsqueda principal devuelve `null` y no hace
    consultas extra;
  - el anclaje sale del term meta del barrio, luego del centroide, luego de la
    ciudad y luego de la ubicación base;
  - los radios crecen hasta reunir `target`, y el orden es por distancia
    ascendente;
  - se conserva la gestión hasta el nivel D y `relaxed` lista lo que se soltó;
  - los inmuebles sin coordenadas no salen en A y B;
  - en la página 2 o superior no se sugiere nada;
  - con la opción desactivada (ajuste o filtro) devuelve `null`;
  - mientras exista un inmueble visible, el resultado nunca está vacío.
- Test de la Haversine con un par de distancias conocidas en Bogotá (±1 %).
- Tests de plantilla: aviso, contador "0 … · N opciones cercanas", sin
  paginación, distancia en la tarjeta.
- Test de AJAX: la respuesta incluye `suggestion` y `total` sigue en 0.
- Test de robots: una búsqueda vacía con sugerencias sigue siendo `noindex`.
- Jest (`tests/js/property-listing.test.js`): el aviso se pinta y la
  paginación se oculta cuando la respuesta trae `suggestion`.

Ejecuta `composer test` y `npm run test:js` y deja ambas suites en verde.

## Entregables

1. Lista de archivos creados y modificados, con una línea de por qué cada uno.
2. Código y pruebas.
3. Documentación en `docs/developers/` (hooks nuevos, ajustes del widget,
   atributos del shortcode y cómo se elige el anclaje).
4. Entrada en `CHANGELOG.md`.
5. Un resumen final que diga explícitamente qué quedó fuera de alcance, y
   cualquier supuesto que hayas tenido que tomar.
