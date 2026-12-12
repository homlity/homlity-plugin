<?php

declare(strict_types=1);

namespace Homlity\PluginInmobiliario\Tests\Unit\Services;

use Homlity\PluginInmobiliario\Services\PropertyTaxonomies;
use Homlity\PluginInmobiliario\Services\SearchShareMetadata;
use Homlity\PluginInmobiliario\Services\SeoService;
use Homlity\PluginInmobiliario\Tests\Support\TestCase;
use Homlity\PluginInmobiliario\Tests\Support\WpStubs;

/**
 * Lo que muestran WhatsApp y las redes al compartir un enlace de búsqueda.
 *
 * Antes salían la imagen y la URL de la página genérica de resultados (Rank
 * Math toma el primer <img> guardado en el contenido de la página y la
 * canónica sin filtros): inmuebles que no cumplían el filtro compartido.
 */
final class SearchShareMetadataTest extends TestCase
{
    /** @var array<string,mixed> */
    private array $getBackup = [];

    /** @var array<string,mixed> */
    private array $serverBackup = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->getBackup = $_GET;
        $this->serverBackup = $_SERVER;
        $_GET = [];
        WpStubs::$options['blogname'] = 'Inmobiliaria Test';
        WpStubs::$terms[PropertyTaxonomies::TAXONOMY_TYPE][5] = new \WP_Term(5, PropertyTaxonomies::TAXONOMY_TYPE, 'casa', 'Casa');
        WpStubs::$terms[PropertyTaxonomies::TAXONOMY_OPERATION][7] = new \WP_Term(7, PropertyTaxonomies::TAXONOMY_OPERATION, 'venta', 'Venta');
        WpStubs::$terms[PropertyTaxonomies::TAXONOMY_CITY][9] = new \WP_Term(9, PropertyTaxonomies::TAXONOMY_CITY, 'medellin', 'Medellín');
    }

    protected function tearDown(): void
    {
        $_GET = $this->getBackup;
        $_SERVER = $this->serverBackup;
        parent::tearDown();
    }

    /**
     * @param array<string,mixed> $params
     */
    private function share(array $params, int $firstId = 0, int $total = 0, ?array &$seenParams = null): SearchShareMetadata
    {
        return new SearchShareMetadata(
            static fn (): array => $params,
            static function (array $query) use ($firstId, $total, &$seenParams): array {
                $seenParams = $query;
                return [$firstId, $total];
            }
        );
    }

    private function searchPage(string $uri, array $get): void
    {
        WpStubs::$queryVars['homlity_property_archive'] = '1';
        $_SERVER['REQUEST_URI'] = $uri;
        $_GET = $get;
    }

    public function testDescribeLosFiltrosEnTituloYDescripcion(): void
    {
        $this->searchPage('/inmuebles/?tipo=casa&gestion=venta&ciudad=medellin&alcobas=3&precio_max=300000000', [
            'tipo' => 'casa', 'gestion' => 'venta', 'ciudad' => 'medellin', 'alcobas' => '3', 'precio_max' => '300000000',
        ]);
        $share = $this->share(['type' => 5, 'operation' => 7, 'city' => 9, 'bedrooms' => 3, 'price_max' => 300000000], 40, 12);

        $this->assertSame('Casa en Venta en Medellín · desde 3 alcobas | Inmobiliaria Test', $share->title());
        $this->assertSame(
            '12 inmuebles encontrados en Inmobiliaria Test. Desde 3 alcobas, precio hasta $300.000.000.',
            $share->description()
        );
    }

    /** La foto debe ser la del primer inmueble que cumple el filtro. */
    public function testLaImagenEsLaDelPrimerResultadoDeLaBusqueda(): void
    {
        $this->searchPage('/inmuebles/?tipo=casa', ['tipo' => 'casa']);
        WpStubs::setPostMeta(40, ['_property_gallery' => ['https://cdn.test/casa-40.jpg']]);
        $seen = null;
        $share = $this->share(['type' => 5], 40, 3, $seen);

        $this->assertSame('https://cdn.test/casa-40.jpg', $share->imageUrl());
        $this->assertSame(1, $seen['per_page']);
        $this->assertSame(1, $seen['page']);
    }

    public function testLaUrlConservaLosFiltrosYDescartaLoDemas(): void
    {
        $this->searchPage('/inmuebles/?tipo=casa&utm_source=wa&pagina=3', [
            'tipo' => 'casa',
            'localidades' => ['norte', 'sur'],
            'utm_source' => 'wa',
            'pagina' => '3',
            'precio_min' => '',
        ]);

        $this->assertSame(
            'https://example.test/inmuebles/?tipo=casa&localidades%5B%5D=norte&localidades%5B%5D=sur',
            $this->share([])->url()
        );
    }

    public function testSinResultadosNoInventaUnaImagen(): void
    {
        $this->searchPage('/inmuebles/?tipo=casa', ['tipo' => 'casa']);
        $share = $this->share(['type' => 5], 0, 0);

        $this->assertSame('', $share->imageUrl());
        $this->assertSame('Búsqueda de inmuebles en Inmobiliaria Test.', $share->description());
    }

    public function testUnaPaginaCualquieraConFiltrosEsUnaBusqueda(): void
    {
        WpStubs::$singularPostType = 'page';
        $_GET = ['tipo' => 'casa'];
        $this->assertTrue($this->share([])->isSearchRequest());

        $_GET = [];
        $this->assertFalse($this->share([])->isSearchRequest());
    }

    public function testLaFichaDeUnInmuebleNoEsUnaBusqueda(): void
    {
        WpStubs::$singularPostType = 'property';
        WpStubs::$queryVars['homlity_property_archive'] = '1';
        $_GET = ['tipo' => 'casa'];

        $this->assertFalse($this->share([])->isSearchRequest());
    }

    /** Rank Math/Yoast reciben los datos de la búsqueda, no los de la página. */
    public function testElPluginSeoRecibeLosDatosDeLaBusquedaFiltrada(): void
    {
        $this->searchPage('/inmuebles/?tipo=casa', ['tipo' => 'casa']);
        WpStubs::$currentPageId = 3;
        WpStubs::$singularPostType = 'page';
        WpStubs::setPostMeta(40, ['_property_gallery' => ['https://cdn.test/casa-40.jpg']]);
        $seo = new SeoService($this->share(['type' => 5], 40, 3));

        $this->assertSame('https://cdn.test/casa-40.jpg', $seo->filterSeoPluginImage('https://cdn.test/contenido-viejo.jpg'));
        $this->assertTrue($seo->skipContentImageOnSearch(false));
        $this->assertSame('https://example.test/inmuebles/?tipo=casa', $seo->filterSearchShareUrl('https://example.test/inmuebles/'));
        $this->assertSame('Casa | Inmobiliaria Test', $seo->filterSearchShareTitle('Inmuebles - Inmobiliaria Test'));
        $this->assertSame('3 inmuebles encontrados en Inmobiliaria Test.', $seo->filterSearchShareDescription('Texto de la página'));
    }

    /** Sin filtros se mantienen el título y la URL que el editor configuró. */
    public function testSinFiltrosNoTocaTituloNiUrl(): void
    {
        $this->searchPage('/inmuebles/', []);
        $seo = new SeoService($this->share([], 40, 30));

        $this->assertSame('https://example.test/inmuebles/', $seo->filterSearchShareUrl('https://example.test/inmuebles/'));
        $this->assertSame('Inmuebles - Inmobiliaria Test', $seo->filterSearchShareTitle('Inmuebles - Inmobiliaria Test'));
    }

    public function testFueraDeLasBusquedasNoTocaNada(): void
    {
        WpStubs::$singularPostType = 'page';
        $seo = new SeoService($this->share([], 40, 30));

        $this->assertSame('https://cdn.test/pagina.jpg', $seo->filterSeoPluginImage('https://cdn.test/pagina.jpg'));
        $this->assertFalse($seo->skipContentImageOnSearch(false));
        $this->assertSame('Contacto', $seo->filterSearchShareTitle('Contacto'));
    }
}
