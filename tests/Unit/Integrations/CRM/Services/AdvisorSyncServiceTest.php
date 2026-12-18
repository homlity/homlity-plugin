<?php

declare(strict_types=1);

namespace Homlity\PluginInmobiliario\Tests\Unit\Integrations\CRM\Services;

use Homlity\PluginInmobiliario\Integrations\CRM\Services\AdvisorSyncService;
use Homlity\PluginInmobiliario\Tests\Support\TestCase;
use Homlity\PluginInmobiliario\Tests\Support\WpStubs;

/**
 * Some CRMs (DOMUS) reuse one agency mailbox for several advisors. Each advisor
 * must still get their own WordPress user, or the agent card shows whoever
 * was synced last.
 */
final class AdvisorSyncServiceTest extends TestCase
{
    public function testAsesoresDistintosConElMismoCorreoNoSeFusionan(): void
    {
        $service = new AdvisorSyncService();

        $jhon = $service->resolveOrCreate('domus', ['external_id' => '83924', 'name' => 'Jhon Sanchez', 'email' => 'agencia@test.co', 'phone' => '3001112233']);
        $andrea = $service->resolveOrCreate('domus', ['external_id' => '26589', 'name' => 'Andrea Jaramillo', 'email' => 'AGENCIA@test.co', 'phone' => '3004445566']);

        self::assertGreaterThan(0, $jhon);
        self::assertGreaterThan(0, $andrea);
        self::assertNotSame($jhon, $andrea);
        self::assertSame('83924', WpStubs::$userMeta[$jhon]['_homlity_external_advisor_id']);
        self::assertSame('26589', WpStubs::$userMeta[$andrea]['_homlity_external_advisor_id']);
        self::assertSame('3004445566', WpStubs::$userMeta[$andrea]['_homlity_advisor_phone']);
    }

    public function testElMismoAsesorSeResuelveSiempreAlMismoUsuario(): void
    {
        $service = new AdvisorSyncService();

        $first = $service->resolveOrCreate('domus', ['external_id' => '83924', 'name' => 'Jhon Sanchez', 'email' => 'agencia@test.co']);
        $service->resolveOrCreate('domus', ['external_id' => '26589', 'name' => 'Andrea Jaramillo', 'email' => 'agencia@test.co']);
        $again = $service->resolveOrCreate('domus', ['external_id' => '83924', 'name' => 'Jhon Sanchez', 'email' => 'agencia@test.co']);

        self::assertSame($first, $again);
    }

    public function testUnUsuarioSinAsesorAsignadoSeVinculaPorCorreo(): void
    {
        $service = new AdvisorSyncService();
        WpStubs::$users[77] = new \WP_User(['ID' => 77, 'user_nicename' => 'ana', 'user_email' => 'ana@test.co']);

        $userId = $service->resolveOrCreate('domus', ['external_id' => '555', 'name' => 'Ana', 'email' => 'ana@test.co']);

        self::assertSame(77, $userId);
        self::assertSame('555', WpStubs::$userMeta[77]['_homlity_external_advisor_id']);
    }
}
