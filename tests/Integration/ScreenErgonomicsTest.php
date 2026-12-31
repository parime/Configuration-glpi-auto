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

use Glpi\Application\View\TemplateRenderer;
use GlpiPlugin\Configurationglpiauto\WizardResult;
use PHPUnit\Framework\TestCase;

/** Bilan de l'assistant et écrans affichés à une personne qui peut lire sans modifier. */
final class ScreenErgonomicsTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $session = [];

    protected function setUp(): void
    {
        $this->session = $_SESSION;
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->session;
    }

    public function testTheResultIsShownOnceWithoutTheNativeNotices(): void
    {
        $_SESSION['MESSAGE_AFTER_REDIRECT'] = [INFO => ['Élément modifié'], ERROR => ['Refusé']];
        WizardResult::store(['Ligne 1', 'Ligne 2']);

        self::assertSame([ERROR => ['Refusé']], $_SESSION['MESSAGE_AFTER_REDIRECT']);
        self::assertSame(['Ligne 1', 'Ligne 2'], WizardResult::take());
        self::assertSame([], WizardResult::take());
    }

    public function testReadOnlyScreensOfferNoChange(): void
    {
        $profile = ['action' => '/x', 'profile_id' => 1, 'has_snapshot' => true, 'export_url' => '/y'];
        self::assertStringContainsString('name="save_snapshot"', self::render('profile_form_actions', $profile + ['can_update' => true]));
        $readOnly = self::render('profile_form_actions', $profile + ['can_update' => false]);
        self::assertStringNotContainsString('name="save_snapshot"', $readOnly);
        self::assertStringContainsString('name="apply_snapshot"', $readOnly);

        self::assertStringContainsString('name="create_checkpoint"', self::render('history_checkpoint', ['action' => '/x', 'can_update' => true]));
        self::assertStringNotContainsString('name="create_checkpoint"', self::render('history_checkpoint', ['action' => '/x', 'can_update' => false]));
    }

    public function testAnExistingBlueprintIsNotReplacedWithoutAsking(): void
    {
        $profile = ['action' => '/x', 'profile_id' => 1, 'export_url' => '/y', 'can_update' => true];
        self::assertStringContainsString('data-confirm=', self::render('profile_form_actions', $profile + ['has_snapshot' => true]));
        self::assertStringNotContainsString('data-confirm=', self::render('profile_form_actions', $profile + ['has_snapshot' => false]));
    }

    /** L'état d'un bloc se lit sans l'ouvrir ; seuls les constats à traiter sont comptés. */
    public function testTheStateOfAFoldedBlockIsReadable(): void
    {
        $summary = static fn (array $statuses): string => self::render('_fold_summary', [
            'icon'  => 'ti-x',
            'title' => 'Bloc',
            'rows'  => array_map(static fn (string $status): array => ['status' => $status], $statuses),
        ]);

        // Couleurs du badge commun (charte) : rouge critique, orange à surveiller, gris non vérifiable, vert sinon.
        self::assertMatchesRegularExpression('/bg-red-subtle[^>]*>.*\b1</s', $summary(['critical', 'ok']));
        self::assertStringNotContainsString('bg-green-subtle', $summary(['critical', 'ok']));
        self::assertMatchesRegularExpression('/bg-orange-subtle[^>]*>.*\b2</s', $summary(['warning', 'warning']));
        self::assertStringContainsString('bg-green-subtle', $summary(['ok']));
        self::assertStringContainsString('bg-secondary-subtle', $summary(['unverifiable']));
        self::assertStringNotContainsString('bg-green-subtle', $summary(['unverifiable']));
    }

    /** @param array<string, mixed> $params */
    private static function render(string $template, array $params): string
    {
        return TemplateRenderer::getInstance()->render('@configurationglpiauto/' . $template . '.html.twig', $params);
    }
}
