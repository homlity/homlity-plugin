<?php

declare(strict_types=1);

namespace Homlity\PluginInmobiliario\Tests\Unit\Integrations\CF7;

use Homlity\PluginInmobiliario\Integrations\CF7\CF7IntegrationService;
use Homlity\PluginInmobiliario\Tests\Support\TestCase;

final class CF7IntegrationServiceTest extends TestCase
{
    public function testElPanelV2DelCodigoIncluyeLasPartesQueEsperaCF7(): void
    {
        $service = new CF7IntegrationService();
        $method = new \ReflectionMethod($service, 'renderTagGeneratorPanelV2');
        $method->setAccessible(true);

        ob_start();
        $method->invoke($service, [
            'content' => 'tag-generator-panel-homlity_property_code',
        ], false);
        $html = (string) ob_get_clean();

        self::assertMatchesRegularExpression(
            '/<select[^>]+data-tag-part="basetype"[^>]*>.*value="homlity_property_code"/s',
            $html
        );
        self::assertStringContainsString('data-tag-part="name"', $html);
        self::assertStringContainsString('data-tag-part="option"', $html);
        self::assertStringContainsString('data-tag-option="post_id:"', $html);
        self::assertMatchesRegularExpression(
            '/<button[^>]+type="button"[^>]+data-taggen="insert-tag"[^>]*>/',
            $html
        );
    }

    public function testElPanelVisibleUsaValueParaLaEtiquetaYNoUnaOpcion(): void
    {
        $service = new CF7IntegrationService();
        $method = new \ReflectionMethod($service, 'renderTagGeneratorPanelV2');
        $method->setAccessible(true);

        ob_start();
        $method->invoke($service, [
            'content' => 'tag-generator-panel-homlity_property_code_display',
        ], true);
        $html = (string) ob_get_clean();

        self::assertStringContainsString('data-tag-part="value"', $html);
        self::assertStringNotContainsString('data-tag-option="label:"', $html);
        self::assertStringContainsString('value="homlity_property_code_display"', $html);
    }

    public function testLaEtiquetaVisiblePrefiereElPrimerValorDelTagV2(): void
    {
        $tag = new class {
            public string $name = 'property_code_display';
            /** @var string[] */
            public array $values = ['Código personalizado:'];

            public function get_option(string $name, string $type = '', bool $single = false): string
            {
                return $name === 'label' ? 'Etiqueta antigua:' : '';
            }
        };

        $html = (new CF7IntegrationService())->renderDisplayTag($tag);

        self::assertStringContainsString('>Código personalizado:</span>', $html);
        self::assertStringNotContainsString('Etiqueta antigua:', $html);
    }
}
