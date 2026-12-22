<?php

/**
 * -------------------------------------------------------------------------
 * Configuration GLPI Auto plugin for GLPI
 * Copyright (C) 2026 Vincent GUILLOTTE
 * https://github.com/parime/Configuration-glpi-auto
 * -------------------------------------------------------------------------
 * LICENSE
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version. See LICENSE for the full text.
 * -------------------------------------------------------------------------
 */

declare(strict_types=1);

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration;

use GlpiPlugin\Configurationglpiauto\Install\InitialRights;
use GlpiPlugin\Configurationglpiauto\Profile;
use Migration;
use PHPUnit\Framework\TestCase;

/**
 * Issue #563: when created, the plugin rights go to the profile with id 4 (even renamed) and to the
 * installer's active profile, session included; an update never rewrites a right that already
 * exists. Each test runs in a rolled-back transaction; assertions on rights values only.
 */
final class InitialRightsTest extends TestCase
{
    private const ADMIN_PROFILE    = 3;
    private const OBSERVER_PROFILE = 2;

    private const RIGHTS = [Profile::RIGHT_PROFILE, Profile::RIGHT_CONFIG];

    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        parent::setUp();
        global $DB;
        $this->session = $_SESSION ?? [];
        $DB->beginTransaction();
    }

    protected function tearDown(): void
    {
        global $DB;
        $DB->rollBack();
        $_SESSION = $this->session;
        parent::tearDown();
    }

    /** @return array<int, int> profiles_id => rights */
    private static function rightsOf(string $right): array
    {
        global $DB;
        $rights = [];
        foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['name' => $right]]) as $row) {
            $rights[(int) $row['profiles_id']] = (int) $row['rights'];
        }
        return $rights;
    }

    /**
     * Session of a person installing the plugin: installing requires the core "config" UPDATE right,
     * which is also what lets ProfileRight grant rights the session does not hold yet.
     *
     * @return array<string, int|string>
     */
    private static function installerSession(): array
    {
        return ['id' => self::ADMIN_PROFILE, 'interface' => 'central', 'config' => READ | UPDATE];
    }

    /** Database where the plugin was never installed (rolled back after the test). */
    private static function forgetRights(): void
    {
        global $DB;
        $DB->delete('glpi_profilerights', ['name' => self::RIGHTS]);
    }

    public function testFirstInstallFromTheInterfaceGrantsSuperAdminAndTheInstallerOnly(): void
    {
        self::forgetRights();
        $_SESSION['glpiactiveprofile'] = self::installerSession();

        Profile::install(new Migration('1.0.0'));

        foreach (self::RIGHTS as $right) {
            $rights = self::rightsOf($right);
            $this->assertSame(ALLSTANDARDRIGHT, $rights[InitialRights::SUPER_ADMIN_PROFILE], $right);
            $this->assertSame(ALLSTANDARDRIGHT, $rights[self::ADMIN_PROFILE], $right);
            $this->assertSame(0, $rights[self::OBSERVER_PROFILE], $right . ': other profiles stay without the right.');
            $this->assertSame(ALLSTANDARDRIGHT, $_SESSION['glpiactiveprofile'][$right], $right . ': session updated.');
        }
    }

    public function testCommandLineInstallWithoutSessionGrantsSuperAdminOnly(): void
    {
        self::forgetRights();
        unset($_SESSION['glpiactiveprofile']);

        Profile::install(new Migration('1.0.0'));

        foreach (self::RIGHTS as $right) {
            $rights = self::rightsOf($right);
            $this->assertSame(ALLSTANDARDRIGHT, $rights[InitialRights::SUPER_ADMIN_PROFILE], $right);
            $this->assertSame(0, $rights[self::ADMIN_PROFILE], $right);
        }
    }

    public function testARenamedSuperAdminProfileStillGetsTheRights(): void
    {
        global $DB;
        self::forgetRights();
        unset($_SESSION['glpiactiveprofile']);
        $DB->update('glpi_profiles', ['name' => 'Administration generale 563'], ['id' => InitialRights::SUPER_ADMIN_PROFILE]);

        Profile::install(new Migration('1.0.0'));

        $this->assertSame(ALLSTANDARDRIGHT, self::rightsOf(Profile::RIGHT_CONFIG)[InitialRights::SUPER_ADMIN_PROFILE]);
    }

    public function testAnUpdateKeepsTheRightsAlreadySetEvenARestrictedSuperAdmin(): void
    {
        global $DB;
        Profile::install(new Migration('1.0.0'));
        $DB->update('glpi_profilerights', ['rights' => READ], ['name' => self::RIGHTS, 'profiles_id' => InitialRights::SUPER_ADMIN_PROFILE]);
        $before = array_map(self::rightsOf(...), self::RIGHTS);
        $_SESSION['glpiactiveprofile'] = self::installerSession();

        Profile::install(new Migration('1.0.0'));

        $this->assertSame($before, array_map(self::rightsOf(...), self::RIGHTS));
        $this->assertSame(READ, self::rightsOf(Profile::RIGHT_CONFIG)[InitialRights::SUPER_ADMIN_PROFILE]);
    }
}
