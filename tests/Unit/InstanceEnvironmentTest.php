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

namespace GlpiPlugin\Configurationglpiauto\Tests\Unit;

use GlpiPlugin\Configurationglpiauto\Blueprint\BlueprintSerializer;
use GlpiPlugin\Configurationglpiauto\InstanceEnvironment;
use PHPUnit\Framework\TestCase;

/**
 * Issue #581 : règles pures de l'environnement de l'instance (valeurs fictives).
 */
final class InstanceEnvironmentTest extends TestCase
{
    private const LABELS = [
        InstanceEnvironment::PRODUCTION  => 'P',
        InstanceEnvironment::STAGING     => 'S',
        InstanceEnvironment::TESTING     => 'T',
        InstanceEnvironment::DEVELOPMENT => 'D',
        InstanceEnvironment::CUSTOM      => 'C',
    ];

    public function testProductionIsTheDefault(): void
    {
        $settings = InstanceEnvironment::settings([]);

        $this->assertSame(InstanceEnvironment::PRODUCTION, $settings['environment']);
        $this->assertTrue(InstanceEnvironment::isProduction($settings));
        $this->assertFalse($settings['login']);
        $this->assertSame('', $settings['production_url']);
    }

    public function testUnknownEnvironmentFallsBackToProduction(): void
    {
        $this->assertSame(InstanceEnvironment::PRODUCTION, InstanceEnvironment::normalize('inconnu'));
        $this->assertSame(InstanceEnvironment::PRODUCTION, InstanceEnvironment::normalize(null));
        $this->assertSame(InstanceEnvironment::PRODUCTION, InstanceEnvironment::normalize(['testing']));
        $this->assertSame(InstanceEnvironment::TESTING, InstanceEnvironment::normalize(' Testing '));
        $this->assertSame(InstanceEnvironment::CUSTOM, InstanceEnvironment::normalize('custom'));
    }

    public function testTextIsOneLineWithoutTagsAndTruncated(): void
    {
        $this->assertSame('Recette alert(1) du lundi', InstanceEnvironment::cleanText("<b>Recette</b> <script>alert(1)</script>\n du\tlundi", 100));
        $this->assertSame('abc', InstanceEnvironment::cleanText('abcdef', 3));
        $this->assertSame('', InstanceEnvironment::cleanText(['x'], 10));
        $this->assertSame(InstanceEnvironment::LABEL_MAX, mb_strlen(InstanceEnvironment::cleanText(str_repeat('é', 200), InstanceEnvironment::LABEL_MAX)));
    }

    public function testUrlIsNormalizedOrRejected(): void
    {
        $this->assertSame('https://glpi.example.org', InstanceEnvironment::normalizeUrl(' https://GLPI.Example.org/ '));
        $this->assertSame('http://glpi.example.org:8080/glpi', InstanceEnvironment::normalizeUrl('http://glpi.example.org:8080/glpi/'));
        $this->assertSame('', InstanceEnvironment::normalizeUrl('javascript:alert(1)'));
        $this->assertSame('', InstanceEnvironment::normalizeUrl('glpi.example.org'));
        $this->assertSame('', InstanceEnvironment::normalizeUrl('ftp://glpi.example.org'));
        $this->assertSame('', InstanceEnvironment::normalizeUrl(42));
    }

    public function testDisplayNameUsesTheFreeLabelOnlyForCustom(): void
    {
        $this->assertSame('T', InstanceEnvironment::displayName(['environment' => InstanceEnvironment::TESTING, 'label' => 'Atelier fictif'], self::LABELS));
        $this->assertSame('Atelier fictif', InstanceEnvironment::displayName(['environment' => InstanceEnvironment::CUSTOM, 'label' => 'Atelier fictif'], self::LABELS));
        $this->assertSame('C', InstanceEnvironment::displayName(['environment' => InstanceEnvironment::CUSTOM, 'label' => ''], self::LABELS));
    }

    public function testBannerTextReplacesFrenchAndEnglishVariables(): void
    {
        $this->assertSame(
            'T sur https://recette.example.org pour Entité fictive / T',
            InstanceEnvironment::bannerText('{environnement} sur {adresse} pour {entite} / {environment}', 'défaut', 'T', 'https://recette.example.org', 'Entité fictive')
        );
        $this->assertSame('https://x.example.org Entité', InstanceEnvironment::bannerText('{url} {entity}', 'défaut', 'T', 'https://x.example.org', 'Entité'));
        $this->assertSame('défaut T', InstanceEnvironment::bannerText('', 'défaut {environnement}', 'T', '', ''));
    }

    public function testEnvironmentIsNeverCarriedByABlueprint(): void
    {
        $fields = [
            'entity_mode'                => 'multi',
            'instance_environment'       => InstanceEnvironment::TESTING,
            'instance_environment_label' => 'Recette fictive',
            'instance_banner_text'       => 'texte',
            'instance_banner_login'      => 1,
            'instance_production_url'    => 'https://glpi.example.org',
        ];
        $exported = BlueprintSerializer::export($fields, 'Profil fictif', '1.0.0');

        foreach (BlueprintSerializer::KEPT_ON_IMPORT_FIELDS as $field) {
            $this->assertArrayNotHasKey($field, $exported['config']);
        }

        // Fichier qui contiendrait quand même un environnement : ni lu, ni remis à la valeur par
        // défaut (la ligne actuelle de l'instance garde son environnement).
        $exported['config']['instance_environment'] = InstanceEnvironment::PRODUCTION;
        $defaults = ['entity_mode' => 'mono', 'instance_environment' => InstanceEnvironment::PRODUCTION, 'instance_banner_login' => 0];
        $imported = BlueprintSerializer::import($exported, $defaults);

        $this->assertSame('multi', $imported['entity_mode']);
        $this->assertArrayNotHasKey('instance_environment', $imported);
        $this->assertArrayNotHasKey('instance_banner_login', $imported);
    }
}
