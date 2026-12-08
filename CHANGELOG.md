# Changelog

Todos los cambios relevantes de **Homlity Real Estate** se documentan en este
archivo.

El formato sigue [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y
el versionado sigue [Semantic Versioning](https://semver.org/lang/es/).

La Developer API se versiona por separado. Ver
[SemVer](docs/developers/versioning/semver.md).

---

## [Sin publicar]

### Added

- Botones claros para descargar o ver el brochure del inmueble en la ficha técnica y las pestañas multimedia, con etiqueta configurable en Elementor y enlace corto en el PDF.

### Fixed

- El brochure ya no se muestra como una URL cruda: los PDF incluyen `download` y los enlaces externos se presentan como «Ver brochure».

### Changed

- La búsqueda por palabra clave del índice incluye ciudad y barrio en `search_text` por defecto; se puede desactivar con el filtro `homlity/search/index_location_terms`.
- El orden por precio coloca los valores `0` o `NULL` al final, tanto ascendente como descendente.

---

## [2.10.10] - 2026-12-07

### Fixed

- El visor de fotos 360 ya no falla por CORS cuando el navegador tenía la imagen en caché. Pannellum pide la panorámica con el parámetro `homlity_cors=1`, salvo en URLs firmadas (`X-Amz-Signature=` o `Signature=`); el `data-panorama-url` del HTML no cambia.
- Los colores de personalización del consignador de inmuebles (principal, secundario, fondo y texto) ya se aplican en el formulario público. El contenedor interno del shadow DOM volvía a declarar los colores de fábrica y tapaba los del administrador. Los colores se aplican también durante la carga y el CSS del formulario se pide con versión para no reutilizar la copia en caché.
- El campo de búsqueda de los select del filtro de inmuebles ya filtra las opciones. El JS las ocultaba con el atributo `hidden`, pero `display: flex` en `.hpf-multi__item` lo anulaba y todas seguían visibles.

---

## [2.9.17] - 2026-10-21

### Fixed

- Renderizador único de la página «Inmueble no disponible» para recuperación, modo legado y búsqueda por código. Selecciona el constructor por los metadatos de la plantilla publicada y usa la plantilla PHP si no se puede renderizar.
- Elementor carga sus estilos, fuentes y CSS del documento antes de imprimir la cabecera; se conserva el HTML del constructor, incluidos estilos en línea e iconos SVG. Se adelanta el registro de ubicaciones de Elementor Pro para sus cabeceras y pies.
- El modo canvas imprime el documento HTML completo, con `wp_head`, `wp_body_open` y `wp_footer`, tanto en páginas retiradas como en fichas de inmueble.

### Added

- Vista previa para editores mediante `?homlity_preview_unavailable={id}`, con HTTP 200 y noindex, enlazada junto al selector de plantilla. Las respuestas públicas conservan su política HTTP y robots; no cambia `RetiredPropertyRecoveryService`.
- Semilla Elementor con aviso, contexto de búsqueda e inmuebles similares. Al actualizar, solo se reemplaza la semilla original intacta (ignorando identificadores aleatorios y la URL del botón, que puede cambiar con el dominio o la página de archivo); los diseños editados se conservan y muestran un aviso descartable si faltan similares.
- Migración única de canvas a diseño del tema únicamente para la semilla original sin editar. Las plantillas nuevas usan el diseño del tema.

### Después del despliegue (manual)

1. Abrir la URL de un inmueble retirado en una ventana privada y comprobar cabecera, estilos e inmuebles similares, también si la cabecera y el pie usan Elementor Pro.
2. Si la plantilla fue editada, añadir `[homlity_unavailable_similar_properties]` y comprobar los shortcodes de aviso y contexto.
3. Purgar la caché de página si se utiliza LiteSpeed, WP Rocket o Cloudflare.

---

## [2.9.16] - 2026-10-21

### Added

- Detector de descripciones duplicadas con una consulta del inventario, normalización del texto y caché de 12 horas (`homlity_dup_groups`), invalidada al guardar un inmueble. Distingue `same_listing` de `copied_text` por dirección o distancia inferior a 30 m y coincidencia de área, habitaciones y baños; los campos físicos ausentes no demuestran equivalencia.
- Detección de conflictos entre el tipo asignado y el extracto/contenido, con sinónimos ajustables mediante `homlity_property_type_keywords`.
- Comando `wp homlity duplicates --format=table|json|csv` y columna «Calidad del texto» con avisos y enlaces a las fichas hermanas en administración. No modifica datos ni consolida inmuebles.
- Resúmenes factuales en `llms.txt`, configurables con `ai_llms_structured_summary` (activo por defecto) en SEO & GEO. Incluyen referencia, datos disponibles y hasta 20 palabras del extracto; omiten el extracto si contradice el tipo estructurado. Cuando falta código, la referencia usa el ID.
- `/llms-full.txt` enlaza a los hermanos de grupos `same_listing` y omite la descripción si hay conflicto de tipo. Las meta descriptions automáticas de fichas duplicadas usan el resumen, respetando las descripciones manuales de Rank Math y la recuperación de inmuebles no disponibles.

### Fixed

- La detección física descarta direcciones normalizadas distintas aunque coincidan las coordenadas y las medidas (por ejemplo, AP 1102 y AP 1002 del mismo edificio). Las coordenadas solo sirven de respaldo si falta alguna dirección y no hay dos códigos distintos; una dirección coincidente sigue permitiendo publicaciones de venta y arriendo con códigos diferentes.
- Los conflictos de tipo se buscan solo en extracto y contenido: un título generado como «Oficina en Pie de la Popa» ya no oculta el texto «Casa amplia». Sin extracto ni contenido no se informa un conflicto.
- Los resúmenes omiten área, habitaciones y baños cuando su valor es cero o negativo.
- La caché de duplicados se invalida también después de eliminar un `property` y en los eventos finales de creación/actualización, con metas y taxonomías ya persistidas por el upsert del CRM. Borrar otros tipos de contenido no invalida esta caché.

### Comprobación en producción (manual)

- Ejecutar `wp homlity duplicates` para comprobar los pares y el caso Pie de la Popa; ese inventario no existe en la base local. Revisar las líneas de `/llms.txt` y `/llms-full.txt` después de regenerar cualquier caché externa.
- Corregir los duplicados y los textos contradictorios también en el CRM de origen. La consolidación asistida corresponde a la Fase 4.

---

## [2.9.15] - 2026-10-21

### Fixed

- Las etiquetas de precios respetan los nombres configurados de gestión (por ejemplo, «Alquiler»); las cards y el componente de gestión/precios reconocen también alquiler y renta sin mostrar precios de venta residuales.
- Fix: las cards de inmuebles en Arriendo/Venta muestran ambos precios y la administración asociada al arriendo.
- Las galerías, fichas técnicas y lectores compartidos respetan el modo CDN de Homlity Sync y sus URLs separadas de los IDs de adjuntos.
- La detección de búsquedas vacías consulta los inmuebles con los criterios del listado cuando el archivo usa una página configurada; la decisión de robots se calcula una sola vez por petición.
- Sitemap único: Homlity deja de generar e insertar sitemaps propios; delega en Rank Math, Yoast o el sitemap core de WordPress. Las URLs antiguas `homlity-search-sitemap.xml` y `homlity-properties-sitemap[-N].xml` redirigen con 301 al índice activo, incluso antes de regenerar rewrites.
- Los resultados de inmuebles aplican `noindex,follow` y la cabecera `X-Robots-Tag` según los ajustes de filtros y resultados vacíos. Las combinaciones de dos o más segmentos SEO solo son indexables si se activa `seo_index_search`; el archivo y las rutas de un segmento siguen indexables por defecto.
- Se retiran los filtros de sitemap inexistentes y el checkbox `seo_enable_sitemap`, que no tenía efecto. Las opciones antiguas siguen siendo compatibles.

### Added

#### Constructores de páginas

- Widget nuevo en Elementor, **Código del inmueble**: pinta el código con un
  texto antes y otro después —«Código: HOM-880 (ref.)»— y cada parte se
  tipografía por separado. Los espacios que se escriben en «Código: » se
  respetan tal cual; el conjunto acepta fondo, borde y radio para usarlo como
  etiqueta.
- Ese código puede llevar enlace. La opción de WhatsApp arma el mensaje con el
  número que ya atiende al inmueble —la cuenta de la agencia si existe, y si no
  la del asesor— o con uno fijo para ese widget, y el texto del mensaje admite
  los mismos marcadores que los mensajes para compartir ({code}, {title},
  {url}, {price}...). Se puede enlazar todo el texto o solo el código.
- Cuando el inmueble no tiene código se puede escribir un texto de respaldo; si
  se deja vacío, el widget no se pinta en vez de dejar un «Código:» suelto.

### Changed

- `WhatsAppLinkService` gana `buildPropertyLinkWithTemplate()` para armar el
  enlace del inmueble con un mensaje propio, y `advisorPhoneForProperty()` para
  resolver el teléfono del asesor asignado. `buildPropertyLink()` se comporta
  igual que siempre; su tercer parámetro sigue sin usarse y ahora lo dice.

### Después del despliegue (manual)

- Guardar los enlaces permanentes. En Search Console, quitar `homlity-search-sitemap.xml` y `homlity-properties-sitemap.xml` (también sus variantes paginadas si se enviaron).
- En Rank Math → Sitemap, comprobar que el CPT `property` está activo (`pt_property_sitemap`). Entre las taxonomías inmobiliarias conviene dejar solo `property_city`, `property_neighborhood`, `property_type` y `property_operation`; desactivar características, etiquetas, cercanos, país y estado, cuyos archivos aportan poco valor.
- Comprobar que `/sitemap_index.xml` no contiene entradas `homlity-*` y que, para inmuebles, solo incluye `property-sitemap.xml` y las taxonomías elegidas. Sin plugin SEO, revisar `/wp-sitemap.xml`.
- Verificar los 301 de las URLs antiguas, `noindex,follow` en `/inmuebles/gestion/venta/tipo/casa/` y la indexabilidad de `/inmuebles/ciudad/bogota/` con resultados.

---

## [2.9.0] - 2026-08-31

### Added

#### Buscador

- La ubicación base de la inmobiliaria —la que ya se configura en
  **Ajustes → Ubicación base** y usa el editor de inmuebles— ahora puede
  aparecer preseleccionada en el buscador. Si la agencia trabaja en Bogotá, el
  buscador arranca con Bogotá elegida. Aplica a país, departamento, ciudad y
  barrio: se preselecciona cada nivel que esté configurado.
- Se activa con un interruptor nuevo en esa misma sección de ajustes, apagado
  por defecto: los sitios que ya tenían una ubicación base configurada para el
  editor no cambian su buscador hasta que alguien lo pida.
- Es una sugerencia, no una imposición. Si el visitante elige otra ciudad, o
  borra la que venía puesta y busca, se respeta su decisión; la preselección
  solo se aplica a quien llega sin una búsqueda propia.
- El widget de buscador de Elementor incorpora la opción «Ignorar ubicación por
  defecto», para las páginas donde el buscador deba empezar vacío.

#### Asesor del inmueble

- Los dos botones del widget **«Asesor del inmueble»** se pueden estilizar por
  separado. Antes compartían clase, así que cualquier cambio de color, borde o
  tipografía se los aplicaba a los dos a la vez. Ahora hay secciones **«Botón 1»**
  y **«Botón 2»** con tipografía, relleno, radio, fondo, color de texto, sus
  estados hover y borde propios. Lo que se deje sin tocar sigue heredando de la
  sección general «Botones», que no cambia.
- La numeración es la que se ve: «Botón 1» es siempre el primero que aparece en
  la tarjeta, sea el de WhatsApp, el de ver perfil o uno propio.
- Cada botón puede además ponerse a **ancho completo** por su cuenta, o dejar
  que mande el ajuste general.
- Nuevas alineaciones para armar tarjetas centradas: **nombre** del asesor y
  **fila de botones**. La foto ya tenía la suya en «Estilos → Foto».
- El marcado añade también una clase por función —`--whatsapp`, `--profile`,
  `--custom-1`, `--custom-2`— para CSS a medida.
- Aplica igual en Elementor, Divi y WPBakery.

#### Elementor

- Nuevo widget **«Slider hero de inmuebles»**, pensado para la cabecera
  principal de una web inmobiliaria. Cada slide es la foto del inmueble a
  pantalla completa con sus datos encima —gestión, título, ubicación, precio,
  características, código y botones de ficha y WhatsApp—, y todo se activa,
  se ordena y se estiliza desde Elementor.
- Tres diseños en el mismo widget: **hero a pantalla completa**, **dividido**
  —la foto en una mitad y los datos en un panel sólido en la otra, con el lado
  de la imagen configurable— y **carrusel de tarjetas**, que reutiliza la
  tarjeta de inmueble del plugin para secciones tipo «Últimos inmuebles».
  Las opciones de la tarjeta solo aparecen al elegir ese último diseño.
- Los estilos se configuran por dispositivo —computadora, tablet y celular—:
  alto del slide, posición del contenido, ancho y relleno del bloque, espacios,
  radios, tamaño de íconos, flechas y puntos, y las tipografías. En el diseño
  dividido también el ancho de la imagen y de qué lado va, de modo que en
  celular la foto pueda quedar arriba y el panel debajo.
- La consulta se arma con los filtros del propio widget —cantidad, orden
  (incluido aleatorio), solo destacados, y fijar gestión, tipo, categoría,
  ciudad o etiqueta— sobre el mismo servicio de búsqueda que usa el listado,
  así que respeta los inmuebles retirados igual que el resto del plugin.
- Comportamiento configurable del slider: autoplay con pausa al pasar el mouse,
  bucle, transición deslizar o desvanecer, velocidad, flechas y paginación en
  puntos, fracción o barra de progreso. El efecto Ken Burns se desactiva solo
  si el visitante pidió reducir el movimiento.
- La plantilla es sobrescribible desde el tema en
  `homlity-real-estate/parts/property-hero-slider.php`.

### Changed

#### Editor de inmuebles

- La tarjeta **«Ubicación»** ocupa el ancho completo del editor. Estaba en la
  columna lateral de 440 px, donde el mapa y los selectores de país,
  departamento, ciudad y barrio quedaban apretados; ahora latitud y longitud
  van una al lado de la otra y el mapa se ve a ancho completo.
- Las tarjetas **«Etiquetas»** y **«Lugares cercanos»** pasan a compartir su
  propia fila en dos columnas, para que la columna que dejó libre «Ubicación»
  no quede vacía.

#### Reporte de errores

- Los fallos causados por la configuración del sitio dejan de notificarse como
  incidencias. Una instalación sin token del CRM, con credenciales rechazadas o
  con la licencia vencida generaba un error en el panel en cada ejecución
  programada —decenas al día— aunque no hubiera nada que corregir en el código.
  Ahora esos casos se descartan antes de encolarse y solo se reportan defectos
  del plugin: fatales de PHP y fallos de ejecución imprevistos. Los plugins
  pueden afinar la clasificación con el filtro
  `homlity_error_reporter_is_configuration_failure`.
- Los fallos de la contabilidad interna de Action Scheduler tampoco se notifican.
  La librería marca una acción como fallida cuando no logra escribir su cambio de
  estado («Unidentified action …: we were unable to mark this action as having
  completed»), algo que sucede después de ejecutar el trabajo, cuando otro runner
  concurrente ya lo completó o la limpieza borró la fila: el trabajo no se pierde
  y no hay defecto que corregir. Los errores de base de datos reales de la cola
  se siguen reportando. Filtro: `homlity_error_reporter_is_scheduler_noise`.

### Fixed

#### Biblioteca multimedia

- Las imágenes con el mismo nombre base y distinta extensión ya no comparten
  los archivos WebP/AVIF producidos por plugins de optimización. Antes,
  `1.webp` y `1.jpg` eran nombres válidos para WordPress, pero ambos podían
  terminar en `1.avif` o `1.webp`; la segunda carga sobrescribía la foto del
  primer inmueble. La unicidad ahora se comprueba entre todos los formatos de
  imagen antes de guardar el archivo.

#### Simulador de arriendo

- **La cuota de administración no aparecía por ningún lado de la tabla.** La
  comisión y el seguro sí se cobraban sobre ella —viene así configurado por
  defecto—, pero se restaban de un total de ingresos donde esa plata nunca
  había entrado. El asesor le enseñaba al propietario una tabla que no cuadraba
  consigo misma: una comisión del 10 % sobre un canon de $1.000.000 salía de
  $130.000 sin explicación a la vista.
- Ahora la administración entra por **ingresos** —el arrendatario la paga junto
  con el canon— y sale por **descuentos**, girada a la copropiedad. Cada columna
  suma exactamente lo que enseña.
- **El neto a recibir por el propietario no cambia**, ni con IVA, ni con
  retenciones, ni con gastos bancarios: la administración entra y sale por el
  mismo valor. Ningún simulador ya publicado da un resultado distinto.

#### Descripción del inmueble

- **El formato del texto se perdía en la vista pública.** El widget
  «Descripción completa» aplicaba su tipografía escribiéndola encima de cada
  etiqueta del texto —`strong`, `em`, `h1`–`h6`, `li`, `a`, `blockquote`—, así
  que el peso elegido en el constructor aplastaba las negritas, el estilo
  enderezaba las cursivas y el tamaño dejaba los títulos con el cuerpo de un
  párrafo. Ahora la tipografía cuelga del contenedor y cada etiqueta hereda lo
  suyo: la descripción se ve con el formato con el que se escribió.
- El color del texto se sigue aplicando etiqueta por etiqueta, a propósito: los
  enlaces traen el suyo del tema y no lo heredan. Los sitios que ya lo tenían
  configurado no cambian.
- Se añade una base mínima para las listas y las negritas dentro de la
  descripción, para los temas que las quitan de raíz.
- Aplica a los tres constructores: Elementor, WPBakery y Divi.

#### Ordenamiento de los listados

- **«Más recientes» salía desordenado.** La sincronización crea los inmuebles
  por lotes, así que decenas comparten el mismo segundo. Dentro de cada grupo
  el orden lo decidía la base de datos, y salía justo al revés de lo esperado:
  el último inmueble que había entrado quedaba de último. Ahora todos los
  órdenes desempatan por el inmueble más nuevo, y al pasar de página ya no
  pueden salir fichas repetidas ni saltarse otras.
- **«Nombre A–Z» devolvía Z–A.** Ningún sitio manda la dirección del orden
  —ni el desplegable, ni el shortcode, ni ninguno de los tres maquetadores— así
  que se aplicaba el descendente por defecto. Ya ordena alfabéticamente.
- El archivo de inmuebles tenía los mismos fallos por su cuenta, incluido el
  orden por fecha de modificación.

#### Orden por precio

- **«Precio: mayor a menor» y «menor a mayor» ya ordenan de verdad los listados
  mixtos.** Todo el listado se ordenaba por el precio de *venta*, y los
  arriendos lo tienen en 0: empataban entre sí y salían en el orden interno de
  la base de datos, mientras sus fichas imprimían el canon de arriendo. En un
  listado con venta y arriendo —lo normal en el widget **«Listado de
  inmuebles»**, que no filtra gestión— el bloque de arriendos se veía
  completamente desordenado.
- Ahora cada inmueble se ordena por el precio que imprime su propia ficha:
  el de venta y, si no lo tiene, el de arriendo.
- Un inmueble sin metadato de precio ya no desaparece del listado al ordenar
  por precio: se va al final. Antes la consulta lo excluía.
- Los empates se rompen por un criterio estable, así que al pasar de página ya
  no pueden salir fichas repetidas ni saltarse otras.
- Cuando hay búsqueda por palabra clave, la relevancia sigue mandando sobre el
  precio: buscar un código lo sigue poniendo primero.
- Aplica al widget de listado (Elementor, Divi y WPBakery), al shortcode, al
  buscador AJAX, al hero slider y al archivo de inmuebles, que tenía el mismo
  fallo por su cuenta.

---

## [2.8.0] - 2026-08-23

**Developer API 1.0.0.** Homlity Real Estate pasa a exponer una API pública y
estable sobre la que se pueden construir extensiones externas sin modificar el
núcleo.

**Sin cambios que rompan compatibilidad.** Ninguna clase, función, hook,
opción, metadato ni tabla existente ha cambiado de nombre, de firma o de
comportamiento.

### Added

#### Developer API

- Nuevo namespace público **`Homlity\Developer\`**, mapeado a `src/Developer/`.
  Es el único namespace del que una extensión externa debe depender; todo lo
  demás es interno.
- Nueva constante `HOMLITY_API_VERSION` (`1.0.0`) y `HOMLITY_DEVELOPER_NAMESPACE`.

#### Actions

Doce acciones públicas, todas declaradas como constantes en
`Homlity\Developer\Support\Hooks`:

- `homlity/loaded` — el núcleo terminó de registrar sus servicios.
- `homlity/extensions/register` — ventana de registro de extensiones.
- `homlity/extension/registered` — una extensión concreta arrancó.
- `homlity/extension/failed` — una extensión fue rechazada o falló al arrancar.
- `homlity/extensions/registered` — todas las extensiones arrancaron.
- `homlity/initialized` — post types, taxonomías y reescrituras listos.
- `homlity/property/created` — se creó un inmueble, con todo ya escrito.
- `homlity/property/updated` — se actualizó un inmueble, con el diff de campos.
- `homlity/property/deleted` — un inmueble va a borrarse, y todavía se puede leer.
- `homlity/property/synchronized` — un origen externo escribió un inmueble.
- `homlity/property/status_changed` — cambió el estado de publicación.
- `homlity/property/images_changed` — cambió la galería.

Los eventos de inmueble se disparan **después** de escribir post, metadatos,
taxonomías, galería y asesor, nunca a mitad. Es la diferencia con `save_post`,
que dispara antes de que Homlity haya escrito nada de eso.

#### Filters

- `homlity/property/normalized` — la carga canónica antes de guardarse. Corre
  antes de la validación, de modo que un filtro puede completar un campo
  obligatorio que el CRM omitió.
- `homlity/property/data` — los datos con los que se construye un `Property`.
- `homlity/property/query_args` — los argumentos de `WP_Query` de la búsqueda y
  los listados.
- `homlity/extension/is_compatible` — si una extensión se considera compatible.

#### Clases

- `Homlity\Developer\Homlity` — la fachada de toda la API.
- `Homlity\Developer\Api` — versiones y comprobaciones de entorno.
- `Homlity\Developer\Extension\ExtensionRegistry` — censo de extensiones.
- `Homlity\Developer\Extension\Requirements` — requisitos declarativos.
- `Homlity\Developer\Models\Property` — la representación estable de un inmueble.
- `Homlity\Developer\Models\Money` — importe con moneda.
- `Homlity\Developer\Models\Location` — ubicación, con la dirección oculta
  respetada.
- `Homlity\Developer\Models\Image` — una imagen de la galería.
- `Homlity\Developer\Models\Agent` — el asesor.
- `Homlity\Developer\Events\PropertyContext` — quién escribió y por qué.
- `Homlity\Developer\Events\PropertyChanges` — qué campos cambiaron.
- `Homlity\Developer\Services\PropertyRepository` — buscar inmuebles.
- `Homlity\Developer\Support\Hooks` — nombres de hook como constantes.
- `Homlity\Developer\Support\Deprecated` — mecanismo de deprecación.

#### Interfaces

- `Homlity\Developer\Contracts\ExtensionInterface` — el contrato de una
  extensión.
- `Homlity\Developer\Contracts\PropertySyncProviderInterface` — publica bajo el
  namespace estable el contrato de sincronización bajo demanda que el plugin
  envía desde la 2.4.
- `Homlity\Developer\Contracts\CrmAdapterInterface` — íd. para el contrato de
  adaptadores de CRM, en uso desde la 2.6.

Las implementaciones existentes de los contratos internos siguen funcionando
sin cambios: los públicos los extienden, no los sustituyen.

#### Helpers globales

`homlity_version()`, `homlity_api_version()`, `homlity_is_available()`,
`homlity_is_version_supported()`, `homlity_extensions()`,
`homlity_register_extension()`, `homlity_properties()`,
`homlity_get_property()`.

Se cargan antes de `plugins_loaded` para que un plugin que se cargue después
pueda llamarlos desde su propio arranque.

#### Sistema de extensiones

- Registro de extensiones con validación de slug, detección de duplicados,
  comprobación de requisitos y aislamiento de errores: una extensión que lanza
  al arrancar se convierte en un fallo reportado, no en un sitio caído.
- Requisitos declarativos por versión de Homlity, de la API, de PHP, de
  WordPress y por plugins activos, con motivos legibles en castellano.

#### Documentación

- `docs/developers/` — 24 documentos: introducción, requisitos, instalación,
  arquitectura, guía de extensiones, referencia completa de la API, modelo
  `Property`, integración, SDKs, versionamiento y open source.
- `docs/examples/basic-extension/` — extensión de ejemplo funcional, con
  pruebas automatizadas que la ejecutan en cada cambio del plugin para que no
  se quede atrás de la documentación.
- `docs/architecture/current-architecture.md` y
  `docs/architecture/extensibility-audit.md` — documentación interna.
- `README.md`, `CONTRIBUTING.md`, `SECURITY.md` y este `CHANGELOG.md`.

### Changed

- `PropertyUpsertService::upsert()` acepta un segundo parámetro opcional
  `$origin`, que describe quién escribe para que los hooks públicos puedan
  distinguir una sincronización de CRM de una consignación. Las llamadas
  existentes siguen funcionando: el valor por defecto es `'crm'`.
- La cabecera del plugin declara ahora `Requires at least: 5.8` y
  `Requires PHP: 8.0`.
- Las pruebas usan la versión real de la cabecera del plugin en lugar de la
  cadena `'test'`, que no era comparable con `version_compare()`.

### Fixed

- **Requisitos declarados inconsistentes.** `composer.json` exigía PHP ≥ 8.0,
  `readme.txt` decía PHP 7.4 y la cabecera del plugin no declaraba ninguno de
  los dos. Un sitio con PHP 7.4 podía instalar el plugin y romperse. Los tres
  dicen ahora PHP 8.0 y WordPress 5.8.
- **`.gitignore` incompleto.** No incluía `node_modules/`, `.env` ni
  `.DS_Store`, y listaba `composer.lock` pese a estar versionado. Corregido.
  (El contenido de `node_modules` ya versionado sigue en el índice: sacarlo es
  un commit destructivo que corresponde decidir al mantenedor. Ver
  [la auditoría](docs/architecture/extensibility-audit.md#a-6--node_modules-está-versionado-en-el-repositorio).)

### Security

- **Los datos personales del propietario no salen por la API.** El modelo
  `Property` se construye desde una lista blanca de metadatos, de modo que
  `_property_contact_*`, `_property_identification`, las banderas
  `_consignment_*` y el `_property_sync_payload` —que puede contener tokens del
  CRM— no llegan a las extensiones. Un metadato añadido en el futuro tampoco
  puede colarse sin que alguien lo decida.
- **El diff tampoco los transporta.** `PropertyChanges` excluye explícitamente
  esos campos, para que un hook del ciclo de vida no pueda convertirse en una
  fuga de datos.
- **La dirección oculta sigue oculta.** `Location::getAddress()` devuelve una
  cadena vacía cuando el propietario pidió no publicar la dirección exacta.

Hay pruebas que verifican las tres cosas serializando el modelo y el diff y
comprobando que los valores privados no aparecen.

### Testing

987 pruebas, 3423 aserciones. Las 874 existentes siguen pasando sin
modificación; 113 son nuevas y cubren el registro de extensiones, la
compatibilidad, el modelo `Property`, las acciones y filtros públicos, y la
extensión de ejemplo de la documentación.

### Breaking changes

**NINGUNO.**

---

## [2.7.10] - 2026-08-20

Ver [`readme.txt`](readme.txt) para el detalle de esta y las versiones
anteriores.

## [2.7.9]

### Fixed
- El widget «Destacados por ubicación y tipo» salía sin estilos en la web
  pública: no declaraba la hoja donde vive su CSS y Elementor sólo carga lo que
  cada widget pide.

## [2.7.8]

### Added
- Interruptor «Mostrar en los listados de asesores del sitio» en el perfil de
  cada asesor, con el filtro `homlity_agent_is_publicly_listed`.

### Fixed
- El widget «Asesores con inmuebles disponibles» salía sin estilos en la web
  pública.
- El widget no enseñaba la foto ni el teléfono de los asesores sincronizados
  desde un CRM.

### Changed
- La consulta de asesores del widget pasa a `AvailableAgentsService`, con
  desempate por nombre para que el orden deje de cambiar entre visitas.

## [2.7.7]

### Added
- El botón «Descargar ficha técnica» muestra el progreso mientras se compone el
  PDF.

### Fixed
- Cuando el servidor devolvía una página de error en lugar del PDF, el
  navegador la guardaba con extensión `.pdf`.

## [2.7.1]

### Fixed
- **Crítico.** Cuando WordPress rechazaba el guardado de un inmueble venido de
  un CRM, el servicio escribía metadatos, taxonomías y asesor sobre el post con
  ID 1 del sitio: el `WP_Error` se casteaba a entero antes de comprobarlo, y un
  objeto casteado a entero vale 1.
- La caché del módulo de homologación sólo se invalidaba a medias al escribir.
- En las FAQ automáticas, el valor de administración no heredaba la moneda de
  la venta cuando no tenía una propia.
- La descripción del inmueble insertaba la página entera del constructor con
  Elementor activo. Nuevo filtro `homlity_property_description`.

### Changed
- La ficha técnica en PDF se rehace con el diseño de la ficha del sistema y usa
  el color corporativo de SEO & GEO. Una ficha completa baja de cuatro páginas
  a tres.

### Removed
- El widget «Inmuebles relacionados» de Elementor, Divi y WPBakery. El widget
  «Listado de inmuebles» cubre lo mismo con su modo de consulta «Inmuebles
  relacionados al inmueble de la página». Donde el widget ya esté colocado hay
  que sustituirlo a mano.

## [2.7.0]

### Added
- El botón «Ficha técnica» descarga el PDF, con un control «Acción» para seguir
  abriendo la ficha en el sitio.
- Filtro `homlity_technical_sheet_pdf_available`.
- Origen de consulta «Inmuebles del asesor de la página» en el listado.

### Fixed
- Con Elementor, varias páginas del plugin se servían sin su hoja de estilos.

## [2.6.0]

### Changed
- El perfil público del asesor pasa a `/author/{asesor}/`. La ruta anterior
  `/property-agent/{asesor}/` redirige con 301.

### Added
- Filtros `homlity_agent_profile_use_author_url` y `homlity_user_is_agent`.

## [2.5.0]

### Added
- Ficha técnica editable con Elementor, Divi y WPBakery, servida en
  `/ficha-tecnica/{inmueble}/`.

### Fixed
- El orden «Precio: menor a mayor» no ordenaba nada: WordPress resolvía
  `meta_value_num` contra el filtro de disponibilidad en lugar del precio.
- La búsqueda por código y por palabra clave podía no devolver resultados en
  MySQL 5.7+ con `ONLY_FULL_GROUP_BY`.

---

[No publicado]: https://github.com/homlity/homlity-plugin/compare/v2.8.0...HEAD
[2.8.0]: https://github.com/homlity/homlity-plugin/releases/tag/v2.8.0
[2.7.10]: https://github.com/homlity/homlity-plugin/releases/tag/v2.7.10
## [Unreleased]

- Añadidas sugerencias de inmuebles cercanos para búsquedas sin resultados, con
  radios configurables, aviso accesible, distancia por tarjeta e integración AJAX.
