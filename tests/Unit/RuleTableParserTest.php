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

use GlpiPlugin\Configurationglpiauto\RuleImport\RuleTableParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Issue #609 : lecture d'un tableau de règles, critères et opérateurs limités à une liste fermée.
 * Données fictives.
 */
final class RuleTableParserTest extends TestCase
{
    private const CRITERIA = [
        'right'  => [
            'memberof'   => ['kind' => RuleTableParser::KIND_TEXT, 'aliases' => ['(LDAP) MemberOf']],
            '_groups_id' => ['kind' => RuleTableParser::KIND_GROUP, 'aliases' => ['groupe']],
            'title'      => ['kind' => RuleTableParser::KIND_TEXT, 'aliases' => []],
        ],
        'ticket' => [
            'itilcategories_id'       => ['kind' => RuleTableParser::KIND_CATEGORY, 'aliases' => ['categorie']],
            '_users_id_requester'     => ['kind' => RuleTableParser::KIND_USER, 'aliases' => ['demandeur']],
            '_groups_id_of_requester' => ['kind' => RuleTableParser::KIND_GROUP, 'aliases' => ['groupe du demandeur']],
        ],
        'entity' => [
            'ip'  => ['kind' => RuleTableParser::KIND_IP, 'aliases' => ['adresse ip']],
            'tag' => ['kind' => RuleTableParser::KIND_TEXT, 'aliases' => []],
        ],
    ];

    /**
     * @return array<string, mixed>
     */
    private static function parse(string $csv, string $type = 'right'): array
    {
        return RuleTableParser::parse($csv, $type, self::CRITERIA[$type]);
    }

    public function testEveryTemplateIsReadWithoutError(): void
    {
        foreach (array_keys(RuleTableParser::TYPES) as $type) {
            $csv = implode("\n", array_map(static fn (array $line): string => implode(';', $line), RuleTableParser::template($type)));
            $parsed = self::parse($csv, $type);
            $this->assertSame([], $parsed['missing'], $type);
            $this->assertSame([], $parsed['ignored'], $type);
            $this->assertNotEmpty($parsed['rows'], $type);
            foreach ($parsed['rows'] as $row) {
                $this->assertSame([], $row['errors'], $type . ', ligne ' . $row['line']);
            }
        }
    }

