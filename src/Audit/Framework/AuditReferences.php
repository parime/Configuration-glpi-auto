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

namespace GlpiPlugin\Configurationglpiauto\Audit\Framework;

/**
 * Issue #615 : correspondance des contrôles de l'audit avec trois référentiels. Seuls les numéros
 * officiels sont repris ; les intitulés sont rédigés par le projet, aucun texte des référentiels
 * n'est recopié. Un contrôle sans correspondance claire n'en a pas : rien n'est deviné.
 *
 * Numéros relevés le 2026-12-30 dans les documents officiels :
 * - ISO/IEC 27001:2022, annexe A : l'annexe A reprend les numéros des articles 5 à 8 de
 *   l'ISO/IEC 27002:2022, dont la table des matières est publiée par le DIN
 *   (https://www.din.de/de/mitwirken/normenausschuesse/nia/veroeffentlichungen/wdc-beuth:din21:352094880/toc-3338241/download).
 *   Le texte de la norme est payant : seuls le numéro et le titre des mesures ont pu être vérifiés ;
 * - CIS Controls v8.1 : « CIS Controls Assessment Specification » du CIS
 *   (https://cas.docs.cisecurity.org/en/latest/), texte de chaque mesure citée relu ;
 * - ANSSI, « Guide d'hygiène informatique », version 2, 42 mesures
 *   (https://messervices.cyber.gouv.fr/documents-guides/guide_hygiene_informatique_anssi.pdf).
 *
 * @phpstan-type References array{iso: list<string>, cis: list<string>, anssi: list<string>}
 */
final class AuditReferences
{
    public const ISO   = 'iso';
    public const CIS   = 'cis';
    public const ANSSI = 'anssi';

    public const NONE = [self::ISO => [], self::CIS => [], self::ANSSI => []];

    /** Page officielle de chaque référentiel. */
    public const SOURCES = [
        self::ISO   => 'https://www.iso.org/standard/27001',
        self::CIS   => 'https://cas.docs.cisecurity.org/en/latest/',
        self::ANSSI => 'https://messervices.cyber.gouv.fr/documents-guides/guide_hygiene_informatique_anssi.pdf',
    ];

    /** Nombre de mesures par chapitre : valide les numéros saisis pour un contrôle personnalisé. */
    private const CHAPTERS = [
        self::ISO => [5 => 37, 6 => 8, 7 => 14, 8 => 34],
        self::CIS => [
            1 => 5, 2 => 7, 3 => 14, 4 => 12, 5 => 6, 6 => 8, 7 => 7, 8 => 12, 9 => 7,
            10 => 7, 11 => 5, 12 => 8, 13 => 11, 14 => 9, 15 => 7, 16 => 14, 17 => 9, 18 => 5,
        ],
    ];

    private const ANSSI_MEASURES = 42;

    /** Références d'un contrôle personnalisé, au plus, dans chaque référentiel. */
    public const MAX_PER_FRAMEWORK = 10;

