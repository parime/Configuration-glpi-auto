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

namespace GlpiPlugin\Configurationglpiauto\Tests\Integration\LoginProtection;

use Glpi\Event;
use Glpi\Exception\AuthenticationFailedException;
use GlpiPlugin\Configurationglpiauto\Audit\AuditControlCatalog;
use GlpiPlugin\Configurationglpiauto\Audit\AuditFinding;
use GlpiPlugin\Configurationglpiauto\Audit\AuditService;
use GlpiPlugin\Configurationglpiauto\Audit\Checks\LoginFailuresCheck;
use GlpiPlugin\Configurationglpiauto\Config;
use GlpiPlugin\Configurationglpiauto\ConfigSettings;
use GlpiPlugin\Configurationglpiauto\LoginProtection\FailureLog;
use GlpiPlugin\Configurationglpiauto\LoginProtection\LoginGuard;
use GlpiPlugin\Configurationglpiauto\LoginProtection\LoginProtection;
use GlpiPlugin\Configurationglpiauto\LoginProtection\LoginThrottle;
use GlpiPlugin\Configurationglpiauto\LoginProtection\UserTab;
use Laminas\I18n\Translator\Loader\Gettext;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use User;

/**
 * Issue #579 : protection contre les essais de connexion répétés et contrôle d'audit, contre un
 * vrai GLPI. Les échecs sont écrits dans glpi_events exactement comme le cœur les écrit (même
 * message, même type, même service), pour des identifiants et des adresses fictifs, puis effacés.
 * Aucune assertion ne compare un libellé traduit du plugin : seuls comptent les états, les
 * gravités, les liens et le message du cœur rendu par la protection elle-même.
 */
final class LoginProtectionTest extends TestCase
{
    private const PREFIX = 'cgafictif579';

    private const IP = '192.0.2.79';

    /** @var array<string, mixed> */
    private array $saved = [];

    private int $logLevel = 5;

    private int $userId = 0;

    protected function setUp(): void
    {
        global $CFG_GLPI;

        $config = Config::getConfig();
        $this->saved = array_intersect_key($config->fields, LoginThrottle::normalizeSettings([]));
        $this->logLevel = (int) $CFG_GLPI['event_loglevel'];
        $this->configure(['login_protection_enabled' => 1, 'login_protection_threshold' => 3]);
    }

