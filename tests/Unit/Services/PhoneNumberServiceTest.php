<?php

declare(strict_types=1);

namespace Homlity\PluginInmobiliario\Tests\Unit\Services;

use Homlity\PluginInmobiliario\Services\PhoneNumberService;
use Homlity\PluginInmobiliario\Tests\Support\TestCase;
use Homlity\PluginInmobiliario\Tests\Support\WpStubs;

final class PhoneNumberServiceTest extends TestCase
{
    public function testConIndicativoLaLlamadaSaleEnFormatoInternacional(): void
    {
        self::assertSame('tel:+573001234567', PhoneNumberService::telUri('300 123 4567', '57'));
        self::assertSame('tel:+573001234567', PhoneNumberService::telUri('573001234567', '57'));
        self::assertSame('tel:+34612345678', PhoneNumberService::telUri('+34 612 345 678', '57'));
    }

    public function testSinIndicativoSeConservaElNumero(): void
    {
        self::assertSame('tel:3001234567', PhoneNumberService::telUri('(300) 123-4567'));
        self::assertSame('tel:+573001234567', PhoneNumberService::telUri('+57 300 123 4567'));
    }

    public function testSinNumeroNoHayEnlace(): void
    {
        self::assertSame('', PhoneNumberService::telUri(''));
        self::assertSame('', PhoneNumberService::telUri('+', '57'));
    }

    public function testLeeElIndicativoDeLosAjustes(): void
    {
        WpStubs::setOption(HOMLITY_PLUGIN_SETTINGS_OPTION, ['phone_country_code' => '+57 ']);

        self::assertSame('57', PhoneNumberService::countryCode());
        self::assertSame('tel:+576017654321', PhoneNumberService::telUri('601 7654321'));
    }
}
