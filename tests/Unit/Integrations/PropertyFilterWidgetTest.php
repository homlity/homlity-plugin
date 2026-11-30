<?php

declare(strict_types=1);

namespace Homlity\PluginInmobiliario\Tests\Unit\Integrations;

use Homlity\PluginInmobiliario\Listing\FilterMultipleFields;
use Homlity\PluginInmobiliario\Listing\FilterPlaceholders;
use Homlity\PluginInmobiliario\Services\PropertyTaxonomies;
use Homlity\PluginInmobiliario\Services\TemplateService;
use Homlity\PluginInmobiliario\Tests\Support\TestCase;
use Homlity\PluginInmobiliario\Tests\Support\WpStubs;

final class PropertyFilterWidgetTest extends TestCase
{
    public function testElPlaceholderDePalabraClaveSePuedeConfigurar(): void
    {
        $html = $this->render($this->keywordOnlySettings([
            'keyword_placeholder' => 'Busca por código & ciudad',
        ]));

        self::assertStringContainsString(
            'placeholder="Busca por código &amp; ciudad"',
            $html
        );
    }

    public function testElPlaceholderPredeterminadoSigueSiendoBuscar(): void
    {
        self::assertStringContainsString(
            'placeholder="Buscar"',
            $this->render($this->keywordOnlySettings())
        );
    }

    public function testLosTresConstructoresExponenLaConfiguracion(): void
    {
        foreach (['Elementor', 'Divi', 'WPBakery'] as $integration) {
            $source = (string) file_get_contents(sprintf(
                '%ssrc/Integrations/%s/Widgets/PropertyFilterWidget.php',
                HOMLITY_PLUGIN_PATH,
                $integration
            ));

            self::assertStringContainsString(
                'FilterPlaceholders::definitions()',
                $source,
                sprintf('Faltan los controles de placeholders en %s.', $integration)
            );
        }
    }

    public function testCadaCampoTieneSuControlDePlaceholder(): void
    {
        $toggles = array_column(FilterPlaceholders::definitions(), 'toggle');

        foreach (['show_keyword', 'show_category', 'show_operation', 'show_type', 'show_tag', 'show_country', 'show_state', 'show_city', 'show_locality', 'show_neighborhood', 'show_nearby', 'show_price', 'show_area', 'show_bedrooms', 'show_bathrooms', 'show_parking'] as $toggle) {
            self::assertContains($toggle, $toggles, sprintf('Falta placeholder para %s.', $toggle));
        }
    }

    public function testLosPlaceholdersDeRangosSePuedenConfigurar(): void
    {
        $html = $this->render($this->keywordOnlySettings([
            'show_price' => 'yes',
            'show_area' => 'yes',
            'placeholder_price_min' => 'Desde $',
            'placeholder_price_max' => 'Hasta $',
            'placeholder_area_min' => 'm² desde',
        ]));

        self::assertStringContainsString('placeholder="Desde $"', $html);
        self::assertStringContainsString('placeholder="Hasta $"', $html);
        self::assertStringContainsString('placeholder="m² desde"', $html);
        self::assertStringContainsString('placeholder="Área máx."', $html);
    }

    public function testElPrimerOptionDeLosSelectsSePuedeConfigurar(): void
    {
        $html = $this->render($this->keywordOnlySettings([
            'show_bedrooms' => 'yes',
            'show_bathrooms' => 'yes',
            'placeholder_bedrooms' => 'Alcobas',
            'placeholder_bathrooms' => '   ',
        ]));

        self::assertStringContainsString('<option value="">Alcobas</option>', $html);
        self::assertStringContainsString('<option value="">Baños</option>', $html);
    }

    public function testElBuscadorDeLasListasSePuedeConfigurar(): void
    {
        $html = $this->render($this->keywordOnlySettings([
            'placeholder_options_search' => 'Escribe para filtrar',
        ]));

        self::assertStringContainsString('data-search-placeholder="Escribe para filtrar"', $html);
    }

    public function testLabelModeAndDefaultClasses(): void
    {
        $default = $this->render($this->keywordOnlySettings());
        self::assertStringNotContainsString('<label', $default);
        self::assertStringContainsString('property-listing property-filter-widget property-filter-widget--labels-hidden', $default);
        self::assertStringContainsString('class="property-listing__filters"', $default);
        self::assertStringContainsString('class="property-listing__filter-input"', $default);
        foreach (['label', 'outside'] as $mode) {
            $html = $this->render($this->keywordOnlySettings(['field_label_mode' => $mode, 'show_price' => 'yes', 'show_area' => 'yes']));
            self::assertStringContainsString('<label class="property-listing__filter-label" for="homlity-filter-s">Buscar</label>', $html);
            self::assertStringNotContainsString('property-filter-widget--labels-hidden', $html);
            self::assertStringContainsString('aria-label="Precio mínimo"', $html);
            self::assertStringContainsString('aria-label="Área máxima (m²)"', $html);
        }
        self::assertStringNotContainsString('<label', $this->render($this->keywordOnlySettings(['field_label_mode' => 'placeholder'])));
    }