    /**
     * Contrôles livrés avec le plugin : clé => mesures. Les contrôles absents n'ont pas de
     * correspondance claire (statuts, SLA, calendriers, doublons d'intitulés, notifications...).
     */
    private const MAP = [
        'default_credentials_still_active' => [self::ISO => ['5.17'], self::CIS => ['4.7'], self::ANSSI => ['12']],
        'weak_password_policy'             => [self::ISO => ['5.17'], self::CIS => ['5.2'], self::ANSSI => ['10']],
        'privileged_accounts_without_2fa'  => [self::ISO => ['8.5'], self::CIS => ['6.5'], self::ANSSI => ['13']],
        'privileged_accounts_review'       => [self::ISO => ['5.18', '8.2'], self::CIS => ['5.1', '5.3'], self::ANSSI => ['5']],
        'session_security'                 => [self::ISO => ['8.5']],
        'failed_logins'                    => [self::ISO => ['8.16'], self::CIS => ['8.11'], self::ANSSI => ['36']],
        'api_access'                       => [self::ISO => ['5.17', '5.18'], self::CIS => ['5.5']],
        'end_of_life'                      => [self::ISO => ['8.8'], self::CIS => ['2.2'], self::ANSSI => ['35']],
        'software_versions'                => [self::ISO => ['8.8'], self::CIS => ['7.4'], self::ANSSI => ['34']],
        'database_state'                   => [self::ISO => ['8.8'], self::CIS => ['2.2'], self::ANSSI => ['35']],
        'database_retention'               => [self::ISO => ['8.15'], self::CIS => ['8.10'], self::ANSSI => ['36']],
        'antivirus'                        => [self::ISO => ['8.7'], self::CIS => ['10.1', '10.2']],
        'instance_exposure'                => [self::ISO => ['8.9'], self::CIS => ['3.10', '16.7'], self::ANSSI => ['21']],
        'web_exposure'                     => [self::ISO => ['8.9'], self::CIS => ['16.7']],
        'blueprint_drift'                  => [self::ISO => ['8.9'], self::CIS => ['4.1']],
        'non_production_instance'          => [self::ISO => ['8.31'], self::CIS => ['16.8']],
        'network_consistency'              => [self::CIS => ['12.4'], self::ANSSI => ['4']],
        'ghost_assets'                     => [self::ISO => ['5.9'], self::CIS => ['1.1']],
        'incomplete_assets'                => [self::ISO => ['5.9'], self::CIS => ['1.1']],
        'duplicate_software'               => [self::ISO => ['5.9'], self::CIS => ['2.1']],
    ];

    /**
     * Références d'un contrôle livré ; listes vides s'il n'a pas de correspondance.
     *
     * @return References
     */
    public static function for(string $checkKey): array
    {
        return (self::MAP[$checkKey] ?? []) + self::NONE;
    }

    /** @return array<string, References> */
    public static function map(): array
    {
        return array_map(static fn (array $references): array => $references + self::NONE, self::MAP);
    }

    public static function isKnown(string $framework, string $number): bool
    {
        if ($framework === self::ANSSI) {
            return preg_match('/^[1-9]\d?$/', $number) === 1 && (int) $number <= self::ANSSI_MEASURES;
        }
        if (preg_match('/^([1-9]\d?)\.([1-9]\d?)$/', $number, $parts) !== 1) {
            return false;
        }

        return (int) $parts[2] <= (self::CHAPTERS[$framework][(int) $parts[1]] ?? 0);
    }

    /**
     * Références saisies par l'administrateur (texte « A.5.17, 8.5 » ou listes) : seuls les numéros
     * qui existent dans le référentiel sont gardés, triés et sans doublon.
     *
     * @return References
     */
    public static function sanitize(mixed $references): array
    {
        $clean = self::NONE;
        foreach (array_keys(self::NONE) as $framework) {
            $numbers = is_array($references) ? ($references[$framework] ?? []) : [];
            if (is_string($numbers)) {
                $numbers = preg_split('/[\s,;]+/', $numbers) ?: [];
            }
            $kept = [];
            foreach (is_array($numbers) ? $numbers : [] as $number) {
                $number = is_scalar($number) ? (string) preg_replace('/^A\./i', '', trim((string) $number)) : '';
                if (self::isKnown($framework, $number)) {
                    $kept[$number] = $number;
                }
            }
            usort($kept, strnatcmp(...));
            $clean[$framework] = array_slice(array_values($kept), 0, self::MAX_PER_FRAMEWORK);
        }

        return $clean;
    }

    /** Écriture courte d'une mesure : « ISO A.8.5 », « CIS 6.5 », « ANSSI 13 ». */
    public static function short(string $framework, string $number): string
    {
        return match ($framework) {
            self::ISO   => 'ISO A.' . $number,
            self::CIS   => 'CIS ' . $number,
            default     => 'ANSSI ' . $number,
        };
    }

    /**
     * @param References $references
     * @return list<string>
     */
    public static function shorts(array $references): array
    {
        $shorts = [];
        foreach ($references as $framework => $numbers) {
            foreach ($numbers as $number) {
                $shorts[] = self::short($framework, $number);
            }
        }

        return $shorts;
    }
}
