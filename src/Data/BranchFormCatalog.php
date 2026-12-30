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

namespace GlpiPlugin\Configurationglpiauto\Data;

/**
 * Issue #320 : formulaires conditionnels des domaines autres que IT & SI (bâtiment, RH, achats,
 * sécurité, administratif, maintenance). Données seules, au format décrit dans
 * `RequestFormLibraryCatalog::definitions()`, avec en plus `branch` : la branche du catalogue
 * (clé de `CategoryBuilder`), qui donne la rubrique, l'illustration et la racine des catégories.
 *
 * Chaque question sert à agir sans recontacter le demandeur ; celles qui ne valent que pour un cas
 * n'apparaissent que dans ce cas.
 */
final class BranchFormCatalog
{
    private const NO_YES = ['1' => 'Non', '2' => 'Oui'];

    private const YES_NO_UNKNOWN = ['1' => 'Oui', '2' => 'Non', '3' => 'Je ne sais pas'];

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return self::buildingDefinitions() + self::peopleDefinitions() + self::purchaseDefinitions() + self::safetyDefinitions();
    }

    /**
     * Bâtiment & Moyens Généraux, Maintenance.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function buildingDefinitions(): array
    {
        return [
            'heating' => [
                'name' => 'Signaler un problème de chauffage ou climatisation',
                'description' => __('Trop chaud, trop froid, panne ou bruit du chauffage ou de la climatisation.', 'configurationglpiauto'),
                'branch' => 'batiment',
                'path' => ['CVC'],
                'request_type' => 'incident',
                'title' => ['location'],
                'urgency' => 'urgency',
                'questions' => [
                    ['key' => 'location', 'type' => 'short', 'mandatory' => true, 'label' => __('Localisation précise (bâtiment, étage, bureau ou salle)', 'configurationglpiauto')],
                    ['key' => 'nature', 'type' => 'radio', 'mandatory' => true, 'label' => __('Nature du problème', 'configurationglpiauto'),
                        'options' => ['1' => 'Température trop élevée', '2' => 'Température trop basse', '3' => 'Panne totale', '4' => 'Bruit anormal']],
                    ['key' => 'temperature', 'type' => 'number', 'mandatory' => false, 'label' => __('Température relevée (en °C, si connue)', 'configurationglpiauto'),
                        'visible_if_any' => ['nature', ['1', '2']]],
                    ['key' => 'noise', 'type' => 'long', 'mandatory' => true, 'label' => __("Quel bruit, et à quels moments ?", 'configurationglpiauto'),
                        'visible_if' => ['nature', '4']],
                    ['key' => 'since', 'type' => 'date', 'mandatory' => false, 'label' => __('Depuis quand ?', 'configurationglpiauto')],
                    ...RequestFormLibraryCatalog::urgencyQuestions(),
                    self::details(),
                ],
            ],
            'electricity' => [
                'name' => "Demande d'intervention électricité",
                'description' => __('Coupure de courant, prise, interrupteur ou éclairage défectueux.', 'configurationglpiauto'),
                'branch' => 'batiment',
                'path' => ['Électricité & Éclairage'],
                'request_type' => 'incident',
                'title' => ['location'],
                'urgency' => 'urgency',
                'questions' => [
                    self::location(),
                    ['key' => 'nature', 'type' => 'radio', 'mandatory' => true, 'label' => __('Nature du problème', 'configurationglpiauto'),
                        'options' => ['1' => 'Coupure de courant', '2' => 'Prise ou interrupteur défectueux', '3' => 'Éclairage défectueux', '4' => 'Autre']],
                    ['key' => 'extent', 'type' => 'radio', 'mandatory' => true, 'label' => __('Quelle zone est privée de courant ?', 'configurationglpiauto'),
                        'options' => ['1' => 'Un seul poste', '2' => 'Une pièce', '3' => 'Un étage ou plus'],
                        'visible_if' => ['nature', '1']],
                    ['key' => 'danger', 'type' => 'radio', 'mandatory' => true, 'label' => __('Voyez-vous des étincelles, une trace de brûlure, ou sentez-vous une odeur de brûlé ?', 'configurationglpiauto'),
                        'help' => __("Si oui, n'y touchez pas, éloignez-vous et prévenez tout de suite quelqu'un sur place, par téléphone ou de vive voix.", 'configurationglpiauto'),
                        'options' => self::NO_YES],
                    self::problem(['nature', '4']),
                    self::photo(),
                    ...RequestFormLibraryCatalog::urgencyQuestions(),
                    self::details(),
                ],
            ],
            'water_leak' => [
                'name' => "Signaler une fuite d'eau ou un problème sanitaire",
                'description' => __("Fuite d'eau, toilettes ou lavabo hors service.", 'configurationglpiauto'),
                'branch' => 'batiment',
                'path' => ['Plomberie & Sanitaires'],
                'request_type' => 'incident',
                'title' => ['location'],
                'urgency' => 'urgency',
                'questions' => [
                    self::location(),
                    ['key' => 'nature', 'type' => 'radio', 'mandatory' => true, 'label' => __('Nature du problème', 'configurationglpiauto'),
                        'options' => ['1' => "Fuite d'eau active", '2' => 'Sanitaire hors service', '3' => 'Autre problème']],
                    ['key' => 'shutoff', 'type' => 'radio', 'mandatory' => true, 'label' => __("L'arrivée d'eau a-t-elle été coupée ?", 'configurationglpiauto'),
                        'options' => self::YES_NO_UNKNOWN, 'visible_if' => ['nature', '1']],
                    ['key' => 'electric', 'type' => 'radio', 'mandatory' => true, 'label' => __("L'eau approche-t-elle d'appareils ou de prises électriques ?", 'configurationglpiauto'),
                        'help' => __("Si oui, n'y touchez pas, éloignez-vous et prévenez tout de suite quelqu'un sur place, par téléphone ou de vive voix.", 'configurationglpiauto'),
                        'options' => self::NO_YES, 'visible_if' => ['nature', '1']],
                    ['key' => 'alternative', 'type' => 'radio', 'mandatory' => true, 'label' => __('Un autre sanitaire est-il utilisable à proximité ?', 'configurationglpiauto'),
                        'options' => self::YES_NO_UNKNOWN, 'visible_if' => ['nature', '2']],
                    self::problem(['nature', '3']),
                    self::photo(),
                    ...RequestFormLibraryCatalog::urgencyQuestions(),
                    self::details(),
                ],
            ],
            'door_lock' => [
                'name' => 'Problème de porte, serrure ou badge de local',
                'description' => __('Une porte ferme mal, une serrure est bloquée ou un badge est refusé.', 'configurationglpiauto'),
                'branch' => 'batiment',
                'path' => ['Serrurerie, Portes & Fenêtres'],
                'request_type' => 'incident',
                'title' => ['location'],
                'urgency' => 'urgency',
                'items' => ['equipment'],
                'questions' => [
                    self::location(),
                    ['key' => 'nature', 'type' => 'radio', 'mandatory' => true, 'label' => __('Nature du problème', 'configurationglpiauto'),
                        'options' => ['1' => 'Serrure bloquée ou cassée', '2' => 'Porte qui ferme mal', '3' => 'Badge non reconnu', '4' => 'Autre']],
                    ['key' => 'secured', 'type' => 'radio', 'mandatory' => true, 'label' => __('Le local peut-il encore être fermé ?', 'configurationglpiauto'),
                        'help' => __("Sinon, ne laissez rien de précieux ou de confidentiel dans le local.", 'configurationglpiauto'),
                        'options' => ['1' => 'Oui', '2' => 'Non'], 'visible_if_any' => ['nature', ['1', '2']]],
                    ['key' => 'badge', 'type' => 'short', 'mandatory' => false, 'label' => __('Numéro inscrit sur le badge', 'configurationglpiauto'),
                        'visible_if' => ['nature', '3']],
                    ['key' => 'elsewhere', 'type' => 'radio', 'mandatory' => true, 'label' => __("Le badge fonctionne-t-il sur d'autres portes ?", 'configurationglpiauto'),
                        'options' => self::YES_NO_UNKNOWN, 'visible_if' => ['nature', '3']],
                    self::problem(['nature', '4']),
                    ['key' => 'equipment', 'type' => 'asset', 'asset' => 'SecuritePhysique', 'mandatory' => false, 'label' => __('Équipement concerné (si déjà référencé)', 'configurationglpiauto')],
                    ...RequestFormLibraryCatalog::urgencyQuestions(),
                    self::details(),
                ],
            ],
            'breakdown' => [
                'name' => 'Signaler une panne ou un besoin de maintenance curative',
                'description' => __("Une machine ou une installation est à l'arrêt ou fonctionne mal.", 'configurationglpiauto'),
                'branch' => 'maintenance',
                'path' => ['Maintenance Curative'],
                'request_type' => 'incident',
                'title' => ['equipment'],
                'urgency' => 'urgency',
                'questions' => [
                    ['key' => 'equipment', 'type' => 'short', 'mandatory' => true, 'label' => __('Équipement ou installation concerné', 'configurationglpiauto')],
                    self::location(),
                    ['key' => 'stopped', 'type' => 'radio', 'mandatory' => true, 'label' => __("L'équipement est-il à l'arrêt ?", 'configurationglpiauto'),
                        'options' => ['1' => "Oui, complètement à l'arrêt", '2' => 'Non, fonctionne en mode dégradé']],
                    ['key' => 'blocked', 'type' => 'long', 'mandatory' => true, 'label' => __('Quel travail est bloqué en attendant ?', 'configurationglpiauto'),
                        'visible_if' => ['stopped', '1']],
                    ['key' => 'observed', 'type' => 'long', 'mandatory' => true, 'label' => __('Ce que vous avez constaté', 'configurationglpiauto'),
                        'help' => __('Bruit, fumée, fuite, voyant allumé, message affiché…', 'configurationglpiauto')],
                    ['key' => 'danger', 'type' => 'radio', 'mandatory' => true, 'label' => __('Y a-t-il un danger pour les personnes ?', 'configurationglpiauto'),
                        'help' => __("Si oui, n'y touchez pas, éloignez-vous et prévenez tout de suite quelqu'un sur place, par téléphone ou de vive voix.", 'configurationglpiauto'),
                        'options' => self::NO_YES],
                    self::photo(),
                    ...RequestFormLibraryCatalog::urgencyQuestions(),
                ],
            ],
        ];
    }

    /**
     * Ressources Humaines.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function peopleDefinitions(): array
    {
        return [
            'staff_movement' => [
                'name' => 'Déclarer une arrivée, un départ ou une mutation',
                'description' => __("Prévenir les ressources humaines de l'arrivée, du départ ou du changement de poste d'un salarié.", 'configurationglpiauto'),
                'branch' => 'rh',
                'path' => ['Mouvements de personnel'],
                'request_type' => 'demand',
                'title' => ['type', 'person', 'date'],
                'observers' => ['manager'],
                'questions' => [
                    ['key' => 'type', 'type' => 'radio', 'mandatory' => true, 'label' => __('Type de mouvement', 'configurationglpiauto'),
                        'help' => __('Pour le matériel et les comptes informatiques, faites aussi la demande au service informatique.', 'configurationglpiauto'),
                        'options' => ['1' => 'Arrivée', '2' => 'Départ', '3' => 'Mutation']],
                    ['key' => 'person', 'type' => 'short', 'mandatory' => true, 'label' => __('Prénom et nom', 'configurationglpiauto'),
                        'validate' => ['regex', RequestFormLibraryCatalog::FIRST_AND_LAST_NAME]],
                    ['key' => 'date', 'type' => 'date', 'mandatory' => true, 'label' => __("Date d'effet", 'configurationglpiauto'),
                        'help' => __('Premier jour au nouveau poste, ou dernier jour travaillé pour un départ.', 'configurationglpiauto')],
                    ['key' => 'manager', 'type' => 'user', 'mandatory' => true, 'label' => __('Responsable hiérarchique', 'configurationglpiauto')],
                    ['key' => 'job', 'type' => 'short', 'mandatory' => true, 'label' => __('Poste concerné', 'configurationglpiauto'),
                        'visible_if_any' => ['type', ['1', '3']]],
                    ['key' => 'contract', 'type' => 'radio', 'mandatory' => true, 'label' => __('Type de contrat', 'configurationglpiauto'),
                        'options' => ['1' => 'CDI', '2' => 'CDD', '3' => 'Intérim ou prestataire', '4' => 'Stage ou alternance'],
                        'visible_if' => ['type', '1']],
                    ['key' => 'contract_end', 'type' => 'date', 'mandatory' => true, 'label' => __('Date de fin de contrat', 'configurationglpiauto'),
                        'visible_if_any' => ['contract', ['2', '3', '4']]],
                    ['key' => 'destination', 'type' => 'short', 'mandatory' => true, 'label' => __('Site ou entité de destination', 'configurationglpiauto'),
                        'visible_if' => ['type', '3']],
                    ['key' => 'reason', 'type' => 'radio', 'mandatory' => true, 'label' => __('Motif', 'configurationglpiauto'),
                        'options' => ['1' => 'Fin de contrat ou de mission', '2' => 'Démission ou rupture', '3' => 'Départ en retraite', '4' => 'Autre'],
                        'visible_if' => ['type', '2']],
                    ['key' => 'handover', 'type' => 'user', 'mandatory' => false, 'label' => __('Collègue qui reprend les dossiers en cours', 'configurationglpiauto'),
                        'visible_if' => ['type', '2']],
                    self::details(),
                ],
            ],
            'training' => [
                'name' => 'Demande de formation',
                'description' => __('Demander une formation. Votre responsable est mis en copie de la demande.', 'configurationglpiauto'),
                'branch' => 'rh',
                'path' => ['Formation & Montée en compétences'],
                'request_type' => 'demand',
                'title' => ['subject'],
                'observer_supervisor' => true,
                'questions' => [
                    ['key' => 'subject', 'type' => 'short', 'mandatory' => true, 'label' => __('Intitulé de la formation souhaitée', 'configurationglpiauto')],
                    ['key' => 'goal', 'type' => 'long', 'mandatory' => true, 'label' => __('Que voulez-vous savoir faire après cette formation ?', 'configurationglpiauto'),
                        'validate' => RequestFormLibraryCatalog::JUSTIFICATION_RULE],
                    ['key' => 'period', 'type' => 'date', 'mandatory' => true, 'label' => __('Période souhaitée', 'configurationglpiauto')],
                    ['key' => 'mode', 'type' => 'radio', 'mandatory' => true, 'label' => __('Format', 'configurationglpiauto'),
                        'options' => ['1' => 'Sans préférence', '2' => 'Sur place', '3' => 'À distance'], 'default' => '1'],
                    ['key' => 'found', 'type' => 'radio', 'mandatory' => true, 'label' => __('Avez-vous déjà repéré une formation ?', 'configurationglpiauto'),
                        'options' => self::NO_YES, 'default' => '1'],
                    ['key' => 'provider', 'type' => 'short', 'mandatory' => true, 'label' => __('Organisme et lien vers la formation', 'configurationglpiauto'),
                        'visible_if' => ['found', '2']],
                    ['key' => 'cost', 'type' => 'short', 'mandatory' => false, 'label' => __('Prix indiqué', 'configurationglpiauto'),
                        'visible_if' => ['found', '2']],
                    ['key' => 'program', 'type' => 'file', 'mandatory' => false, 'label' => __('Programme ou devis', 'configurationglpiauto'),
                        'visible_if' => ['found', '2']],
                    self::details(),
                ],
            ],
            'mission_abroad' => [
                'name' => "Demande de droit d'accès / mission à l'étranger",
                'description' => __("Préparer un déplacement professionnel à l'étranger. Votre responsable est mis en copie de la demande.", 'configurationglpiauto'),
                'branch' => 'rh',
                'path' => ['Organisation du travail'],
                'illustration' => 'world',
                'request_type' => 'demand',
                'title' => ['country', 'start', 'end'],
                'observer_supervisor' => true,
                'questions' => [
                    ['key' => 'country', 'type' => 'short', 'mandatory' => true, 'label' => __('Pays de destination', 'configurationglpiauto')],
                    ['key' => 'start', 'type' => 'date', 'mandatory' => true, 'label' => __('Date de début', 'configurationglpiauto')],
                    ['key' => 'end', 'type' => 'date', 'mandatory' => true, 'label' => __('Date de fin', 'configurationglpiauto')],
                    ['key' => 'needs', 'type' => 'checkbox', 'mandatory' => true, 'label' => __('De quoi avez-vous besoin ?', 'configurationglpiauto'),
                        'options' => ['1' => 'Accès à distance aux outils de l\'entreprise', '2' => 'Transport', '3' => 'Hébergement',
                            '4' => 'Matériel de prêt (ordinateur, téléphone)', '5' => 'Aide pour un visa ou une formalité', '6' => 'Rien de tout cela']],
                    ['key' => 'tools', 'type' => 'long', 'mandatory' => true, 'label' => __('Applications et dossiers partagés nécessaires', 'configurationglpiauto'),
                        'help' => __("Certains pays bloquent ou surveillent les connexions : le service informatique vérifie avant votre départ.", 'configurationglpiauto'),
                        'visible_if_contains' => ['needs', '1']],
                    ['key' => 'transport', 'type' => 'short', 'mandatory' => true, 'label' => __("Ville de départ et ville d'arrivée", 'configurationglpiauto'),
                        'visible_if_contains' => ['needs', '2']],
                    ['key' => 'lodging', 'type' => 'short', 'mandatory' => true, 'label' => __("Ville ou quartier souhaité pour l'hébergement", 'configurationglpiauto'),
                        'visible_if_contains' => ['needs', '3']],
                    ['key' => 'loan', 'type' => 'short', 'mandatory' => true, 'label' => __('Matériel nécessaire', 'configurationglpiauto'),
                        'visible_if_contains' => ['needs', '4']],
                    ['key' => 'reason', 'type' => 'long', 'mandatory' => false, 'label' => __('Motif / précisions', 'configurationglpiauto')],
                ],
            ],
        ];
    }

    /**
     * Achats & Logistique, Administratif.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function purchaseDefinitions(): array
    {
        return [
            'supply_order' => [
                'name' => "Demande d'achat ou commande de fournitures",
                'description' => __('Commander un article habituel, un nouvel article ou une prestation.', 'configurationglpiauto'),
                'branch' => 'achats',
                'path' => ['Sourcing & Commande'],
                'request_type' => 'demand',
                'title' => ['article'],
                'questions' => [
                    ['key' => 'kind', 'type' => 'radio', 'mandatory' => true, 'label' => __("Que faut-il acheter ?", 'configurationglpiauto'),
                        'options' => ['1' => 'Un article déjà commandé', '2' => 'Un nouvel article', '3' => 'Une prestation']],
                    ['key' => 'article', 'type' => 'short', 'mandatory' => true, 'label' => __('Article, référence ou prestation', 'configurationglpiauto')],
                    ['key' => 'quantity', 'type' => 'number', 'mandatory' => true, 'label' => __('Quantité', 'configurationglpiauto'),
                        'default' => 1, 'validate' => ['at_least', 1], 'visible_if_not' => ['kind', '3']],
                    ['key' => 'supplier', 'type' => 'short', 'mandatory' => false, 'label' => __('Fournisseur ou lien vers le produit (si connu)', 'configurationglpiauto'),
                        'visible_if_not' => ['kind', '1']],
                    ['key' => 'amount', 'type' => 'radio', 'mandatory' => true, 'label' => __('Montant estimé', 'configurationglpiauto'),
                        'options' => ['1' => 'Moins de 100 €', '2' => 'De 100 à 1 000 €', '3' => 'Plus de 1 000 €', '4' => 'Je ne sais pas'],
                        'visible_if_not' => ['kind', '1']],
                    ['key' => 'reason', 'type' => 'long', 'mandatory' => true, 'label' => __('Justification', 'configurationglpiauto'),
                        'validate' => RequestFormLibraryCatalog::JUSTIFICATION_RULE, 'visible_if_any' => ['amount', ['2', '3']]],
                    ['key' => 'quote', 'type' => 'file', 'mandatory' => false, 'label' => __('Devis (si vous en avez un)', 'configurationglpiauto'),
                        'visible_if_any' => ['amount', ['2', '3']]],
                    ['key' => 'date', 'type' => 'date', 'mandatory' => false, 'label' => __('Date souhaitée', 'configurationglpiauto')],
                    ['key' => 'delivery', 'type' => 'short', 'mandatory' => true, 'label' => __('Lieu de livraison ou de la prestation', 'configurationglpiauto')],
                    self::details(),
                ],
            ],
            'item_return' => [
                'name' => "Retour ou SAV d'un article",
                'description' => __('Renvoyer un article reçu, ou faire réparer un article en panne sous garantie.', 'configurationglpiauto'),
                'branch' => 'achats',
                'path' => ['Retours, SAV & Garanties'],
                'request_type' => 'demand',
                'title' => ['article'],
                'questions' => [
                    ['key' => 'article', 'type' => 'short', 'mandatory' => true, 'label' => __('Article concerné', 'configurationglpiauto')],
                    ['key' => 'kind', 'type' => 'radio', 'mandatory' => true, 'label' => __('Type de demande', 'configurationglpiauto'),
                        'options' => ['1' => 'Retour (non conforme ou erreur de commande)', '2' => 'SAV (panne sous garantie)']],
                    ['key' => 'order', 'type' => 'short', 'mandatory' => false, 'label' => __('Numéro de commande ou de bon de livraison', 'configurationglpiauto'),
                        'help' => __("Il figure sur le bon de livraison ou l'e-mail de confirmation ; il évite une recherche au service achats.", 'configurationglpiauto')],
                    ['key' => 'reason', 'type' => 'radio', 'mandatory' => true, 'label' => __('Motif', 'configurationglpiauto'),
                        'options' => ['1' => 'Erreur de commande', '2' => 'Article différent de la commande', '3' => 'Article abîmé à la réception'],
                        'visible_if' => ['kind', '1']],
                    ['key' => 'wish', 'type' => 'radio', 'mandatory' => true, 'label' => __('Que souhaitez-vous ?', 'configurationglpiauto'),
                        'options' => ['1' => 'Un échange', '2' => 'Un remboursement'], 'visible_if' => ['kind', '1']],
                    ['key' => 'serial', 'type' => 'short', 'mandatory' => true, 'label' => __('Référence ou numéro de série', 'configurationglpiauto'),
                        'visible_if' => ['kind', '2']],
                    self::problem(['kind', '2']),
                    ['key' => 'proof', 'type' => 'file', 'mandatory' => false, 'label' => __("Photo du défaut ou preuve d'achat", 'configurationglpiauto')],
                    self::details(),
                ],
            ],
            'relocation' => [
                'name' => "Demande de déménagement ou d'archivage",
                'description' => __('Déplacer des postes ou des bureaux, archiver ou détruire des documents.', 'configurationglpiauto'),
                'branch' => 'achats',
                'path' => ['Déménagement & Archivage'],
                'request_type' => 'demand',
                'title' => ['kind'],
                'sections' => [
                    [
                        'name' => __('Votre demande', 'configurationglpiauto'),
                        'questions' => [
                            ['key' => 'kind', 'type' => 'radio', 'mandatory' => true, 'label' => __('Type de demande', 'configurationglpiauto'),
                                'options' => ['1' => 'Déménagement de poste ou de bureau', '2' => 'Archivage de documents']],
                            ['key' => 'date', 'type' => 'date', 'mandatory' => true, 'label' => __('Date souhaitée', 'configurationglpiauto')],
                        ],
                    ],
                    [
                        'name' => __('Le déménagement', 'configurationglpiauto'),
                        'visible_if' => ['kind', '1'],
                        'questions' => [
                            ['key' => 'from', 'type' => 'short', 'mandatory' => true, 'label' => __('Emplacement de départ', 'configurationglpiauto')],
                            ['key' => 'to', 'type' => 'short', 'mandatory' => true, 'label' => __("Emplacement d'arrivée", 'configurationglpiauto')],
                            ['key' => 'desks', 'type' => 'number', 'mandatory' => true, 'label' => __('Nombre de postes de travail', 'configurationglpiauto'),
                                'default' => 1, 'validate' => ['at_least', 1]],
                            ['key' => 'content', 'type' => 'checkbox', 'mandatory' => true, 'label' => __('Que faut-il déplacer ?', 'configurationglpiauto'),
                                'options' => ['1' => 'Ordinateurs et écrans', '2' => 'Téléphones fixes', '3' => 'Imprimante ou copieur',
                                    '4' => 'Mobilier', '5' => 'Cartons']],
                        ],
                    ],
                    [
                        'name' => __('Les documents', 'configurationglpiauto'),
                        'visible_if' => ['kind', '2'],
                        'questions' => [
                            ['key' => 'pickup', 'type' => 'short', 'mandatory' => true, 'label' => __('Localisation à collecter', 'configurationglpiauto')],
                            ['key' => 'boxes', 'type' => 'number', 'mandatory' => true, 'label' => __('Nombre de cartons (environ)', 'configurationglpiauto'),
                                'default' => 1, 'validate' => ['at_least', 1]],
                            ['key' => 'fate', 'type' => 'radio', 'mandatory' => true, 'label' => __('Que faire des documents ?', 'configurationglpiauto'),
                                'options' => ['1' => 'Les conserver aux archives', '2' => 'Les détruire de façon confidentielle']],
                            ['key' => 'keep_until', 'type' => 'date', 'mandatory' => false, 'label' => __("À conserver jusqu'au (si connu)", 'configurationglpiauto'),
                                'visible_if' => ['fate', '1']],
                            ['key' => 'destroy_ok', 'type' => 'user', 'mandatory' => true, 'label' => __('Responsable qui autorise la destruction', 'configurationglpiauto'),
                                'visible_if' => ['fate', '2']],
                        ],
                    ],
                    [
                        'name' => __('Précisions', 'configurationglpiauto'),
                        'questions' => [self::details()],
                    ],
                ],
            ],
            'invoice' => [
                'name' => 'Demande liée à une facture ou un paiement',
                'description' => __('Poser une question sur une facture ou demander le paiement d\'un fournisseur.', 'configurationglpiauto'),
                'branch' => 'administratif',
                'path' => ['Finance & Comptabilité'],
                'request_type' => 'demand',
                'title' => ['reference'],
                'questions' => [
                    ['key' => 'kind', 'type' => 'radio', 'mandatory' => true, 'label' => __('Type de demande', 'configurationglpiauto'),
                        'options' => ['1' => 'Question sur une facture reçue', '2' => 'Demande de paiement fournisseur', '3' => 'Autre']],
                    ['key' => 'reference', 'type' => 'short', 'mandatory' => true, 'label' => __('Numéro de facture ou référence', 'configurationglpiauto'),
                        'help' => __("Sans numéro, indiquez l'objet de la demande en quelques mots.", 'configurationglpiauto')],
                    ['key' => 'supplier', 'type' => 'short', 'mandatory' => true, 'label' => __('Fournisseur', 'configurationglpiauto'),
                        'visible_if_any' => ['kind', ['1', '2']]],
                    ['key' => 'question', 'type' => 'radio', 'mandatory' => true, 'label' => __('Votre question porte sur', 'configurationglpiauto'),
                        'options' => ['1' => 'Le montant', '2' => 'La date ou l\'état du paiement', '3' => 'Une facture que je ne reconnais pas', '4' => 'Autre'],
                        'visible_if' => ['kind', '1']],
                    ['key' => 'amount', 'type' => 'short', 'mandatory' => true, 'label' => __('Montant à payer, taxes comprises', 'configurationglpiauto'),
                        'validate' => ['regex', RequestFormLibraryCatalog::HAS_DIGIT], 'visible_if' => ['kind', '2']],
                    ['key' => 'due', 'type' => 'date', 'mandatory' => true, 'label' => __('À payer avant le', 'configurationglpiauto'),
                        'visible_if' => ['kind', '2']],
                    ['key' => 'bank', 'type' => 'radio', 'mandatory' => true, 'label' => __('Le fournisseur a-t-il changé de coordonnées bancaires ?', 'configurationglpiauto'),
                        'help' => __("Un faux changement de compte est une fraude courante : appelez le fournisseur à un numéro que vous connaissez déjà, pas à celui de l'e-mail reçu.", 'configurationglpiauto'),
                        'options' => self::YES_NO_UNKNOWN, 'visible_if' => ['kind', '2']],
                    ['key' => 'invoice', 'type' => 'file', 'mandatory' => true, 'label' => __('Facture à payer', 'configurationglpiauto'),
                        'visible_if' => ['kind', '2']],
                    ['key' => 'proof', 'type' => 'file', 'mandatory' => false, 'label' => __('Justificatif (facture, bon de commande...)', 'configurationglpiauto'),
                        'visible_if_not' => ['kind', '2']],
                    self::details(),
                ],
            ],
        ];
    }

    /**
     * Sécurité & Protection des Personnes.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function safetyDefinitions(): array
    {
        return [
            'access_badge' => [
                'name' => "Demande de badge d'accès",
                'description' => __('Obtenir un badge, ouvrir une zone supplémentaire ou remplacer un badge perdu. Un responsable approuve la demande.', 'configurationglpiauto'),
                'branch' => 'securite',
                'path' => ["Contrôle d'Accès & Badges"],
                'request_type' => 'demand',
                'title' => ['zone', 'start'],
                'approval' => 'approver',
                'questions' => [
                    ['key' => 'motive', 'type' => 'radio', 'mandatory' => true, 'label' => __('Demande', 'configurationglpiauto'),
                        'options' => ['1' => 'Premier badge', '2' => 'Zone supplémentaire', '3' => 'Badge perdu ou volé', '4' => 'Badge abîmé']],
                    ['key' => 'lost', 'type' => 'date', 'mandatory' => true, 'label' => __('Date de la perte ou du vol', 'configurationglpiauto'),
                        'help' => __("Appelez aussi tout de suite l'accueil ou la sécurité pour faire bloquer l'ancien badge.", 'configurationglpiauto'),
                        'visible_if' => ['motive', '3']],
                    ['key' => 'beneficiary', 'type' => 'radio', 'mandatory' => true, 'label' => __('Pour qui ?', 'configurationglpiauto'),
                        'options' => ['1' => 'Pour moi', '2' => 'Pour un collègue', '3' => 'Pour un visiteur ou un prestataire'], 'default' => '1'],
                    ['key' => 'colleague', 'type' => 'user', 'mandatory' => true, 'label' => __('Collègue concerné', 'configurationglpiauto'),
                        'visible_if' => ['beneficiary', '2']],
                    ['key' => 'visitor', 'type' => 'short', 'mandatory' => true, 'label' => __('Nom et société du visiteur', 'configurationglpiauto'),
                        'visible_if' => ['beneficiary', '3']],
                    ['key' => 'zone', 'type' => 'short', 'mandatory' => true, 'label' => __('Zone ou local concerné', 'configurationglpiauto')],
                    ['key' => 'start', 'type' => 'date', 'mandatory' => true, 'label' => __("Date de début d'accès", 'configurationglpiauto')],
                    ['key' => 'duration', 'type' => 'radio', 'mandatory' => true, 'label' => __('Durée', 'configurationglpiauto'),
                        'options' => ['1' => 'Temporaire (date de fin)', '2' => 'Permanente'], 'default' => '1'],
                    ['key' => 'end', 'type' => 'date', 'mandatory' => true, 'label' => __("Date de fin d'accès", 'configurationglpiauto'),
                        'visible_if' => ['duration', '1']],
                    ['key' => 'approver', 'type' => 'user', 'mandatory' => true, 'label' => __('Responsable qui valide la demande', 'configurationglpiauto')],
                    self::details(),
                ],
            ],
            'workplace_safety' => [
                'name' => 'Demande liée à la santé et sécurité au travail',
                'description' => __('Signaler un danger, déclarer un accident du travail ou demander un équipement de protection.', 'configurationglpiauto'),
                'branch' => 'securite',
                'path' => ['Santé & Sécurité au Travail'],
                'request_type' => 'demand',
                'title' => ['kind'],
                'sections' => [
                    [
                        'name' => __('Votre demande', 'configurationglpiauto'),
                        'help' => __("Si quelqu'un est en danger, appelez d'abord les secours.", 'configurationglpiauto'),
                        'questions' => [
                            ['key' => 'kind', 'type' => 'radio', 'mandatory' => true, 'label' => __('Type de demande', 'configurationglpiauto'),
                                'options' => ['1' => "Signalement d'un risque ou danger", '2' => "Déclaration d'un accident du travail",
                                    '3' => 'Demande liée aux équipements de protection (EPI)', '4' => 'Autre']],
                            ['key' => 'other', 'type' => 'long', 'mandatory' => true, 'label' => __('Votre demande', 'configurationglpiauto'),
                                'visible_if' => ['kind', '4']],
                        ],
                    ],
                    [
                        'name' => __('Le danger', 'configurationglpiauto'),
                        'visible_if' => ['kind', '1'],
                        'questions' => [
                            ['key' => 'risk_location', 'type' => 'short', 'mandatory' => true, 'label' => __('Localisation précise', 'configurationglpiauto')],
                            ['key' => 'risk', 'type' => 'long', 'mandatory' => true, 'label' => __('Ce que vous avez constaté', 'configurationglpiauto')],
                            ['key' => 'present', 'type' => 'radio', 'mandatory' => true, 'label' => __('Le danger est-il encore présent ?', 'configurationglpiauto'),
                                'options' => self::YES_NO_UNKNOWN],
                            self::photo(),
                        ],
                    ],
                    [
                        'name' => __("L'accident", 'configurationglpiauto'),
                        'help' => __("Ne donnez aucun détail médical ici : l'employeur doit seulement connaître les faits, et vite, car les délais de déclaration sont courts.", 'configurationglpiauto'),
                        'visible_if' => ['kind', '2'],
                        'questions' => [
                            ['key' => 'victim', 'type' => 'short', 'mandatory' => true, 'label' => __('Personne accidentée (prénom et nom)', 'configurationglpiauto'),
                                'validate' => ['regex', RequestFormLibraryCatalog::FIRST_AND_LAST_NAME]],
                            ['key' => 'accident_date', 'type' => 'date', 'mandatory' => true, 'label' => __("Date de l'accident", 'configurationglpiauto')],
                            ['key' => 'accident_place', 'type' => 'short', 'mandatory' => true, 'label' => __("Heure et lieu de l'accident", 'configurationglpiauto')],
                            ['key' => 'facts', 'type' => 'long', 'mandatory' => true, 'label' => __("Que s'est-il passé ?", 'configurationglpiauto'),
                                'validate' => RequestFormLibraryCatalog::JUSTIFICATION_RULE],
                            ['key' => 'witness', 'type' => 'radio', 'mandatory' => true, 'label' => __('Y a-t-il un témoin ?', 'configurationglpiauto'),
                                'options' => self::NO_YES],
                            ['key' => 'witness_name', 'type' => 'short', 'mandatory' => true, 'label' => __('Nom du témoin', 'configurationglpiauto'),
                                'visible_if' => ['witness', '2']],
                        ],
                    ],
                    [
                        'name' => __("L'équipement de protection", 'configurationglpiauto'),
                        'visible_if' => ['kind', '3'],
                        'questions' => [
                            ['key' => 'protection', 'type' => 'checkbox', 'mandatory' => true, 'label' => __('Équipement demandé', 'configurationglpiauto'),
                                'options' => ['1' => 'Chaussures de sécurité', '2' => 'Gants', '3' => 'Casque', '4' => 'Lunettes',
                                    '5' => 'Protections auditives', '6' => 'Vêtement de travail', '7' => 'Autre']],
                            ['key' => 'protection_other', 'type' => 'short', 'mandatory' => true, 'label' => __('Autre matériel', 'configurationglpiauto'),
                                'visible_if_contains' => ['protection', '7']],
                            ['key' => 'size', 'type' => 'short', 'mandatory' => false, 'label' => __('Taille ou pointure', 'configurationglpiauto')],
                            ['key' => 'use', 'type' => 'short', 'mandatory' => true, 'label' => __('Pour quoi faire ?', 'configurationglpiauto')],
                        ],
                    ],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function location(): array
    {
        return ['key' => 'location', 'type' => 'short', 'mandatory' => true, 'label' => __('Localisation précise', 'configurationglpiauto'),
            'help' => __('Bâtiment, étage, bureau ou salle.', 'configurationglpiauto')];
    }

    /**
     * Description obligatoire quand la réponse choisie n'en dit pas assez (« Autre »).
     *
     * @param array{0: string, 1: string} $visibleIf
     * @return array<string, mixed>
     */
    private static function problem(array $visibleIf): array
    {
        return ['key' => 'problem', 'type' => 'long', 'mandatory' => true, 'label' => __('Description du problème', 'configurationglpiauto'),
            'visible_if' => $visibleIf];
    }

    /** @return array<string, mixed> */
    private static function photo(): array
    {
        return ['key' => 'photo', 'type' => 'file', 'mandatory' => false, 'label' => __('Photo (facultatif)', 'configurationglpiauto')];
    }

    /** @return array<string, mixed> */
    private static function details(): array
    {
        return ['key' => 'details', 'type' => 'long', 'mandatory' => false, 'label' => __('Précisions complémentaires', 'configurationglpiauto')];
    }
}
