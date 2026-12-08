<?php

declare(strict_types=1);

namespace Homlity\PluginInmobiliario\Tests\Unit\Services;

use Homlity\PluginInmobiliario\Services\TemplateService;
use Homlity\PluginInmobiliario\Tests\Support\TestCase;
use Homlity\PluginInmobiliario\Tests\Support\WpStubs;

final class PropertyBrochureButtonTest extends TestCase
{
    private const POST_ID = 902;

    private function render(array $meta): string
    {
        WpStubs::$postObjects[self::POST_ID] = (object) [
            'ID' => self::POST_ID,
            'post_type' => 'property',
            'post_status' => 'publish',
        ];
        WpStubs::$postTitles[self::POST_ID] = 'Apartamento de prueba';
        WpStubs::$permalinks[self::POST_ID] = 'https://example.test/inmueble/apartamento/';
        WpStubs::setPostMeta(self::POST_ID, $meta);

        ob_start();
        TemplateService::includeComponent('property-technical-sheet.php', [
            'post_id' => self::POST_ID,
            'settings' => [
                'show_hero' => '',
                'show_advisor' => '',
                'show_finance' => '',
                'show_info' => '',
                'show_dimensions' => '',
                'show_description' => '',
                'show_features' => '',
                'show_legal' => '',
            ],
        ]);

        return (string) ob_get_clean();
    }

    public function testPdfMuestraBotonDescargableSinUrlVisible(): void
    {
        $url = 'https://cdn.example.test/brochure.pdf';
        $html = $this->render(['_property_brochure' => $url]);

        self::assertStringContainsString('property-tech-sheet-btn', $html);
        self::assertStringContainsString('download', $html);
        self::assertStringContainsString('Descargar brochure', $html);
        self::assertStringNotContainsString($url, strip_tags($html));
    }

    public function testEnlaceExternoMuestraVerSinDownload(): void
    {
        $html = $this->render(['_property_brochure' => 'https://viewer.example.test/brochure?id=42']);

        self::assertStringContainsString('Ver brochure', $html);
        self::assertStringNotContainsString(' download', $html);
    }

    public function testSinBrochureNoMuestraElBoton(): void
    {
        $html = $this->render([]);

        self::assertStringNotContainsString('property-tech-sheet-btn', $html);
        self::assertStringNotContainsString('brochure', strtolower($html));
    }
}
