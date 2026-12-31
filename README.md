# Configuration GLPI Auto

[![Licence: GPLv3](https://img.shields.io/badge/licence-GPLv3-blue)](LICENSE) [![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)](composer.json) [![GLPI 11 | 12](https://img.shields.io/badge/GLPI-11%20%7C%2012-green)](setup.php) [![CI](https://img.shields.io/github/actions/workflow/status/parime/Configuration-glpi-auto/continuous-integration.yml?branch=main&label=CI)](https://github.com/parime/Configuration-glpi-auto/actions/workflows/continuous-integration.yml) [![Version](https://img.shields.io/github/v/release/parime/Configuration-glpi-auto?label=version)](https://github.com/parime/Configuration-glpi-auto/releases/latest) [![Téléchargements](https://img.shields.io/github/downloads/parime/Configuration-glpi-auto/total?label=t%C3%A9l%C3%A9chargements)](https://github.com/parime/Configuration-glpi-auto/releases) [![PHPStan niveau 6](https://img.shields.io/badge/PHPStan-niveau%206-brightgreen)](phpstan.neon) [![Barrière qualité](https://sonarcloud.io/api/project_badges/measure?project=parime_Configuration-glpi-auto&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=parime_Configuration-glpi-auto) [![Couverture](https://sonarcloud.io/api/project_badges/measure?project=parime_Configuration-glpi-auto&metric=coverage)](https://sonarcloud.io/summary/new_code?id=parime_Configuration-glpi-auto) [![Sécurité](https://sonarcloud.io/api/project_badges/measure?project=parime_Configuration-glpi-auto&metric=security_rating)](https://sonarcloud.io/summary/new_code?id=parime_Configuration-glpi-auto) [![Fiabilité](https://sonarcloud.io/api/project_badges/measure?project=parime_Configuration-glpi-auto&metric=reliability_rating)](https://sonarcloud.io/summary/new_code?id=parime_Configuration-glpi-auto) [![Maintenabilité](https://sonarcloud.io/api/project_badges/measure?project=parime_Configuration-glpi-auto&metric=sqale_rating)](https://sonarcloud.io/summary/new_code?id=parime_Configuration-glpi-auto) [![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parime/Configuration-glpi-auto/badge)](https://scorecard.dev/viewer/?uri=github.com/parime/Configuration-glpi-auto)

🇫🇷 **Français** | [🇬🇧 English](README.en.md)

<p align="center"><strong>Passez d'un GLPI vierge à une plateforme de service prête à l'emploi grâce à un assistant guidé, puis gardez-la sûre avec un audit de configuration continu.</strong></p>

**Pour qui ?** L'administrateur qui installe GLPI pour la première fois, l'équipe qui doit déployer la même configuration sur plusieurs sites ou clients (MSP), et celle qui veut vérifier qu'une instance existante reste bien réglée.

Une installation GLPI neuve est une page blanche : aucune entité, aucun calendrier, aucun SLA, aucune catégorie de ticket, aucun modèle. Tout configurer correctement à la main, en respectant les bonnes pratiques ITIL et les exigences ISO 27001, prend typiquement plusieurs jours à un administrateur qui découvre GLPI, avec le risque d'oublier un réglage important (escalade SLA, classification documentaire, droits par site...). Ce plugin condense ce travail en un assistant guidé de 20 étapes : vous répondez à des questions sur votre organisation, l'assistant construit la configuration correspondante, et rien n'est créé dans GLPI avant que vous ne validiez le récapitulatif final.

> Voir [CHANGELOG.md](CHANGELOG.md) pour l'historique des versions publiées (badge « Latest
> Release » ci-dessus pour la dernière en date) et [ROADMAP.md](ROADMAP.md) pour ce qui est prévu.

📖 **[Voir le tutoriel complet](docs/TUTORIAL.md)** : les 20 étapes de l'assistant, une capture
d'écran par étape (disponible en français et en anglais).

## Par où commencer ?

Choisissez votre rôle : chaque parcours tient en quelques étapes, avec les menus exacts
([tous les parcours](docs/ROLES.md)).

| Vous êtes... | Vous voulez... | Parcours |
|---|---|---|
| Administrateur GLPI | Installer le plugin et lancer l'assistant (première configuration en 10 étapes) | [Administrateur GLPI](docs/ROLES.md#administrateur-glpi) |
| Responsable du parc | Statuts, lieux, types d'actifs, dictionnaires, contrôles du parc | [Responsable du parc](docs/ROLES.md#responsable-du-parc) |
| Responsable du helpdesk | Catalogue de formulaires, SLA, réception des tickets par e-mail | [Responsable du helpdesk](docs/ROLES.md#responsable-du-helpdesk) |
| Auditeur de configuration | Vérifier l'instance et suivre les écarts | [Auditeur de configuration](docs/ROLES.md#auditeur-de-configuration) |

## Table des matieres

- [Par où commencer ?](#par-où-commencer-)
- [Ce qui le distingue](#ce-qui-le-distingue)
- [Aperçu](#aperçu)
- [Fonctionnalites](#fonctionnalites)
- [Prerequis](#prerequis)
- [Installation](#installation)
- [Utilisation](#utilisation)
- [Sauvegarde des données du plugin](#sauvegarde-des-données-du-plugin)
- [Documentation](#documentation)
- [Contribution](#contribution)
- [Licence](#licence)

## Ce qui le distingue

- **Rien n'est créé avant la fin** : les 20 étapes ne font que composer une configuration en mémoire, avec un aperçu qui se met à jour en direct (voir capture ci-dessous) ; vous pouvez revenir en arrière, tout changer, recommencer, sans jamais polluer GLPI avant de valider le récapitulatif final.
- **Un mode express pour les pressés** : un seul clic à l'étape 1 applique directement les réglages recommandés du profil choisi, sans parcourir les 19 étapes suivantes une à une : pour une installation simple, une instance GLPI opérationnelle en quelques secondes.
- **Pensé multi-site et MSP dès le départ** : la même arborescence d'entités, les mêmes SLA et la même personnalisation graphique peuvent être différenciés par site ou par client, sans jongler entre plusieurs installations GLPI séparées.
- **Conformité ISO 27001 intégrée** : rubriques documentaires et niveaux de criticité de la base de connaissances sont proposés dès l'assistant, pas ajoutés après coup en fouillant la documentation GLPI.
- **Une instance qui reste propre après l'installation** : l'audit de configuration note le durcissement de l'instance en pourcentage, compare deux audits, corrige en un clic ce qui est sans ambiguïté et envoie un rapport périodique ; la configuration s'exporte en Blueprint JSON, se réapplique ailleurs ou en ligne de commande, et les écarts sont signalés.
- **Zéro donnée orpheline** : chaque réglage proposé (catégories, statuts, modèles...) est directement utilisable : le catalogue de services généré à l'étape 7 route déjà automatiquement vers la bonne catégorie créée à l'étape 6, par exemple.

## Aperçu

**Le choix du profil de départ** : quatre profils prédéfinis pré-remplissent les 19 étapes suivantes avec des valeurs adaptées à votre organisation, ajustables ensuite à volonté ; un mode express applique directement les réglages recommandés sans repasser par chaque étape :

![Étape 1 : choix du profil et mode express](docs/screenshots/catalogue/01-assistant-profil-et-mode-express.png)

**La structure d'entités, avec aperçu en direct** : mono-site, multi-site ou MSP : l'arborescence se construit à gauche, l'aperçu à droite se met à jour à chaque changement, avant tout enregistrement :

![Étape 2 : structure des entités et aperçu en direct](docs/screenshots/catalogue/02-structure-des-entites-apercu.png)

Toutes les autres captures d'écran (les 20 étapes en détail) sont dans le [tutoriel](docs/TUTORIAL.md).

## Fonctionnalites

- Assistant graphique en 20 etapes avec barre de progression et un mode express (application
  directe des reglages recommandes, sans repasser par chaque etape)
- 4 profils predefinis (Installation simple, Plusieurs sites ou services, Plusieurs entreprises
  clientes / MSP, Personnalise) qui pre-remplissent les etapes suivantes avec des valeurs adaptees
- Structure d'entites (mono-site, multi-site, ou MSP) avec apercu en temps reel
- Calendrier, SLA/OLA avec escalade automatique entre niveaux de support (N1 -> N2 -> N3), jours
  feries a date fixe par pays (calendrier dedie par pays, France par defaut)
- Categories de tickets thematiques (11 branches selectionnables, jusqu'a 3 niveaux) et catalogue
  de services en libre-service (formulaires natifs GLPI 11 et 12, routage automatique vers la bonne
  categorie, sections et questions conditionnelles, urgence, appareil, observateurs et approbation
  repris des reponses, mise a jour sans doublon des formulaires non retouches)
- Statuts d'elements, statuts de projet supplementaires et raisons d'attente avec relance/cloture
  automatiques
- Si le plugin assetsign-glpi est actif : ses declencheurs de fiches (remise, restitution, don,
  vente, destruction, reforme) relies aux statuts crees, sans jamais modifier un reglage existant
- Si le plugin Inventaire Docker (0.7.0 et plus) est actif : une etape declare ses connexions
  Portainer, WUD, Harbor et Kubernetes, chacune testee avant l'enregistrement (secret chiffre par le
  plugin avec la cle de GLPI), sans import automatique ni modification d'une connexion existante
- Reception des tickets par e-mail : collecteurs GLPI crees desactives (mot de passe chiffre par
  GLPI, jamais conserve par le plugin), routage par boite vers une entite, une categorie et un
  groupe, refus des reponses automatiques et des erreurs de distribution, test de connexion
- Personnalisation graphique : couleur et logo, palette GLPI native ou personnalisee, reglages
  differencies par client/site en mode MSP
- Modeles de tickets (simplifie / complet) assignes automatiquement selon le profil GLPI de
  l'utilisateur, droits LDAP (par site et par fonction/departement)
- Bibliotheques de gabarits de taches, solutions, suivis et validations, avec variables Twig
  dynamiques (donnees reelles du ticket/demandeur), modeles de changement et de probleme
- Bibliotheque de modeles de tickets pour les taches recurrentes courantes (revue utilisateurs,
  maintenance, mises a jour) - contenu pret a l'emploi, aucune planification automatique imposee
- Lieux, fabricants, categories de base de connaissances, rubriques documentaires (classification
  ISO 27001) et niveaux de criticite, intitules du module Projets
- Actifs personnalises optionnels : Vehicule, Serveur, Local (branches dediees), Securite incendie
  & premiers secours et Securite physique (alignes ISO/IEC 27001 Annexe A.7), avec leurs propres
  champs de conformite (dates de verification, garantie...)
- Types de licence logicielle, types de certificat (SSL/TLS, signature de code, S/MIME...) et types
  d'instance de base de donnees, en plus des types de materiel standards (ordinateurs, ecrans,
  reseau, peripheriques, telephones)
- Activation optionnelle de l'inventaire natif de GLPI (agents FusionInventory/GLPI Agent)
- Proposition d'imposer la double authentification native de GLPI aux profils a privileges
  (Super-Admin, Admin, Technicien), au choix de l'administrateur
- Audit de configuration de l'instance GLPI (comptes par defaut, politique de mots de passe,
  comptes a privileges sans double authentification,
  notifications, SLA, statuts...) avec correction en un clic quand le bon reglage est sans
  ambiguite, verification continue et rapport periodique par e-mail (hebdomadaire ou mensuel,
  notification GLPI modifiable, aucun secret transmis)
- Flux RSS utiles (avis de securite CERT-FR, notes de version GLPI) et suivi de la version du
  plugin par rapport a la derniere release GitHub
- Import de tickets depuis Jira, par export CSV ou directement par l'API REST (Jira Cloud ou Data
  Center, jeton jamais enregistre) : apercu a blanc des correspondances de statuts et de types,
  commentaires en suivis, dates d'origine, reimport sans doublon, aucune notification envoyee
- Import de tickets depuis iTop par son API REST/JSON, en lecture seule (compte ou jeton jamais
  enregistre) : organisations proposees en entites, journaux public et prive en suivis, solution et
  dates d'origine, serveurs, PC et logiciels en option, reimport sans doublon
- Import de tickets depuis Zendesk, Freshdesk et Znuny (ou OTRS 6) par leur API, en lecture seule (acces
  jamais enregistre) : conversations en suivis, notes internes en suivis prives, dates d'origine, limites
  de debit respectees, lecture reprise apres une coupure, reimport sans doublon
- Import generique de tickets depuis un fichier CSV (autre outil d'assistance, tableur) :
  correspondance des colonnes proposee d'apres les en-tetes et enregistrable comme modele
  (export/import JSON), apercu a blanc avec correspondance des statuts, types, priorites et
  categories, commentaires et pieces jointes, reimport sans doublon par identifiant d'origine ;
  modele osTicket pret a l'emploi
- Note de durcissement en %, historique et comparaison de deux audits, fin de support du materiel et
  des systemes, sessions actives et re-authentification, exposition de l'instance (HTTPS, cookies,
  dossiers files/ et config/, mode debogage), acces par API (clients, jetons, OAuth), sante des actions automatiques et de la file des notifications,
  etat de la base de donnees, conservation des journaux, configuration inutilisee (categories, groupes,
  modeles, regles, profils, entites), controles personnalises, correspondance
  indicative avec ISO/IEC 27001, CIS Controls et le guide d'hygiene de l'ANSSI
- Configuration exportee en Blueprint JSON et reappliquee sur une autre instance, depuis la page
  « Profils et Blueprints » ou en ligne de commande (`bin/console`), ecarts au Blueprint signales,
  historique des configurations appliquees avec restauration
- Espaces par service (RH, services generaux, juridique) prepares en brouillon puis publies dans l'entite
  choisie : groupe, categories, formulaires, articles de FAQ et collecteur desactive, apercu et
  confirmation, sans doublon, textes en francais ou en anglais
- Plan d'adressage colle depuis un tableur ou importe en CSV : VLAN et reseaux IP crees, controles
  de coherence
- Referentiels importes depuis un tableau CSV (entites, lieux, groupes, categories de tickets et de
  la base de connaissances, fabricants) : modeles a telecharger, correspondance des colonnes
  enregistree pour le prochain fichier, apercu obligatoire, sans doublon, lignes reprises dans un
  Blueprint ; modeles prets a l'emploi pour le plugin Data Injection (fournisseurs, contacts, materiel)
- Parc importe depuis un tableau CSV, avec prereglage Snipe-IT : types natifs et actifs personnalises,
  type choisi par categorie, apercu obligatoire, sans doublon, annulation depuis l'historique
- Regles creees en masse depuis un tableau CSV : habilitations (attribut LDAP ou SSO vers profil,
  entite, groupe), tickets (categorie ou demandeur vers groupe technicien), entite a l'inventaire ;
  apercu obligatoire, regles desactivees par defaut, sans doublon, annulation depuis l'historique
- Onglet « Ma journee » sur l'accueil de GLPI (desactive par defaut) : tickets ranges selon l'urgence et
  l'impact, temps restant avant les prochaines echeances, agenda du jour
- Carte de la base de connaissances et parcours guides par questions et reponses, dans la base et dans
  l'interface simplifiee (desactives par defaut), selon les droits de lecture de GLPI
- Defis d'equipe et badges personnels dans « Ma journee » (desactives par defaut) : un objectif de qualite
  commun a un groupe, aucun classement de personnes, badges visibles de leur seul proprietaire sauf accord
- Fusion des doublons dans les intitules (modeles, types, systemes, logiciels)
- Interface traduite en 7 langues (francais, anglais, allemand, italien, espagnol, polonais,
  portugais)

## Prerequis

- PHP 8.2+
- GLPI 11.0+ ou GLPI 12 (un seul paquet pour les deux versions, il s'adapte au chargement)

Sur GLPI 12 (verifie en CI sur GLPI 12.0.1, et a chaque PR) :

- les "categories de la base de connaissances" deviennent des articles conteneurs sous l'article
  racine (GLPI 12 a supprime les categories) ;
- chaque OLA est rattache au groupe "Support N1" (GLPI 12 exige un groupe par OLA) ;
- GLPI 12.0.1 ou plus recent conseille : en 12.0.0, l'element choisi dans une question de type
  "Element" d'un formulaire (vehicule, salle, equipement) n'etait pas lie au ticket cree (bug du coeur
  GLPI, glpi-project/glpi#25903, corrige en 12.0.1). GLPI 11 n'est pas concerne.
- Base de donnees : celle exigee par GLPI 11 (MySQL 8.0+ ou MariaDB 10.6+) ; GLPI ne prend pas en
  charge PostgreSQL

## Installation

Pas de package Composer (GLPI n'est pas distribue via Packagist). Deux facons de recuperer le
plugin :

### Methode recommandee : archive de release (aucun Git ni Composer requis)

Ideal pour une instance GLPI en production, y compris dans un conteneur Docker minimal.

1. Telechargez `configuration-glpi-auto-X.Y.Z.zip` depuis les
   [Releases GitHub](https://github.com/parime/Configuration-glpi-auto/releases) (dernier
   badge « Latest Release » en haut de cette page).
2. Extrayez l'archive dans le dossier `plugins/` de votre instance GLPI :
   ```bash
   cd /chemin/vers/glpi/plugins
   unzip configuration-glpi-auto-X.Y.Z.zip
   ```
   L'archive contient deja un dossier `configurationglpiauto/` a la racine, avec `vendor/` inclus
   (aucune etape `composer install` necessaire sur le serveur cible), pas de renommage a faire.
3. Installez et activez, depuis l'interface (**Configuration > Plugins**, chercher
   « Configuration GLPI Auto ») ou en ligne de commande :
   ```bash
   php bin/console plugin:install configurationglpiauto
   php bin/console plugin:activate configurationglpiauto
   ```

### Depuis le code source (pour contribuer ou developper)

`vendor/autoload.php` est requis au runtime (autoload PSR-4 de `src/`, voir `setup.php`) mais le
plugin n'a aucune dependance de production reelle (`composer.json` : `php >= 8.2` uniquement),
donc `composer install --no-dev` est rapide, sans rien telecharger d'autre.

```bash
cd /chemin/vers/glpi/plugins
git clone https://github.com/parime/Configuration-glpi-auto.git
mv Configuration-glpi-auto configurationglpiauto
cd configurationglpiauto
composer install --no-dev
```

Puis installez/activez comme ci-dessus (UI ou `bin/console`).

### Mettre a jour

Le plugin est dans le [catalogue des plugins GLPI](https://plugins.glpi-project.org/#/plugin/configurationglpiauto) :
avec une cle GLPI Network, GLPI signale et installe les mises a jour (Configuration > Plugins > Marketplace). Sinon,
recuperez le nouveau code par la meme methode qu'a l'installation (nouvelle release ZIP, ou
`git pull` + `composer install --no-dev` si installe depuis les sources), puis relancez
`plugin:install --force` (migration de base si necessaire) et `plugin:activate`. Les donnees du
plugin sont copiees avant chaque migration : voir
[Sauvegarde des données du plugin](#sauvegarde-des-données-du-plugin).

### Stack de test Docker

Un stack Docker (GLPI + MariaDB) pret a l'emploi pour tester le plugin est fourni dans
`docker-compose.test.yml` : voir les commentaires en tete de fichier pour la marche a suivre
complete (installation de GLPI, du plugin, pieges de permissions/cache connus).

## Utilisation

Une fois le plugin active, l'assistant est accessible depuis **Configuration > Profils de
configuration > Configuration**. Choisissez un profil de depart (etape 1), puis parcourez les 19
etapes en ajustant chaque reglage a vos besoins ; rien n'est cree dans GLPI avant la derniere
etape (Recapitulatif). Le mode express (bouton disponible des l'etape 1) applique directement les
reglages recommandes du profil choisi, sans repasser par chaque etape. Voir le
[tutoriel](docs/TUTORIAL.md) pour une capture d'ecran de chaque etape.

## Sauvegarde des données du plugin

Le plugin sauvegarde ses données avant de les modifier ou de les supprimer : une désinstallation
faite par erreur ou une mise à jour qui échoue à mi-chemin (MariaDB n'annule pas une modification
de structure) ne coûte pas les données. Composant commun à nos plugins (modèle
`glpi-plugin-template`). La page **Sauvegardes** de **Configuration > Plugins > Configuration
GLPI Auto** (onglet « Général ») résume tout cela : contenu, emplacement, fichiers présents avec leur contrôle
d'intégrité, commandes.

**Ce qui est sauvegardé** : toutes les tables du plugin (structure et lignes : réglages de
l'assistant, Blueprints, espaces de service, parcours guidés, défis d'équipe et accords de partage des badges, historique et points de sauvegarde, profils d'import CSV, correspondance
des tickets importés (Jira, iTop, Zendesk, Freshdesk, Znuny, CSV), historique des audits, essais et blocages de connexion, journal
antivirus...), ses réglages rangés dans la configuration de GLPI (antivirus, « Ma journée », carte de la base de connaissances, arrivées et départs,
catégories de sécurité, couleur des notifications) et ses droits dans chaque profil. Les objets que
l'assistant crée dans GLPI (entités, lieux, catégories, SLA, gabarits, formulaires...) sont des
objets de GLPI : la désinstallation ne les supprime pas, ils ne sont donc pas dans la sauvegarde.
Les notifications du plugin et les réglages de ses actions automatiques non plus : la
réinstallation les recrée avec leurs valeurs par défaut.

**Quand** :

- **avant la désinstallation** : export complet. Si l'export échoue (disque plein, dossier non
  inscriptible), la désinstallation s'arrête avec un message, **rien n'est supprimé** et le plugin
  reste installé ;
- **avant chaque mise à jour** : copie `pre-update-<version>.jsonl.gz`. Elle n'est **jamais
  écrasée** : si la mise à jour échoue puis est relancée, la copie garde l'état d'avant la première
  tentative. Si la copie échoue, la mise à jour n'est pas lancée ;
- **à la demande** : `plugins:configurationglpiauto:backup:create`.

**Où** : `files/_plugins/configurationglpiauto/backups/` (sous le dossier des fichiers de GLPI,
hors de la racine web), dossier lisible par le seul compte du serveur web (fichiers en 0600). Aucune
page de GLPI ne télécharge ces fichiers ; la page **Sauvegardes** en montre seulement la liste,
aux profils qui peuvent modifier la configuration de GLPI depuis l'entité racine.

**Restaurer** (console, dans le dossier de GLPI, avec le compte du serveur web) :

```sh
php bin/console plugins:configurationglpiauto:backup:list                        # sauvegardes présentes
php bin/console plugins:configurationglpiauto:backup:restore <fichier>           # simulation : rien n'est écrit
php bin/console plugins:configurationglpiauto:backup:restore <fichier> --apply   # restauration
php bin/console plugins:configurationglpiauto:backup:rollback [--apply]          # copie d'avant la dernière mise à jour
```

- Après une désinstallation, **réinstallez et activez d'abord le plugin** (les commandes n'existent
  que pour un plugin activé), puis restaurez le fichier `uninstall-<date>-<heure>.jsonl.gz`.
- La simulation affiche, table par table, le nombre de lignes de la sauvegarde et le nombre de
  lignes actuelles qu'elles remplaceraient. Avec `--apply`, l'état remplacé est d'abord sauvegardé
  (`pre-restore-<date>-<heure>.jsonl.gz`).
- `backup:list` (et la page **Sauvegardes** des réglages du plugin) affiche la **version des
  données** de chaque sauvegarde et, pour une copie d'avant mise à jour, la version **vers
  laquelle** la mise à jour allait (colonne « Avant la mise à jour vers »). Version des données
  « Inconnu » : copie prise avant que le plugin ne l'enregistre (première mise à jour depuis la
  1.45.0 ou une version antérieure).
- Des données plus anciennes que le plugin installé (ou une copie d'avant mise à jour de version
  inconnue) repassent le plugin **à mettre à jour** : lancez sa mise à jour (**Configuration > Plugins**) pour rejouer
  la migration, puis activez-le. Des données d'une version plus récente sont refusées.
- Les fichiers sont signés avec la clé de chiffrement de GLPI (`config/glpicrypt.key`) : un fichier
  modifié, tronqué ou venu d'une autre instance de GLPI est refusé avant toute écriture. Pour
  restaurer sur un autre serveur, il faut la même clé.

**Si le plugin ne s'active plus après une mise à jour ratée** : GLPI ne charge les commandes que
d'un plugin activé. Pour lancer le retour arrière, remettez le plugin à l'état « activé » pour la
version de ses fichiers (version affichée dans **Configuration > Plugins**), sur une base
sauvegardée :

```sql
UPDATE glpi_plugins SET state = 1, version = '<version des fichiers>' WHERE directory = 'configurationglpiauto';
```

puis `php bin/console plugins:configurationglpiauto:backup:rollback` (simulation) et
`php bin/console plugins:configurationglpiauto:backup:rollback --apply`. Le plugin repasse « à
mettre à jour » ; corrigez la cause de l'échec, puis relancez la mise à jour.

**Secrets** : les valeurs chiffrées par la clé de GLPI restent chiffrées dans la sauvegarde ; à la
restauration, elles sont relues avec cette même clé. Une valeur dont le nom évoque un secret sans
être chiffrée n'est pas copiée (la case « proposer la réinitialisation du mot de passe » de la
protection des connexions est gardée : ce n'est pas un secret). Les mots de passe SMTP et des
collecteurs de courriels saisis dans l'assistant sont rangés par GLPI dans ses propres tables, pas
dans celles du plugin.

**Données personnelles, conservation** : une sauvegarde contient les données du plugin, dont des
noms de comptes et des adresses IP (essais et blocages de connexion, journal antivirus, historique).
Traitez ces fichiers comme la base de GLPI : accès limité, mention dans le registre des
traitements, durée de conservation de votre politique. Le plugin ne supprime jamais une
sauvegarde : retirez à la main celles qui ne servent plus.

## Documentation

Règles communes à tous les plugins de parime, à lire avant de contribuer : [charte commune des plugins](https://github.com/parime/glpi-plugin-template/blob/main/CHARTE.md).

- [Accessibilité](docs/ACCESSIBILITY.md) : constats de l'audit manuel et limites connues.
- [Parcours par rôle](docs/ROLES.md) : administrateur GLPI, responsable du parc, responsable du
  helpdesk, auditeur de configuration.
- [Tutoriel](docs/TUTORIAL.md) : parcours pas a pas des 20 etapes de l'assistant, avec capture
  d'ecran de chacune.
- [Guide ITIL](docs/ITIL_GUIDE.md) : pourquoi l'assistant propose ce qu'il propose - quelle
  pratique ITIL 4 chaque etape traduit en reglages GLPI concrets.
- [CHANGELOG.md](CHANGELOG.md) et [ROADMAP.md](ROADMAP.md) pour le detail technique de chaque
  fonctionnalite.

## Contribution

Les contributions sont les bienvenues ! Veuillez lire [CONTRIBUTING.md](CONTRIBUTING.md) pour les directives.

## Traductions

Le plugin est traduit en français, anglais, allemand, espagnol, italien, polonais et portugais
(Brésil). **Les contributions de traduction sont bienvenues sur [Hosted Weblate](https://hosted.weblate.org/engage/configuration-glpi-auto/)** :
corriger un terme, améliorer le vocabulaire métier ou ajouter une langue se fait directement dans
le navigateur, sans Git. Weblate propose ensuite les traductions par une Pull Request, relue avant
d'être fusionnée.

## Réutilisation et citation

Ce projet est sous licence **GPL-3.0-or-later**. Si vous reprenez du code, même partiellement, sans
forker le dépôt : conservez les en-têtes de copyright et le fichier [NOTICE](NOTICE), gardez la même
licence avec le code source, indiquez vos modifications et citez le projet d'origine
(https://github.com/parime/Configuration-glpi-auto). Pour citer le projet, voir [CITATION.cff](CITATION.cff) (bouton « Cite this repository »
de GitHub). Les assistants de code trouveront ces consignes dans [AGENTS.md](AGENTS.md).

## Licence

GPLv3 - Voir [LICENSE](LICENSE) pour plus de details.