    /**
     * Ciudad, barrio y el resto de campos de términos eligen una sola opción
     * hasta que el editor activa la selección múltiple de ese campo.
     */
    public function testLosCamposDeTerminosEligenUnaSolaOpcionPorDefecto(): void
    {
        WpStubs::setTerm(45, PropertyTaxonomies::TAXONOMY_CITY, 'bogota', 'Bogotá');
        WpStubs::setTerm(60, PropertyTaxonomies::TAXONOMY_NEIGHBORHOOD, 'chapinero', 'Chapinero');
        WpStubs::setTerm(70, PropertyTaxonomies::TAXONOMY_STATE, 'cundinamarca', 'Cundinamarca');

        $html = $this->render($this->keywordOnlySettings(['show_city' => 'yes', 'show_neighborhood' => 'yes', 'show_state' => 'yes']));

        foreach (['ciudad', 'barrios', 'departamento'] as $name) {
            self::assertMatchesRegularExpression('/<select\s+name="' . $name . '"/', $html, $name);
            self::assertStringNotContainsString('name="' . $name . '[]"', $html, $name);
        }
        self::assertStringNotContainsString(' multiple ', $html);
    }

    public function testCadaCampoPuedeActivarLaSeleccionMultiple(): void
    {
        WpStubs::setTerm(45, PropertyTaxonomies::TAXONOMY_CITY, 'bogota', 'Bogotá');
        WpStubs::setTerm(60, PropertyTaxonomies::TAXONOMY_NEIGHBORHOOD, 'chapinero', 'Chapinero');
        WpStubs::setTerm(80, PropertyTaxonomies::TAXONOMY_OPERATION, 'venta', 'Venta');

        $html = $this->render($this->keywordOnlySettings([
            'show_city' => 'yes',
            'show_neighborhood' => 'yes',
            'show_operation' => 'yes',
            'multiple_city' => 'yes',
            'multiple_neighborhood' => '',
            'multiple_operation' => 'yes',
        ]));

        self::assertMatchesRegularExpression('/<select\s+name="ciudad\[\]"/', $html);
        self::assertMatchesRegularExpression('/<select\s+name="gestion\[\]"/', $html, 'el interruptor que ya existía sigue funcionando');
        self::assertMatchesRegularExpression('/<select\s+name="barrios"/', $html, 'cada campo es independiente');
    }

    public function testLaLocalidadTambienEligeUnaOVarias(): void
    {
        $localidad = (object) ['ID' => 5, 'post_name' => 'usaquen', 'post_title' => 'Usaquén'];

        WpStubs::$posts = [[$localidad]];
        $una = $this->render($this->keywordOnlySettings(['show_locality' => 'yes']));
        self::assertStringContainsString('name="localidades" id="localidades"', $una);
        self::assertStringNotContainsString('multiple', $una);

        WpStubs::$posts = [[$localidad]];
        $varias = $this->render($this->keywordOnlySettings(['show_locality' => 'yes', 'multiple_locality' => 'yes']));
        self::assertStringContainsString('name="localidades[]" id="localidades"', $varias);
        self::assertStringContainsString(' multiple data-placeholder="Localidad"', $varias);
    }

    public function testLosTresConstructoresExponenLaSeleccionMultiple(): void
    {
        foreach (['Elementor', 'Divi', 'WPBakery'] as $integration) {
            $source = (string) file_get_contents(sprintf('%ssrc/Integrations/%s/Widgets/PropertyFilterWidget.php', HOMLITY_PLUGIN_PATH, $integration));
            self::assertStringContainsString('FilterMultipleFields::definitions()', $source, $integration);
        }

        $toggles = array_column(FilterMultipleFields::definitions(), 'toggle');
        foreach (['show_category', 'show_country', 'show_state', 'show_city', 'show_locality', 'show_neighborhood', 'show_nearby'] as $toggle) {
            self::assertContains($toggle, $toggles, $toggle);
        }
        self::assertTrue(FilterMultipleFields::enabled(['multiple_city' => 'on'], 'multiple_city'), 'Divi guarda los interruptores como on/off');
        self::assertFalse(FilterMultipleFields::enabled(['multiple_city' => 'off'], 'multiple_city'));
    }

    /** @param array<string,mixed> $settings */
    private function render(array $settings): string
    {
        ob_start();
        TemplateService::includeComponent('property-filter.php', compact('settings'));

        return (string) ob_get_clean();
    }

    /** @param array<string,mixed> $overrides */
    private function keywordOnlySettings(array $overrides = []): array
    {
        return array_merge([
            'show_keyword' => 'yes',
            'show_category' => '',
            'show_operation' => '',
            'show_type' => '',
            'show_tag' => '',
            'show_country' => '',
            'show_state' => '',
            'show_city' => '',
            'show_locality' => '',
            'show_neighborhood' => '',
            'show_nearby' => '',
            'show_price' => '',
            'show_area' => '',
            'show_bedrooms' => '',
            'show_bathrooms' => '',
            'show_parking' => '',
            'mobile_sidebar_enabled' => '',
            'show_reset' => '',
        ], $overrides);
    }
}
