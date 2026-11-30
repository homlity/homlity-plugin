<?php

declare(strict_types=1);

namespace Homlity\PluginInmobiliario\Tests\Unit\Search;

use Homlity\PluginInmobiliario\Search\NearbySuggestionService;
use Homlity\PluginInmobiliario\Tests\Support\TestCase;

final class NearbySuggestionServiceTest extends TestCase
{
    public function testHaversineCalculaDistanciasConocidasEnBogota(): void
    {
        $distance = NearbySuggestionService::haversine(4.7110, -74.0721, 4.6510, -74.0817);
        self::assertEqualsWithDelta(6.7, $distance, 0.12);
    }

    public function testLaDistanciaCeroEsCero(): void
    {
        self::assertSame(0.0, NearbySuggestionService::haversine(4.7110, -74.0721, 4.7110, -74.0721));
    }
}