    protected function tearDown(): void
    {
        global $CFG_GLPI, $DB;

        $config = Config::getConfig();
        $config->update(['id' => $config->getID()] + $this->saved);
        $CFG_GLPI['event_loglevel'] = $this->logLevel;
        $DB->delete(Event::getTable(), ['message' => ['LIKE', '%' . self::PREFIX . '%']]);
        $DB->delete(LoginProtection::UNBLOCKS_TABLE, ['login' => ['LIKE', self::PREFIX . '%']]);
        if ($this->userId > 0) {
            (new User())->delete(['id' => $this->userId], true);
        }
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function configure(array $settings): void
    {
        $defaults = [
            'login_protection_enabled'        => 1,
            'login_protection_threshold'      => 3,
            'login_protection_window'         => 15,
            'login_protection_duration'       => 15,
            'login_protection_exclude_admins' => 1,
            'login_protection_excluded'       => '',
        ];
        LoginProtection::saveSettings($settings + $defaults);
    }

    /**
     * Échecs écrits comme Auth::login() les écrit (format du cœur, langue courante par défaut).
     *
     * @param list<int> $minutesAgo
     */
    private static function failures(string $login, array $minutesAgo, ?string $format = null): void
    {
        global $DB;

        foreach ($minutesAgo as $minutes) {
            $DB->insert(Event::getTable(), [
                'items_id' => 0,
                'type'     => 'system',
                'date'     => date('Y-m-d H:i:s', time() - $minutes * 60),
                'service'  => 'login',
                'level'    => FailureLog::CORE_LEVEL,
                'message'  => sprintf($format ?? __(FailureLog::CORE_FORMAT), $login, self::IP),
            ]);
        }
    }

    private static function loginEvent(string $login, string $method = 'POST', string $path = '/front/login.php'): RequestEvent
    {
        global $kernel;

        return new RequestEvent($kernel, Request::create($path, $method, ['login_name' => $login, 'login_password' => 'fictif']), HttpKernelInterface::MAIN_REQUEST);
    }

    /**
     * Erreurs renvoyées à la page de connexion, ou null si la requête passe.
     *
     * @return list<string>|null
     */
    private static function refusal(string $login): ?array
    {
        try {
            LoginGuard::onRequest(self::loginEvent($login));
        } catch (AuthenticationFailedException $exception) {
            return array_values($exception->getAuthenticationErrors());
        }

        return null;
    }

    private static function eventCount(string $login, string $service = 'login'): int
    {
        return countElementsInTable(Event::getTable(), ['service' => $service, 'message' => ['LIKE', '%' . $login . '%']]);
    }

    public function testThresholdReachedBlocksWithTheCoreMessage(): void
    {
        $login = self::PREFIX . '-seuil';
        self::failures($login, [10, 5]);
        $this->assertNull(LoginProtection::state($login)['until'], 'sous le seuil');
        $this->assertNull(self::refusal($login));

        self::failures($login, [1]);
        $until = LoginProtection::blockedUntil($login);
        $this->assertNotNull($until);
        $this->assertGreaterThan(time(), $until);
        $this->assertSame(3, LoginProtection::state($login)['failures']);

        $before = self::eventCount($login);
        // Même message que le cœur pour un mauvais mot de passe, quelle que soit la casse saisie.
        $this->assertSame([LoginProtection::neutralMessage()], self::refusal(strtoupper($login)));
        // Ce message est celui que le cœur renvoie lui-même pour un mauvais mot de passe.
        $auth = new \Auth();
        $this->assertFalse($auth->validateLogin(self::PREFIX . '-inconnu', 'mauvais', true));
        $this->assertContains(LoginProtection::neutralMessage(), $auth->getErrors());
        $this->assertSame($before + 1, self::eventCount($login), 'connexion refusée journalisée');
        // La connexion refusée n'est pas un échec : elle ne prolonge pas le blocage.
        $this->assertSame(3, LoginProtection::state($login)['failures']);

        $blocked = [];
        foreach (LoginProtection::blockedAccounts() as $account) {
            $blocked[$account['login']] = $account['until'];
        }
        $this->assertSame($until, $blocked[$login] ?? null);
    }

    public function testNeutralMessageDoesNotRevealWhetherTheAccountExists(): void
    {
        $existing = self::PREFIX . '-existe';
        $this->userId = (int) (new User())->add(['name' => $existing, 'authtype' => \Auth::DB_GLPI]);
        $this->assertGreaterThan(0, $this->userId);
        $unknown = self::PREFIX . '-inconnu';
        self::failures($existing, [3, 2, 1]);
        self::failures($unknown, [3, 2, 1]);

        $this->assertSame(self::refusal($unknown), self::refusal($existing));
        $this->assertNotNull(self::refusal($existing));
        $this->assertSame($this->userId, LoginProtection::userId($existing));
        $this->assertSame(0, LoginProtection::userId($unknown));
    }

    public function testExpiredWindowResetsTheCount(): void
    {
        $login = self::PREFIX . '-fenetre';
        self::failures($login, [40, 25, 1]);

        $this->assertNull(LoginProtection::blockedUntil($login));
        $this->assertSame(1, LoginProtection::state($login)['failures']);
        $this->assertNull(self::refusal($login));

        // Un blocage terminé ne revient pas avec un seul nouvel échec.
        $ended = self::PREFIX . '-fini';
        self::failures($ended, [29, 28, 27, 1]);
        $this->assertNull(LoginProtection::blockedUntil($ended));
    }

    public function testExcludedAccountsAreNeverBlocked(): void
    {
        $login = self::PREFIX . '-exclu';
        self::failures($login, [3, 2, 1]);
        $this->configure(['login_protection_excluded' => "autre\n" . strtoupper($login)]);

        $this->assertTrue(LoginProtection::isExcluded($login));
        $this->assertNull(LoginProtection::blockedUntil($login));
        $this->assertNull(self::refusal($login));
        $this->assertNotContains($login, array_column(LoginProtection::blockedAccounts(), 'login'));
        // L'état reste visible pour l'administrateur.
        $this->assertNotNull(LoginProtection::state($login)['until']);
    }

    public function testLocalAdministratorExcludedByDefault(): void
    {
        // « glpi » : compte local du profil Super-Admin dans toute instance de test.
        $this->assertTrue(LoginProtection::isLocalAdministrator('glpi'));
        $this->assertTrue(LoginProtection::isExcluded('glpi'));
        $this->assertFalse(LoginProtection::isLocalAdministrator(self::PREFIX . '-inconnu'));

        $this->configure(['login_protection_exclude_admins' => 0]);
        $this->assertFalse(LoginProtection::isExcluded('glpi'));
    }

    public function testDisabledProtectionHasNoEffect(): void
    {
        $login = self::PREFIX . '-inactif';
        self::failures($login, [5, 4, 3, 2, 1]);
        $this->configure(['login_protection_enabled' => 0]);

        $this->assertFalse(LoginProtection::isEnabled());
        $this->assertNull(LoginProtection::blockedUntil($login));
        $this->assertNull(self::refusal($login));
        $this->assertSame([], LoginProtection::blockedAccounts());
        $before = self::eventCount($login);
        LoginGuard::onResponse(new ResponseEvent($GLOBALS['kernel'], self::loginEvent($login)->getRequest(), HttpKernelInterface::MAIN_REQUEST, new Response()));
        $this->assertSame($before, self::eventCount($login), 'rien n\'est journalisé');
    }

    public function testManualUnblock(): void
    {
        $login = self::PREFIX . '-debloque';
        self::failures($login, [3, 2, 1]);
        $this->assertNotNull(LoginProtection::blockedUntil($login));

        // Déblocage depuis le formulaire, avec le droit de modifier la configuration.
        $before = self::eventCount($login, 'setup');
        LoginProtection::handleUnblock(['unblock_login' => strtoupper($login)]);
        $this->assertNull(LoginProtection::blockedUntil($login));
        $this->assertNull(self::refusal($login));
        $this->assertSame(0, LoginProtection::state($login)['failures']);
        $this->assertSame($before + 1, self::eventCount($login, 'setup'), 'déblocage journalisé');
        $this->assertGreaterThan(0, LoginProtection::resetAt($login));

        // Les échecs suivants comptent de nouveau.
        sleep(1);
        self::failures($login, [0, 0, 0]);
        $this->assertNotNull(LoginProtection::blockedUntil($login));

        $this->assertFalse(LoginProtection::unblock(''));
        $this->assertFalse(LoginProtection::unblock(str_repeat('x', 256)));
    }

    public function testUnblockAndSettingsRequireTheConfigUpdateRight(): void
    {
        $login = self::PREFIX . '-droits';
        self::failures($login, [3, 2, 1]);
        $right = $_SESSION['glpiactiveprofile']['config'];
        $_SESSION['glpiactiveprofile']['config'] = READ;
        try {
            $this->assertFalse(LoginProtection::canManage());
            $this->assertSame('', (new UserTab())->getTabNameForItem(User::getById((int) \Session::getLoginUserID())));
            try {
                LoginProtection::handleUnblock(['unblock_login' => $login]);
                $this->fail('déblocage sans le droit de modifier la configuration');
            } catch (\Throwable $exception) {
                $this->assertStringContainsString('AccessDenied', $exception::class);
            }
            try {
                ConfigSettings::handle(['save_login_protection' => 1, 'login_protection_enabled' => 0], []);
                $this->fail('réglages sans le droit de modifier la configuration');
            } catch (\Throwable $exception) {
                $this->assertStringContainsString('AccessDenied', $exception::class);
            }
        } finally {
            $_SESSION['glpiactiveprofile']['config'] = $right;
        }
        // Droit natif sans droit de modification du plugin : refusé aussi.
        $pluginRight = $_SESSION['glpiactiveprofile'][Config::$rightname] ?? 0;
        $_SESSION['glpiactiveprofile'][Config::$rightname] = READ;
        try {
            $this->assertFalse(LoginProtection::canManage());
            $this->assertFalse(UserTab::displayTabContentForItem(User::getById((int) \Session::getLoginUserID())));
        } finally {
            $_SESSION['glpiactiveprofile'][Config::$rightname] = $pluginRight;
        }
        $this->assertNotNull(LoginProtection::blockedUntil($login), 'toujours bloqué');
        $this->assertTrue(LoginProtection::isEnabled(), 'réglages inchangés');
    }

    public function testFailuresAreRecognisedInAnotherLanguage(): void
    {
        $domain = (new Gettext())->load('de_DE', GLPI_I18N_DIR . '/de_DE.mo');
        $format = $domain[FailureLog::CORE_FORMAT] ?? null;
        $this->assertIsString($format);
        $this->assertNotSame(FailureLog::CORE_FORMAT, $format);

        $login = self::PREFIX . '-langue';
        self::failures($login, [3, 2], $format);
        self::failures($login, [1], FailureLog::CORE_FORMAT);
        $this->assertSame(3, LoginProtection::state($login)['failures']);
        $this->assertNotNull(LoginProtection::blockedUntil($login));
    }

    public function testCoreFormatsAreReadFromEveryLanguage(): void
    {
        $formats = FailureLog::formats();
        $this->assertContains(FailureLog::CORE_FORMAT, $formats);
        $this->assertGreaterThan(10, count($formats));
        $this->assertGreaterThanOrEqual(count(array_unique($formats)), count(FailureLog::regexes()));

        putenv('REMOTE_ADDR=' . self::IP);
        putenv('HTTP_X_FORWARDED_FOR');
        try {
            $this->assertSame(self::IP, FailureLog::clientIp());
        } finally {
            putenv('REMOTE_ADDR');
        }
    }

    public function testBlockStartIsLogged(): void
    {
        $login = self::PREFIX . '-debut';
        self::failures($login, [3, 2]);
        $request = self::loginEvent($login);
        LoginGuard::onRequest($request);
        // Le cœur écrit le troisième échec pendant la requête.
        self::failures($login, [0]);
        $before = self::eventCount($login);
        LoginGuard::onResponse(new ResponseEvent($GLOBALS['kernel'], $request->getRequest(), HttpKernelInterface::MAIN_REQUEST, new Response()));
        $this->assertSame($before + 1, self::eventCount($login), 'début du blocage journalisé');
    }

    public function testOnlyTheLoginFormIsExamined(): void
    {
        $login = self::PREFIX . '-formulaire';
        self::failures($login, [3, 2, 1]);

        LoginGuard::register();
        LoginGuard::register();
        $this->assertSame($login, LoginGuard::submittedLogin(self::loginEvent(' ' . $login . ' ')));
        $this->assertNull(LoginGuard::submittedLogin(self::loginEvent($login, 'GET')));
        $this->assertNull(LoginGuard::submittedLogin(self::loginEvent($login, 'POST', '/front/central.php')));
        $this->assertNull(LoginGuard::submittedLogin(self::loginEvent('  ')));
        $array = new RequestEvent($GLOBALS['kernel'], Request::create('/front/login.php', 'POST', ['login_name' => [$login]]), HttpKernelInterface::MAIN_REQUEST);
        $this->assertNull(LoginGuard::submittedLogin($array));
        $sub = new RequestEvent($GLOBALS['kernel'], self::loginEvent($login)->getRequest(), HttpKernelInterface::SUB_REQUEST);
        $this->assertNull(LoginGuard::submittedLogin($sub));
        // Une requête non examinée ne lève rien, même pour un identifiant bloqué.
        LoginGuard::onRequest(self::loginEvent($login, 'GET'));
        $this->assertNotNull(LoginProtection::blockedUntil($login));
    }

    public function testSettingsPageAndUserTab(): void
    {
        $login = self::PREFIX . '-page';
        self::failures($login, [3, 2, 1]);

        $this->assertSame(ConfigSettings::TAB_LOGIN, ConfigSettings::saveLoginProtection([
            'login_protection_enabled'   => 1,
            'login_protection_threshold' => 3,
            'login_protection_window'    => 99999,
            'login_protection_excluded'  => "a\na",
        ]));
        $settings = LoginProtection::settings();
        $this->assertSame(LoginThrottle::MAX_MINUTES, $settings['login_protection_window']);
        $this->assertSame('a', $settings['login_protection_excluded']);
        $this->assertSame(0, $settings['login_protection_exclude_admins'], 'case décochée envoyée vide');
        $this->assertTrue(ConfigSettings::isSettingsPost(['save_login_protection' => 1]));
        $this->assertArrayHasKey(ConfigSettings::TAB_LOGIN, ConfigSettings::tabs());

        $view = ConfigSettings::view(ConfigSettings::TAB_LOGIN)['login'];
        $this->assertIsArray($view);
        $this->assertContains($login, array_column($view['blocked'], 'login'));
        $this->assertContains($login, array_column($view['recent'], 'login'));
        $this->assertTrue($view['can_manage']);
        $this->assertNull(ConfigSettings::view(ConfigSettings::TAB_GENERAL)['login']);

        $user = new User();
        $this->assertTrue($user->getFromDBbyName('glpi'));
        $this->assertNotSame('', (new UserTab())->getTabNameForItem($user));
        $this->assertSame('', (new UserTab())->getTabNameForItem(new User()));
        $tab = UserTab::view($login);
        $this->assertSame(3, $tab['failures']);
        $this->assertNotNull($tab['until']);
        $this->assertFalse($tab['excluded']);
        ob_start();
        $shown = UserTab::displayTabContentForItem($user);
        $html = (string) ob_get_clean();
        $this->assertTrue($shown);
        $this->assertStringContainsString('cga-login-user', $html);
        $this->assertFalse(UserTab::displayTabContentForItem(new \Computer()));
    }

    /**
     * @param list<AuditFinding> $findings
     * @return array<string, AuditFinding> constats par gravité
     */
    private static function bySeverity(array $findings): array
    {
        $result = [];
        foreach ($findings as $finding) {
            $result[$finding->severity][] = $finding;
        }

        return array_map(static fn (array $list): AuditFinding => $list[0], $result);
    }

    public function testAuditCheck(): void
    {
        global $CFG_GLPI;

        $this->assertContains(LoginFailuresCheck::class, AuditService::getRegisteredChecks());
        $this->assertSame(AuditControlCatalog::WEIGHT_SECURITY, AuditControlCatalog::weight(LoginFailuresCheck::KEY));
        $this->assertNotSame(LoginFailuresCheck::KEY, AuditControlCatalog::label(LoginFailuresCheck::KEY));
        $check = new LoginFailuresCheck();
        $this->assertSame(LoginFailuresCheck::KEY, $check->getKey());
        $this->assertFalse($check->canFix());
        $settingsUrl = ConfigSettings::url(ConfigSettings::TAB_LOGIN);

        // Protection désactivée : constat qui renvoie vers ses réglages.
        $this->configure(['login_protection_enabled' => 0]);
        $disabled = array_filter($check->analyze(), static fn (AuditFinding $f): bool => $f->severity === AuditFinding::SEVERITY_WARNING && in_array($settingsUrl, $f->links, true));
        $this->assertCount(1, $disabled);

        // Activée : plus ce constat ; échecs cumulés et blocage signalés.
        $this->configure(['login_protection_enabled' => 1]);
        $login = self::PREFIX . '-audit';
        self::failures($login, [3, 2, 1]);
        $findings = $check->analyze();
        foreach ($findings as $finding) {
            $this->assertSame(LoginFailuresCheck::KEY, $finding->checkKey);
        }
        $warnings = array_filter($findings, static fn (AuditFinding $f): bool => $f->severity === AuditFinding::SEVERITY_WARNING);
        $this->assertNotSame([], array_filter($warnings, static fn (AuditFinding $f): bool => str_contains($f->description, $login)), 'identifiants au-delà du seuil');
        $infos = array_filter($findings, static fn (AuditFinding $f): bool => $f->severity === AuditFinding::SEVERITY_INFO && in_array($settingsUrl, $f->links, true));
        $this->assertCount(1, $infos, 'identifiant bloqué');

        // Niveau de journalisation trop bas : constat critique.
        $CFG_GLPI['event_loglevel'] = 2;
        $this->assertFalse(FailureLog::isLogged());
        $this->assertArrayHasKey(AuditFinding::SEVERITY_CRITICAL, self::bySeverity($check->analyze()));

        $this->expectException(\LogicException::class);
        $check->fix();
    }
}