    public function testRowIsReadWithFrenchOrEnglishTitles(): void
    {
        $french = self::parse("Critère;Opérateur;Valeur;Profil;Entité;Sous-entités;Groupe\n(ldap) memberof;contient;GRP;Technician;Siège>Nord;Oui;Support\n");
        $english = self::parse("criterion\toperator\tvalue\tprofile\tentity\trecursive\tgroup\nmemberof\tcontains\tGRP\tTechnician\tSiège > Nord\tyes\tSupport\n");
        $row = $french['rows'][0];
        $this->assertSame('memberof', $row['criterion']);
        $this->assertSame('contains', $row['operator']);
        $this->assertSame(['profile' => 'Technician', 'entity' => 'Siège > Nord', 'recursive' => '1', 'group' => 'Support'], $row['targets']);
        $this->assertSame([], $row['errors']);
        // Le texte lu dans le tableau diffère forcément : il n'est gardé que pour l'affichage.
        unset($row['values'], $row['criterion_cell'], $english['rows'][0]['values'], $english['rows'][0]['criterion_cell']);
        $this->assertSame($row, $english['rows'][0]);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function refusedLines(): array
    {
        return [
            'critère absent'              => ['right', ';est;x;;;;Support', 'criterion_missing'],
            'critère hors liste'          => ['right', 'TYPE;est;x;;;;Support', 'criterion_unknown:TYPE'],
            'opérateur inconnu'           => ['right', 'memberof;ressemble;x;;;;Support', 'operator_unknown:ressemble'],
            'opérateur négatif'           => ['right', 'memberof;n\'est pas;x;;;;Support', 'operator_unknown:n\'est pas'],
            'opérateur non permis'        => ['right', 'memberof;sous;x;;;;Support', 'operator_not_allowed:sous'],
            'valeur absente'              => ['right', 'memberof;est;;;;;Support', 'value_missing'],
            'joker de GLPI'               => ['right', 'memberof;est;*;;;;Support', 'value_wildcard'],
            'expression sans délimiteur'  => ['right', 'memberof;regex;^GRP;;;;Support', 'regex_invalid'],
            'expression mal formée'       => ['right', 'memberof;regex;/(GRP/;;;;Support', 'regex_invalid'],
            'expression pour tous'        => ['right', 'memberof;regex;/.*/;;;;Support', 'regex_matches_all'],
            'aucune action'               => ['right', 'memberof;est;x;;;;', 'target_missing'],
            'sous-entités illisible'      => ['right', 'memberof;est;x;;Siège;peut-être;', 'recursive_invalid'],
            'sous-entités sans entité'    => ['right', 'memberof;est;x;Technician;;oui;', 'recursive_without_entity'],
            'valeur trop longue'          => ['right', 'memberof;est;' . str_repeat('a', 256) . ';;;;Support', 'too_long:value'],
            'plage invalide'              => ['entity', 'ip;cidr;192.0.2.0/99;Siège', 'cidr_invalid'],
            'deux plages'                 => ['entity', 'ip;cidr;192.0.2.0/24,198.51.100.0/24;Siège', 'cidr_invalid'],
            'texte partiel sur personne'  => ['ticket', 'demandeur;contient;dup;Support', 'operator_not_allowed:contient'],
        ];
    }

    #[DataProvider('refusedLines')]
    public function testRefusedLine(string $type, string $line, string $error): void
    {
        $header = [
            'right'  => 'critère;opérateur;valeur;profil;entité;sous-entités;groupe',
            'ticket' => 'critère;opérateur;valeur;groupe',
            'entity' => 'critère;opérateur;valeur;entité',
        ][$type];
        $this->assertSame([$error], self::parse($header . "\n" . $line . "\n", $type)['rows'][0]['errors']);
    }

    public function testValidRegexesAndMissingOperator(): void
    {
        $rows = self::parse("critère;opérateur;valeur;groupe\nmemberof;regex;/^GRP-(A|B)/;Support\ntitle;;Responsable;Support\n")['rows'];
        $this->assertSame([[], []], array_column($rows, 'errors'));
        $this->assertSame(['regex', 'is'], array_column($rows, 'operator'));
        $this->assertNull(RuleTableParser::regexError('#^GRP#'));
    }

    public function testMissingColumnsIgnoredColumnsAndEmptyLines(): void
    {
        $parsed = self::parse("critère;groupe;couleur;groupe\nmemberof;Support;bleu;x\n");
        $this->assertSame(['value'], $parsed['missing']);
        $this->assertSame(['couleur', 'groupe'], $parsed['ignored']);
        $this->assertSame([], $parsed['rows']);
        $this->assertSame('valeur', RuleTableParser::headerLabel('value'));

        $this->assertCount(1, self::parse("critère;valeur;groupe\n;;\nmemberof;x;Support\n")['rows']);
    }

    public function testNumberOfRowsIsBounded(): void
    {
        $csv = "critère;valeur;groupe\n" . str_repeat("memberof;x;Support\n", RuleTableParser::MAX_ROWS + 5);
        $parsed = self::parse($csv);
        $this->assertTrue($parsed['truncated']);
        $this->assertCount(RuleTableParser::MAX_ROWS, $parsed['rows']);
    }

    public function testExportedCellIsReadBack(): void
    {
        // Apostrophe de protection ajoutée par CsvCell, retirée à la relecture.
        $rows = self::parse("critère;opérateur;valeur;groupe\nmemberof;contient;'@exemple.invalid;Support\n")['rows'];
        $this->assertSame('@exemple.invalid', $rows[0]['value']);
    }

    public function testUnknownTypeHasNoColumnOfItsOwn(): void
    {
        $this->assertFalse(RuleTableParser::isType('software'));
        $this->assertSame('', RuleTableParser::itemtype('software'));
        $this->assertSame([], RuleTableParser::targets('software'));
        $this->assertSame([], RuleTableParser::operators('software'));
    }
}
