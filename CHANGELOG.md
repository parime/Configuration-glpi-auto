# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

---

## [Unreleased]

### Added

- **Groupes des responsables de GRC Manager** (étape 14 de l'assistant) : RSSI, DPO, qualité, environnement et
  autres responsables des normes que vous suivez. La liste et les noms viennent de GRC Manager ; cochez les rôles,
  changez un nom si besoin, puis « Créer les groupes cochés ». Un groupe déjà choisi n'est pas remplacé et un groupe
  du même nom est repris, sans doublon. Des liens mènent ensuite à l'ajout des membres, et un groupe vide est
  signalé. Demande GRC Manager 2.132.0 ou plus ; sans lui, ou avec une version plus ancienne, rien ne change. (#687)

### Changed

- Avec GRC Manager 2.132.0 ou plus, l'option « groupe RSSI » est remplacée par cette liste, qui comprend le RSSI.
  « Terminer » et la configuration express ne créent donc plus ce groupe. Un Blueprint qui le demande le crée
  toujours, comme l'annonce le récapitulatif du déploiement. (#687)

## [1.65.0] - 2027-01-01

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

## [1.64.0] - 2027-01-01

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Changed

- **Saisie conservée après un refus.** Quand un défi, un contrôle personnalisé, un parcours guidé, un Blueprint, un
  fichier de tickets ou de dates de fin de support est refusé, les champs déjà remplis reviennent, avec la raison
  au-dessus du formulaire. La modification d'un défi ou d'un contrôle reste ouverte. Les fichiers sont à choisir de
  nouveau, la page le rappelle.
- **Listes vides avec un bouton.** Parcours guidés, articles, espaces de service, défis, contrôles personnalisés,
  écarts avec un Blueprint, dates de fin de support et profils : l'écran vide dit quoi faire et propose le bouton
  utile, selon les droits de la personne.
- **Restauration d'une sauvegarde ou d'un Blueprint.** Chaque réglage porte le nom que lui donne l'assistant,
  et ses valeurs se lisent : Oui ou Non, nom du choix, liste, court tableau. Le nom technique et la valeur
  enregistrée restent disponibles, repliés. Mêmes noms à l'export d'un Blueprint et avant un déploiement.
- **Nom du calendrier par défaut** proposé dans la langue de la personne, au lieu de « Standard hours » après une
  installation en ligne de commande. Un calendrier déjà créé garde son nom et l'assistant le retrouve.
- Alertes de prérequis et de droits de l'assistant : « Conforme » ou « À corriger » au lieu d'émojis.
- Page « Types de carburant » : encadré « À quoi sert cette page ? ».
- Fin de support : l'import de fichiers ne s'affiche qu'en mode hors ligne.
- AssetSign et GLPI GRC Manager indiqués comme installables depuis la marketplace de GLPI.

### Fixed

- **Tableaux plus larges que l'écran** (320 px ou 400 % de zoom) : ils se font défiler au clavier.
- Jours de la semaine de l'assistant traduits : ils restaient en français dans toutes les langues.

## [1.63.0] - 2026-12-31

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Changed

- **Audit de configuration plus court.** La note, puis les constats à traiter ; les informations sans effet
  sur la note, l'historique, le calcul de la note et le détail par thème sont repliés, avec leur état lisible
  dans le titre. L'onglet « Audit » des réglages est rangé de même et revient sur le bloc enregistré.
- **Assistant.** Le bilan de « Terminer » reste affiché en liste, avec un lien vers l'audit. Le récapitulatif
  permet de revenir à l'étape d'une ligne (« Modifier ») et s'ouvre depuis chaque étape ; il montre aussi la
  configuration SMTP. Les longues listes d'aperçu sont repliées.
- **Imports.** La page s'ouvre sur l'aperçu demandé ; un envoi sans tableau ni fichier le dit.
- **Consultation seule.** Les écrans de l'assistant, de l'historique et des profils l'indiquent et n'affichent
  plus les boutons d'enregistrement.
- Sauvegardes présentes affichées avant leur description ; « Nom du point de sauvegarde ».

### Fixed

- **Assistant : la touche Entrée dans un champ lançait la configuration express.** Elle n'envoie plus rien,
  et la configuration express demande d'abord de choisir un profil.
- **Une action de l'audit demande confirmation** (corriger, fusionner, classer, créer les tickets), comme le
  remplacement d'un Blueprint, « Tout débloquer » et la purge des essais de connexion.
- **Textes affichés deux fois**, ou suivis de leur version française, dans cinq messages de l'audit
  (toutes les langues sauf l'anglais et le polonais).
- **GLPI 12 : messages coupés en colonnes étroites.** Le titre est de nouveau au-dessus du texte.

## [1.62.0] - 2026-12-31

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Fixed

- **Écrans du plugin à 320 px de large** (ou 400 % de zoom). Les rangées de boutons, les étiquettes et les
  champs passent à la ligne au lieu de faire défiler la page de côté.
- **Infobulles sans équivalent au clavier.** Le détail du déploiement s'ouvre maintenant d'un clic ou avec
  Entrée ; les explications des écarts au Blueprint, du catalogue de services, de la restauration et du
  signe « obligatoire » sont écrites à l'écran.
- **Noms et messages pour les lecteurs d'écran.** Plus de bouton sans nom à côté des listes d'entité, de
  groupe, de catégorie et d'article (l'infobulle de détail de GLPI n'y est plus affichée), liste des groupes
  à badges nommée, résultats d'import et alertes annoncés, erreur du modèle de plan d'adressage reliée aux
  deux champs concernés.

## [1.61.0] - 2026-12-31

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Fixed

- **Accessibilité : corrections issues d'un audit manuel** (#444). Assistant : chaque champ porte un nom, le
  changement d'étape est annoncé, le focus ne se perd plus et une valeur refusée dans une étape masquée est
  affichée au lieu de bloquer « Terminer » sans rien dire. Aides et messages d'erreur reliés à leur champ,
  boutons verts remplacés (contraste), textes de « Ma journée » lisibles en palette sombre, liens soulignés,
  cibles de 24 px, boutons qui passent à la ligne à 200 % de zoom. Constats, limites et ce qui vient de GLPI :
  [docs/ACCESSIBILITY.md](docs/ACCESSIBILITY.md).

## [1.60.0] - 2026-12-31

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Base de connaissances : carte des articles et parcours guidés** (#349). La carte montre les articles en
  arbre cliquable, avec recherche dans les titres et version en liste, utilisable au clavier et sur
  téléphone. Un parcours guidé pose des questions, une par page, et mène à un article, à un formulaire de
  GLPI ou à une consigne ; il se prépare sur la page, reste en brouillon tant qu'une réponse ne mène nulle
  part, puis se publie. Chacun ne voit que les articles et formulaires que GLPI lui ouvre, compteurs
  compris. Deux onglets dans la base de connaissances et une entrée « Trouver une solution » dans
  l'interface simplifiée ; désactivé par défaut, réglé dans l'onglet « Connaissances » de la page du plugin.
- **Défis d'équipe et badges personnels** (#337). Dans « Ma journée », une équipe suit un objectif commun
  sur une période : tickets résolus dans les délais, tickets sans réouverture, satisfaction moyenne ou
  tickets anciens traités. La règle de calcul et ses limites sont écrites à côté du chiffre ; en dessous
  d'un nombre minimal de tickets ou de trois membres, aucun chiffre n'est affiché. Le résultat est
  enregistré trois jours après la fin. Chaque technicien voit aussi trois badges sur ses douze derniers mois ; lui
  seul peut choisir de les montrer à son équipe, sans aucun nombre, et changer d'avis à tout moment. Pas
  de points, pas de classement de personnes. Désactivé par défaut, réglé dans l'onglet « Ma journée » de
  la page du plugin.

### Changed

- **Contrôles de sécurité de bout en bout vérifiés aussi sur GLPI 12** par l'intégration continue (accès,
  affichage des saisies libres, import de Blueprint), avec les mêmes exigences que sur GLPI 11. Aucun
  changement à l'écran.
- **Page du plugin, environnement** (#349). La page « Environnement » rejoint « Sauvegardes » sous l'onglet
  « Général », pour la même raison ; son adresse ne change pas.

### Fixed

- **Textes illisibles dans les palettes sombres de GLPI** (#663). Aide des formulaires, lignes en erreur,
  listes, boutons à contour et étiquettes de couleur des écrans du plugin suivent maintenant le thème,
  en palette sombre comme en palette claire. Les écrans de GLPI ne sont pas modifiés.

## [1.59.0] - 2026-12-31

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Espaces par service : RH, services généraux, juridique** (#473). Dans l'onglet « Profils et
  Blueprints », choisissez un service, une entité et une langue : la page montre le groupe, les
  catégories, les formulaires, les articles de FAQ et le collecteur proposés. Le brouillon s'enregistre et
  se modifie sans rien créer dans GLPI ; la publication demande une confirmation, puis dit ce qui a été
  créé, laissé tel quel ou refusé. Publier de nouveau ne crée pas de doublon et ne modifie aucun objet
  existant. Le collecteur est créé désactivé, sans compte ni mot de passe.
- **Onglet « Ma journée » sur l'accueil de GLPI** (#348). Trois blocs pour commencer la journée : les
  tickets de la personne et de ses groupes rangés selon l'urgence et l'impact, chaque case menant à la
  liste filtrée ; les prochaines échéances de résolution avec le temps restant, qui avance sans recharger
  la page ; l'agenda du jour, d'après le planning de GLPI. Désactivé par défaut, sans entrée de menu,
  réglé dans l'onglet « Ma journée » de la page du plugin (blocs, délai d'alerte, profils).

### Changed

- **Page du plugin, sauvegardes** (#348). La page « Sauvegardes » est désormais sous l'onglet « Général »,
  pour garder sept onglets ; son adresse ne change pas.

## [1.58.0] - 2026-12-31

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Import direct depuis Zendesk, Freshdesk et Znuny** (#575). Tickets, conversations, notes internes et
  dates sont lus par l'API de l'outil, en lecture seule, avec un accès jamais enregistré. La lecture avance
  par étapes, respecte les limites de débit et reprend après une coupure. L'aperçu à blanc propose les
  entités et les correspondances ; les notes internes deviennent des suivis privés. Un service web en
  lecture seule est fourni pour Znuny et OTRS 6. Un réimport ne crée pas de doublon et aucune notification
  n'est envoyée. Les pièces jointes ne sont pas reprises.

### Fixed

- **Import de tickets, auteur nommé « Support »** (#575). Un message signé de ce nom n'est plus attribué au
  compte interne de GLPI, qui porte le même nom : le nom d'origine reste affiché.

## [1.57.0] - 2026-12-31

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Import direct depuis iTop** (#617). Demandes et incidents sont lus par l'API REST/JSON d'iTop, en
  lecture seule, avec un compte ou un jeton jamais enregistré. L'aperçu à blanc propose les organisations
  en entités et les correspondances ; le journal public devient des suivis, le journal privé des suivis
  privés, la solution et les dates d'origine sont gardées. Serveurs, PC et logiciels en option. Un
  réimport ne crée pas de doublon et aucune notification n'est envoyée.
- **Import depuis osTicket** (#617). Dans l'import CSV, le modèle « osTicket » reconnaît seul les
  colonnes de l'export d'une file de tickets. L'aperçu dit « historique non fourni » sans second
  fichier, et compte les lignes de commentaires sans ticket correspondant.

### Fixed

- **Import CSV, fichier des commentaires** (#617). Quand ce fichier avait à la fois une colonne « ID »
  (numéro du message) et une colonne « Ticket Number », aucun commentaire n'était rattaché à son
  ticket. La colonne qui nomme le ticket passe d'abord, et elle peut être choisie à l'écran.

## [1.56.0] - 2026-12-30

### Added

- **Import des référentiels : correspondance des colonnes** (#595). Dans l'aperçu, chaque champ de GLPI
  se relie à la colonne voulue du fichier, avec un extrait de son contenu. Le choix s'enregistre sous un
  nom et se réutilise au prochain fichier : les colonnes sont retrouvées par leur titre, dans n'importe
  quel ordre.
- **Import repris dans un Blueprint** (#595). Les entités, lieux, groupes, catégories et fabricants
  importés se gardent dans un Blueprint, nouveau ou existant, et voyagent avec son export. Au
  déploiement, un aperçu montre ce qui sera créé ou complété ; relancer ne crée pas de doublon.
- **Modèles pour le plugin Data Injection** (#595). Quand ce plugin est actif, l'onglet « Référentiels »
  prépare un modèle prêt à l'emploi pour les fournisseurs, les contacts et le matériel, avec son
  fichier à remplir. Sinon, la page dit quelle version installer pour votre GLPI.

### Fixed

- **Imports CSV : fichiers mal formés** (#595). Un classeur Excel ou LibreOffice donné à la place d'un CSV
  est refusé avec la marche à suivre, le texte Unicode enregistré par Excel (UTF-16) est lu, et les titres
  en double, les lignes trop longues et les guillemets non refermés sont signalés dans l'aperçu des
  référentiels.
- **Import des référentiels** (#595). Rien n'est créé si le tableau ou les données de GLPI ont changé
  depuis l'aperçu affiché : un nouvel aperçu est présenté.

## [1.55.0] - 2026-12-30

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Configuration inutilisée : filtrer, exporter, masquer** (#616). Dans la section « Configuration
  inutilisée » de l'audit, la liste se filtre par type, état et nom, et s'exporte en entier en CSV. Les
  catégories et les groupes « Inutilisés » peuvent être masqués après confirmation : ils ne sont plus
  proposés dans les listes de choix, rien n'est supprimé. L'audit revérifie chaque élément juste avant.
  Chaque masquage est noté dans l'historique du plugin, d'où les anciens réglages sont rétablis.

### Fixed

- **Configuration inutilisée** (#616). Une catégorie ou un groupe inutilisé n'était plus signalé dès
  qu'un de ses sous-éléments, lui aussi inutilisé, était retiré des formulaires.
- **Éléments livrés par GLPI** (#616). Les profils, le calendrier et les modèles créés par
  l'installation de GLPI ne sont plus signalés « à vérifier » quand ils n'ont jamais servi.

## [1.54.0] - 2026-12-30

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Formulaires conditionnels hors informatique** (#320). Quatorze formulaires du catalogue de services
  sont revus question par question et n'affichent que ce qui sert au cas choisi : chauffage,
  électricité, fuite d'eau, porte ou badge de local, panne d'équipement, mouvement de personnel,
  formation, mission à l'étranger, achat, retour ou SAV, déménagement ou archivage, facture ou
  paiement, badge d'accès, santé et sécurité au travail. Aides courtes, présentation dans le catalogue,
  réponses contrôlées, urgence et responsable repris sur le ticket. Une demande de badge est désormais
  approuvée par le responsable désigné. Relancer l'assistant met à jour ces formulaires s'ils n'ont pas
  été modifiés dans GLPI.

### Fixed

- **Formulaires adaptés par l'organisation** (#320). Un formulaire créé par une ancienne version, dont
  seule la destination (attribution, second ticket) avait été réglée dans GLPI, pouvait être
  reconstruit à la relance de l'assistant ; un formulaire traduit perdait ses traductions. Tous deux
  sont maintenant laissés tels quels.

## [1.53.0] - 2026-12-30

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Import du parc depuis un tableau, préréglage Snipe-IT** (#608). Dans « Référentiels », sous-page
  « Parc » : un fichier CSV crée en une fois ordinateurs, écrans, imprimantes, téléphones, réseau,
  périphériques et actifs personnalisés. Les colonnes de l'export de Snipe-IT sont reconnues (titres
  anglais et français), celles d'un autre tableau se choisissent à l'écran, et la correspondance
  s'enregistre dans un fichier JSON. Le type GLPI se choisit par catégorie d'origine. Aperçu obligatoire
  ligne par ligne (créé, déjà présent, écarté, refusé avec la raison), création des intitulés manquants
  sur demande, données d'achat et de garantie, export des lignes refusées. Un matériel déjà présent
  (numéro de série, numéro d'inventaire, à défaut nom) n'est jamais modifié et relancer le même fichier
  ne crée pas de doublon. Il faut le droit GLPI de créer chaque type. L'import figure dans l'historique
  et s'annule pour les matériels inchangés depuis.
- **Import de règles depuis un tableau** (#609). Dans « Référentiels », sous-page « Règles » : un
  fichier CSV crée en une fois les règles d'habilitation (profil, entité ou groupe donnés à la
  connexion), les règles d'affectation des tickets à un groupe et les règles d'entité de
  l'inventaire. Modèle à télécharger par type de règle, aperçu obligatoire ligne par ligne (créée,
  déjà présente, refusée avec la raison), profils attribués mis en évidence, export des lignes
  refusées. Les règles sont créées désactivées, sauf choix contraire. Aucune règle existante n'est
  modifiée et relancer le même fichier ne crée pas de doublon. Il faut le droit GLPI sur ce type de
  règle, et personne ne peut attribuer un profil ou une entité au-delà de ses propres droits.
  L'import figure dans l'historique et s'annule tant que les règles n'ont pas été modifiées.

### Fixed

- **Import de groupes sous GLPI 12** : GLPI demande maintenant la confirmation du mot de passe à
  l'ouverture de la page ; sans elle, la création des groupes était refusée.
- **Barre d'onglets** : les sept onglets tiennent sur une ligne à partir de 1200 px de large.

## [1.52.0] - 2026-12-30

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Audit : configuration inutilisée** (#616). Nouveau contrôle en lecture seule (poids données) et
  section dans la page d'audit : catégories de tickets, groupes, modèles de tickets, de changements et de
  problèmes, gabarits de tâches, de solutions et de suivis, profils, SLA et OLA, calendriers, entités et
  règles désactivées qui ne servent plus depuis 12 mois (durée réglable, 0 pour désactiver). Chaque
  élément mène à sa fiche avec la raison et le dernier usage daté. Un élément récent, cité ailleurs
  (règle, modèle, formulaire, notification, entité, plugin) ou dont un sous-élément sert encore n'est pas
  signalé ; ce que GLPI ne permet pas de prouver est « À vérifier ». Rien n'est masqué, désactivé ni
  supprimé. Exceptions justifiées dans l'onglet « Audit » des réglages. Avec GLPI 12, un lien permet de
  confirmer son mot de passe quand GLPI le demande avant d'ouvrir les groupes et les profils.

## [1.51.0] - 2026-12-30

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Audit : contrôles personnalisés** (#614). L'administrateur ajoute ses propres règles dans l'onglet
  « Audit » des réglages : nombre de résultats d'une recherche enregistrée publique, ou valeur de
  configuration prise dans une liste fermée, comparé à un seuil, avec gravité, poids et conseil. Ni SQL,
  ni code, ni mot de passe, clé ou jeton. Le nombre affiché suit les droits de la personne connectée ;
  l'e-mail et la ligne de commande donnent seulement le résultat, jamais le nombre. Une recherche
  supprimée, devenue privée ou illisible donne « Non vérifiable ». Ces règles comptent dans la note,
  l'historique et le rapport, et sont exportées dans le Blueprint sans le lien vers la recherche, à
  choisir de nouveau sur l'autre instance.
- **Audit : correspondance avec ISO/IEC 27001:2022, CIS Controls v8.1 et le guide d'hygiène de
  l'ANSSI** (#615). Numéros des mesures affichés à côté des constats, filtre par référentiel, tableau
  par mesure, export CSV et JSON, mention dans l'e-mail et la ligne de commande. Les correspondances sont
  indicatives et ne prouvent pas une conformité ; un contrôle sans correspondance claire n'en affiche
  pas. Le modèle d'e-mail déjà installé n'est pas modifié : ajoutez-y la balise
  `##problem.references##` si vous voulez les mesures dans l'e-mail.

## [1.50.0] - 2026-12-30

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Audit : état de la base de données** (#607). Nouveau contrôle en lecture seule (poids
  exploitation) et section « Base de données » dans la page d'audit : version du serveur acceptée par
  GLPI, fin de support de MariaDB et MySQL (dates officielles de la MariaDB Foundation et d'Oracle ;
  cache endoflife.date pour les séries courtes, si ce contrôle est activé), migrations structurelles
  en attente avec la commande exacte à lancer (InnoDB, format de ligne, horodatages, utf8mb4, clés non
  signées), tables sans clé primaire, compteurs d'identifiants proches de leur limite. Le plugin ne
  lance aucune migration. « Télécharger les dates » inclut maintenant le serveur de base de données.
- **Audit : conservation des journaux et taille de la base** (#613). Nouveau contrôle (poids données)
  dans la même section : durées de purge de GLPI comparées à une fourchette réglable (un an au moins
  pour les traces de sécurité), purges automatiques arrêtées ou en retard, tables de journaux trop
  grosses sans purge, plus grosses tables et évolution de la taille de la base entre deux audits.
  Aucune purge n'est lancée ; les nombres de lignes sont des estimations du serveur. Sans droit de
  lecture suffisant, le résultat est « Non vérifiable ». Seuils et exceptions justifiées dans l'onglet
  « Audit » des réglages.

## [1.49.0] - 2026-12-29

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Audit : santé des actions automatiques et de la file des notifications** (#605). Deux nouveaux
  contrôles (poids exploitation) et une section dans la page d'audit. Actions automatiques
  indispensables (liste réglable) désactivées, jamais lancées, en retard au-delà de N fois leur
  fréquence (plage horaire et mode GLPI ou CLI compris) ou en mode GLPI ; actions « en cours » depuis
  plus de N heures ; échecs des 7 derniers jours. File des notifications : volume en attente, plus
  ancien message, envois abandonnés sur 7 jours ; elle est seulement comptée et datée, aucun
  destinataire ni contenu n'est lu. Une action indispensable désactivée peut être réactivée, après
  confirmation et avec le droit de modifier la configuration. Seuils, liste et exceptions justifiées
  dans l'onglet « Audit » des réglages.

## [1.48.0] - 2026-12-29

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Audit : accès par API** (#612). Nouveau contrôle en lecture seule (poids sécurité) et section
  « Accès par API » dans la page d'audit : clients de l'API REST historique ouverts à toutes les
  adresses IPv4 ou IPv6 ou sans jeton d'application, connexion à l'API par mot de passe, API activée
  sans client ou sans appel depuis N jours, jetons des comptes d'administration et des comptes
  désactivés, clients OAuth de l'API v2 (portées, autorisation « password », adresses, utilisation).
  Aucun jeton n'est lu ni affiché : seulement le compte ou le client concerné. Ce que GLPI
  n'enregistre pas (dernière utilisation d'un client sans historique) est « Non vérifiable ». Un
  client dont l'historique prouve qu'il n'a jamais servi peut être désactivé, après confirmation et
  avec le droit de modifier la configuration. Délai réglable dans l'onglet « Audit » des réglages
  (90 jours par défaut, 0 = utilisation non contrôlée).

## [1.47.0] - 2026-12-29

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Audit : exposition de l'instance** (#606). Deux nouveaux contrôles en lecture seule, avec une
  section « Exposition de l'instance » dans la page d'audit. « Réglages » : adresse de l'application
  en HTTPS, cookie de session (`Secure`, `HttpOnly`, `SameSite`), mode débogage
  (`GLPI_ENVIRONMENT_TYPE` et comptes en mode débogage), `display_errors`, fichiers oubliés dans
  `public/` (copies de base, archives, `phpinfo.php`, installeur ; seuls les noms sont lus) et code
  de GLPI modifiable par le serveur web. « Dossiers servis par le web » : GLPI interroge sa propre
  adresse pour vérifier que `files/` et `config/` ne sont pas accessibles, que la racine web est
  `public/`, et que les en-têtes de sécurité sont présents. Seule l'adresse configurée dans GLPI est
  appelée, sans suivre de redirection, certificat vérifié, 5 secondes au plus par requête ; le fichier
  témoin de `files/_tmp`, sans donnée, est toujours supprimé et rien n'est écrit ni lu dans
  `config/`. Ces requêtes se désactivent dans l'onglet « Audit » des réglages, où un écart voulu peut
  recevoir une exception justifiée (jamais pour `files/` ni `config/`). Aucune correction
  automatique : conseil et lien vers la documentation officielle de GLPI. Sous GLPI 12, une adresse
  interne demande d'ajouter
  `GlpiPlugin\Configurationglpiauto\Audit\Exposure\ExposureConnection` à la constante
  `GLPI_SERVERSIDE_URL_ALLOWED_PRIVATE_NETWORKS_CONTEXTS`.
- **Audit : état « Non vérifiable »** (#606). Un contrôle qui ne peut pas conclure (délai dépassé,
  conteneur qui ne se joint pas lui-même, audit lancé en ligne de commande) n'est ni conforme ni en
  échec : il est affiché comme tel et sort de la note de durcissement. La sortie JSON de la commande
  d'audit gagne le champ `unverifiable`, et la notification du rapport la balise
  `##audit.unverifiable##`.

### Security

- **Contrôles de sécurité communs v1.18.3** (depuis v1.18.1) : la règle sur les appels sortants
  reconnaît le contrôle d'adresse `Toolbox::isUrlSafe()` dans les fichiers de plus de 12 Ko.

## [1.46.0] - 2026-12-28

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Security

- **Contrôles de sécurité communs v1.18.1** (parime/glpi-plugin-security#62) : images Docker de la
  CI tirées avec miroir et relances (action `docker-pull`), et seuil du cliquet de couverture
  (`.github/coverage-baseline.txt`, 88,7 %).
- **Contrôles de sécurité communs v1.17.0** (depuis v1.16.1, parime/glpi-plugin-security#62) :
  cliquet de couverture des tests (la couverture globale, tests unitaires et d'intégration, ne peut
  plus passer de plus de 0,5 point sous le seuil `.github/coverage-baseline.txt`, qui ne fait que
  monter), OpenSSF Scorecard (`.github/workflows/scorecard.yml`), rapport qualité joint à chaque
  version publiée (couverture, notes SonarQube Cloud, PHPStan, tests, Scorecard, contrôles du
  commit), badges OpenSSF Scorecard et niveau PHPStan dans les README. Envoi de la couverture à
  Codecov retiré (aucun compte, SonarQube Cloud la reçoit déjà).
- **Contrôles de sécurité communs v1.16.1** (depuis v1.15.6) : règle Semgrep bloquante contre un
  secret déchiffré par `GLPIKey::decrypt()` écrit dans un fichier ou un journal, essai CSRF de la
  matrice d'accès commune valable sous GLPI 12 (en-têtes `Origin` et `Sec-Fetch-Site`
  d'un autre site), téléchargement d'axe-core fiable pour le parcours des pages (registre npm,
  jsDelivr puis unpkg, empreinte vérifiée).

### Changed

- **Sauvegarde : version des données de la copie d'avant mise à jour** (#603). Reprise du modèle
  (parime/glpi-plugin-template#46) : le cœur inscrivant la nouvelle version avant la migration, le
  plugin garde lui-même la version des données (réglage `data_version` du contexte
  `plugin:configurationglpiauto:backup`, écrit à la fin de l'installation et après une
  restauration, retiré à la désinstallation). L'en-tête d'une copie `pre-update-<version>` porte la
  version des données et, à part, la version cible ; `backup:list` affiche les deux colonnes
  (« Version des données », « Avant la mise à jour vers ») et l'onglet « Sauvegardes » la version
  des données ; une copie restaurée sur le code de ses données n'est plus marquée « à mettre à
  jour ». La première copie prise en passant de la 1.45.0 à cette version a une version des données
  inconnue (elle n'était pas encore enregistrée).

## [1.45.0] - 2026-12-27

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Sauvegarde des données du plugin avant désinstallation et avant mise à jour, avec
  restauration** (#572). Composant commun « Sauvegarde » du modèle de plugin
  (parime/glpi-plugin-template#41), repris comme dans Inventaire Docker. Avant la désinstallation,
  export complet sous `files/_plugins/configurationglpiauto/backups/` (hors de la racine web,
  fichiers 0600, signés avec la clé de GLPI) : si l'export échoue, la désinstallation est refusée,
  rien n'est supprimé et les actions automatiques sont réenregistrées. Avant chaque migration, copie
  `pre-update-<version>` gardée même après un échec ; si elle échoue, la migration n'est pas lancée.
  Contenu : les 12 tables du plugin (structure et lignes), ses réglages du contexte
  `plugin:configurationglpiauto` et ses droits par profil ; les valeurs chiffrées par la clé de GLPI
  restent chiffrées, un secret en clair n'est jamais copié. Restauration en console seulement,
  simulée sans `--apply` : `plugins:configurationglpiauto:backup:list`, `create`,
  `restore <fichier>`, `rollback` ; l'état remplacé est sauvegardé d'abord, un fichier modifié ou
  d'une autre instance est refusé. Nouvel onglet « Sauvegardes » de la page du plugin, en lecture
  seule : contenu d'une sauvegarde (nombre de lignes par table), emplacement, fichiers présents avec
  motif, version, taille et contrôle d'intégrité (liste réservée au droit de modifier la
  configuration de GLPI depuis l'entité racine), commandes et procédure SQL documentée dans le
  README si le plugin ne s'active plus après une mise à jour ratée.

## [1.44.0] - 2026-12-27

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Importer des référentiels depuis un tableau** (#583). Nouvel onglet « Référentiels » (et lien
  depuis l'étape « Structure des entités » de l'assistant) : entités et sous-entités, lieux (adresse,
  coordonnées), groupes, catégories de tickets, catégories de la base de connaissances et fabricants,
  soit les référentiels que l'assistant crée déjà. Un modèle CSV par type, colonnes reconnues par
  leur titre (français ou anglais), arborescence par une colonne « parent » ou « nom complet ».
  Aperçu obligatoire avant toute création : lignes à créer, à compléter, déjà présentes (même nom
  complet dans l'entité cible) et erreurs ligne par ligne (nom manquant, parent introuvable ou en
  erreur, doublon dans le tableau, coordonnées ou courriel invalides). Les objets sont créés par les
  classes du cœur, parents d'abord, avec le droit de création vérifié pour chaque objet ; relancer
  l'import ne crée aucun doublon et une cellule vide ne vide jamais un champ. Les lignes en erreur
  s'exportent en CSV pour correction (cellules neutralisées contre les injections de formules,
  réimportables telles quelles). Fichier de 2 Mo et 2 000 lignes au plus. Sous GLPI 12, qui remplace
  les catégories de la base de connaissances par des articles, ce type n'est pas proposé.
- **Environnement de l'instance : bandeau hors production** (#581). Nouvel onglet « Environnement »
  de la page du plugin : production (par défaut, aucun bandeau), préproduction, recette,
  développement ou libellé libre. Hors production, un bandeau s'affiche en haut de chaque page,
  interface simplifiée comprise, et au choix sur la page de connexion : couleur fixe par
  environnement, texte blanc contrasté (7:1 au moins), nom de l'environnement toujours écrit, texte
  réglable avec les variables `{environnement}`, `{adresse}` et `{entite}` ; le titre de l'onglet du
  navigateur commence par le nom de l'environnement. Aperçu sur la page du plugin. Le Blueprint ne
  transporte pas ce réglage et une restauration ne le change pas.
- **Audit : contrôle « Instance hors production isolée »** (#581), sans objet en production :
  notifications par courriel actives, collecteurs de courriels actifs (critique), actions
  automatiques actives qui envoient vers l'extérieur (notifications, collecteurs, webhooks,
  télémétrie, rapport d'audit) et adresse de l'application identique à l'adresse de production
  indiquée (critique). Hors production, le contrôle « Notifications activées » est sans objet.
- **Analyse antivirus locale (ClamAV) des documents déposés** (#580), désactivée par défaut, réglée
  dans le nouvel onglet « Antivirus » de la page du plugin. Chaque document est envoyé au démon clamd
  (socket TCP ou Unix, commande INSTREAM, délai maximal réglable) avant que GLPI ne l'enregistre :
  crochets `pre_item_add` et `pre_item_update` de Document, appelés par GLPI 11 et 12 avant la copie
  du fichier depuis `files/_tmp` ou `files/_uploads`. Sont couverts le formulaire Document, les
  pièces jointes des tickets, suivis et tâches, les pièces jointes reçues par le collecteur de
  courriels, les formulaires et l'API. Un fichier infecté est toujours refusé, avec un message clair,
  et retiré du dossier temporaire ; quand l'analyse est impossible (démon arrêté, délai dépassé,
  fichier trop gros pour clamd), le document est accepté et l'incident noté, sauf si
  l'administrateur choisit de refuser. Bouton « Tester la connexion » (version, base de signatures et
  détection du fichier de test EICAR) ; journal des refus et des analyses impossibles (fichier,
  signature, compte, élément visé ; conservé 365 jours, aussi écrit dans
  `files/_log/configurationglpiauto-antivirus.log`), écran d'usage rattaché à l'onglet « Audit de
  configuration » (`front/antivirus.php`, mêmes droits que l'audit), notification facultative « Document refusé par
  l'antivirus » à l'administrateur GLPI. Aucun service en ligne : rien ne quitte le serveur.
  Réglages rangés dans la configuration de GLPI (propres au serveur, non repris par les Blueprints).
- **Audit : contrôle « Analyse antivirus des documents »** (#580) : analyse désactivée (information),
  démon clamd injoignable (critique), base de signatures de plus de 7 jours (alerte), documents
  refusés dans les 30 derniers jours. Poids sécurité dans la note de durcissement.

## [1.43.0] - 2026-12-25

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Audit : contrôle « Versions de GLPI et des plugins »** (#582). La version de GLPI installée est
  comparée à celle trouvée par la vérification native du cœur (action automatique « checkupdate »,
  valeur enregistrée par GLPI), et cette action est signalée quand elle est désactivée, n'a jamais
  tourné, ne tourne plus ou a échoué. Les plugins sont comparés à la dernière version connue de la
  place de marché native (colonne remplie par GLPI), quand une clé GLPI Network est enregistrée ;
  sont aussi signalés les plugins installés mais désactivés, ceux dont la mise à jour n'est pas
  terminée et ceux qui déclarent ne pas fonctionner avec la version de GLPI en place. Constat
  critique à partir d'un retard de 3 versions publiées (réglage de l'onglet « Audit », 0 désactive
  le contrôle) ; aucune version de sécurité n'est supposée, faute d'information locale. Aucun appel
  réseau propre au plugin, aucune mise à jour lancée, aucune correction en un clic : chaque constat
  renvoie vers la page des plugins ou la documentation de mise à jour, avec le rappel de sauvegarder
  la base. Le contrôle compte dans la note de durcissement (poids sécurité) et figure dans le
  rapport périodique, l'historique, la comparaison des audits et la sortie JSON de la commande
  d'audit, comme les autres.
- **Audit : contrôle « Essais de connexion échoués »** (#579). Le journal des événements de GLPI
  (service « login ») est lu sur 7 jours, quelle que soit la langue dans laquelle le cœur a noté
  chaque échec. Sont signalés un niveau de journalisation trop bas pour que les échecs soient notés,
  les comptes qui cumulent au moins 10 échecs (critique pour un compte à privilèges), les adresses
  IP qui en cumulent au moins 20, les attaques réparties (un compte essayé depuis 5 adresses ou
  plus) et l'état de la protection ci-dessous. Poids sécurité dans la note de durcissement, repris
  par le rapport périodique et la commande d'audit.
- **Protection facultative contre les essais répétés de mot de passe** (#579), désactivée par
  défaut, réglée dans le nouvel onglet « Connexions » de la page du plugin : blocage temporaire d'un
  compte ou d'une adresse IP après N échecs (5 en 15 minutes par défaut), durée doublée à chaque
  récidive dans les 24 heures (24 heures au plus), même règle pour les demandes de réinitialisation
  du mot de passe, adresses et réseaux de confiance, proxys inverses déclarés pour lire la vraie
  adresse (l'en-tête X-Forwarded-For n'est jamais cru sans eux). L'activation est refusée tant
  qu'aucun compte d'administration actif n'est exclu du blocage (compte de secours). Liste des
  blocages en cours avec déblocage manuel, purge, notification facultative à l'administrateur
  quand un compte à privilèges est bloqué, trace de chaque blocage dans le journal des événements.
  Issue de secours sans interface : commande `php bin/console
  plugins:configurationglpiauto:loginguard --unblock-all --disable`, ou constante
  `PLUGIN_CONFIGURATIONGLPIAUTO_LOGINGUARD_OFF` dans `config/local_define.php`. Rien n'est envoyé à
  l'extérieur.

### Changed

- **CI : une PR de documentation seule ne lance plus les jobs lourds** (glpi-plugin-security
  v1.15.6). README et autres `.md` de la racine, `.md` et captures de `docs/`, fragments de
  CHANGELOG, formulaires d'issue et fiche du catalogue : installations dans un vrai GLPI, PHPUnit,
  parcours des pages, mise à jour et tests d'intégration sont sautés (« skipped », accepté pour un
  contrôle exigé). Tout autre fichier, même inconnu, lance tout ; push, nuit et lancement manuel
  aussi. Les contrôles légers (charte, fiche du catalogue par xmllint, archive, secrets, Semgrep,
  CodeQL) et l'analyse SonarQube Cloud tournent toujours. « Quality Gate » échoue désormais si un
  job attendu échoue ou est annulé : avant, il était sauté, ce que GitHub compte comme réussi.

### Documentation

- **Fiche du catalogue : section « Avec nos autres plugins » complétée** (`configurationglpiauto.xml`).
  Elle cite aussi ce que l'assistant renseigne dans AssetSign (nom de l'entreprise, lien de la
  charte, catégories et gabarits d'arrivée et de départ repris), les catégories « Sécurité SI »
  reprises par GRC Manager pour ses incidents, et FinOps en complément. La phrase « Logiciel libre
  (GPL), auto-hébergé. Interface en 7 langues. » est retirée : elle n'apprenait rien.
- **Présentation du plugin revue** (catalogue des plugins GLPI et README). La description longue
  du catalogue s'affichait en bloc de code à police fixe (lignes indentées lues comme du code par
  le rendu Markdown), avec des apostrophes visibles en `&#039;` : elle est réécrite sans
  indentation, en sections avec de vraies listes, apostrophes typographiques. Le texte suit les
  fonctions réelles (audit et note de durcissement, Blueprint et ligne de commande, plan
  d'adressage, import Jira et CSV, catalogue de formulaires, plugins compagnons) et perd
  « révolutionnaire » et « et bien plus ». Mots-clés : 15 par langue, alignés FR/EN. README :
  nouvelle accroche, « Pour qui ? », 7 langues (le polonais manquait), l'anglais annonçait 19
  étapes au lieu de 20.
- **Captures d'écran du catalogue refaites** (`docs/screenshots/catalogue/`) sur la version
  publiée, avec des données fictives (société « Démo SA ») : choix du profil et mode express,
  structure des entités avec l'aperçu en direct, niveaux de service, catégories, catalogue de
  services, récapitulatif avant création, note de durcissement de l'audit avec la comparaison de
  deux audits, constats avec correction en un clic. Les deux captures du README suivent. Les
  captures du tutoriel restent en place.
- **Badge de traduction retiré des README** : le badge Weblate s'affichait cassé en tête de
  `README.md` et `README.en.md`. Il quitte la ligne des badges et la section des traductions, qui
  garde son lien texte vers Hosted Weblate.
- **Catalogue des plugins** : `configurationglpiauto.xml` déclare les huit nouvelles captures.

### Security

- **Contrôles de sécurité communs v1.15.5** (parime/glpi-plugin-security#80) : le badge Weblate
  sort du jeu commun de badges du README et donne un avertissement s'il revient.

## [1.42.3] - 2026-12-23

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Fixed

- **Archive publiée sans consignes des assistants de code** : `AGENTS.md`, destiné aux assistants
  de code qui travaillent sur le dépôt, est un fichier de développement ; il est exclu de l'archive
  (`export-ignore`). Aucun changement du plugin.

### Security

- **Contrôles de sécurité communs v1.15.4** : le contrôle de l'archive publiée refuse aussi les
  consignes destinées aux assistants de code (`AGENTS.md`, `CLAUDE.md`, `.cursorrules`).

## [1.42.2] - 2026-12-23

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Security

- **Contrôles de sécurité communs v1.15.3** : l'archive publiée est contrôlée aussi pour les
  documents et scripts internes (`composer.lock` de dev, `CHARTE.md`, `tools/`, brouillons sous
  `docs/`), et un contrôle dans un vrai GLPI vérifie que tout secret chiffré par GLPIKey est déclaré
  à GLPI (rechiffré par `php bin/console security:change_key`).

### Fixed

- **Date et auteur des suivis importés (CSV, Jira)** (#569) : avec la prochaine version corrective de
  GLPI 11.0 (glpi-project/glpi#26858), un suivi ajouté par une personne connectée prend sa date et
  son auteur, et non ceux fournis. Les importeurs CSV et Jira auraient daté chaque commentaire
  importé du jour de l'import, à son nom. Ils posent désormais `keep_input_author`, le moyen prévu
  par GLPI pour du code serveur qui reprend l'auteur et la date d'origine ; rien ne change en
  GLPI 11.0.12.
- **Tests des formulaires avec la question « User devices »** (#569, glpi-project/glpi#26846) : GLPI
  n'accepte plus qu'un appareil de la personne qui répond. Le poste de test lui est attribué et
  la liste de ses appareils, gardée par GLPI pour la requête, est recalculée après sa création.

## [1.42.1] - 2026-12-22

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Fixed

- **Droits du plugin à l'installation** (#563, règle de glpi-plugin-template) : les droits étaient
  accordés, à l'installation et à chaque mise à jour, au profil trouvé par son nom « Super-Admin ».
  Un profil renommé ne recevait rien, et un Super-Admin volontairement restreint retrouvait tous ses
  droits à la mise à jour suivante. Désormais, chaque droit est accordé à sa création seulement, au
  profil d'id 4 (le Super-Admin livré par GLPI, même renommé) et au profil actif de la personne qui
  installe ; la session est mise à jour, le menu apparaît sans se reconnecter. Une mise à jour ne
  réécrit plus aucun droit déjà présent, et n'en retire aucun.

## [1.42.0] - 2026-12-21

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Commandes console (#469)** : la configuration se versionne et se déploie depuis une chaîne
  d'intégration continue, avec les classes de commande de GLPI 11 et 12 :
  - `php bin/console plugins:configurationglpiauto:blueprint:export [--output=fichier.json]
    [--fields=a,b] [--force]` exporte la configuration en Blueprint JSON (même format que la page
    « Profils et Blueprints ») ;
  - `php bin/console plugins:configurationglpiauto:blueprint:apply fichier.json [--fields=a,b]
    [--format=json] [--write]` liste les écarts avec la configuration. **Simulation par défaut** :
    rien n'est écrit sans `--write`. Avec `--write`, l'état précédent est sauvegardé dans
    l'historique, comme pour une restauration ; le déploiement dans GLPI reste relu dans la page
    « Déployer » ;
  - `php bin/console plugins:configurationglpiauto:audit [--format=json] [--fail-on=warning]`
    lance l'audit en lecture seule ; `--fail-on` rend le code de sortie 1 dès un constat de la
    gravité choisie.

## [1.41.1] - 2026-12-21

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Fixed

- **Historique : « Restaurer la sélection » ne remet plus à zéro les champs non cochés (#558).**
  Seuls les champs cochés sont désormais écrits ; les autres gardent leur valeur actuelle au lieu
  de revenir à leur valeur par défaut. « Tout restaurer » ne change pas. Sans champ coché, rien
  n'est modifié et un message le signale. La sauvegarde automatique prise avant la restauration
  est conservée, la restauration reste annulable.

## [1.41.0] - 2026-12-21

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Webhooks d'alerte prêts à l'emploi (#471)** : à l'étape « Général & Outils », l'assistant peut
  préparer des webhooks natifs de GLPI (Configuration > Webhooks) pour Microsoft Teams (application
  Workflows), Mattermost et un SIEM. Deux webhooks par destinataire, filtrés sur les tickets :
  nouveau ticket de priorité très haute ou majeure, et ticket modifié alors que son temps de
  résolution est dépassé. Rien ne part à l'extérieur par défaut :
  - chaque webhook est créé désactivé, avec une adresse d'exemple jamais résolue (`.invalid`) ;
  - GLPI génère et chiffre lui-même la clé de signature ;
  - un webhook du même nom déjà présent n'est jamais modifié.

  Les messages Teams (carte adaptative) et Mattermost (texte Markdown) suivent la documentation
  officielle de ces outils ; le SIEM reçoit le JSON complet et signé de GLPI. Chaque valeur
  du ticket (titre, statut, entité, priorité) est encodée en JSON : un titre de ticket ne peut ni
  casser le message ni y ajouter de champ, et le lien vers le ticket ne contient que son numéro. Il faut le droit
  de modifier la configuration générale de GLPI.

### Changed

- **Tests (#551)** : nouveaux tests d'intégration sur la logique encore non couverte : jours
  fériés par pays (jours fixes et nationaux seulement, pas de doublon quand l'assistant est
  rejoué ; source de données remplaçable pour ne plus dépendre du réseau), chevauchement de
  réseaux IP et adresses hors de tout réseau déclaré, écarts au Blueprint sur les SLA (délai
  modifié, niveau ajouté ou manquant) et sur les statuts, données et destinataires de la
  notification du rapport d'audit périodique, réglages de session risqués et sessions anciennes
  d'un compte sans privilège. Puis : rapport d'audit périodique envoyé ou non selon les
  notifications, déclencheurs d'assetsign reliés aux statuts, groupe VIP, enquête de
  satisfaction et groupe RSSI de GRC Manager (plugins tiers simulés le temps du test),
  calendrier propre à un client et son attribution aux entités, constats d'écart au Blueprint
  et de logiciels en double.

## [1.40.0] - 2026-12-21

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Import CSV et Jira : technicien non attribué par GLPI signalé (#533).** Avec
  glpi-project/glpi#26375 (fusionnée après GLPI 11.0.14), GLPI n'attribue un technicien que s'il a
  le droit de se voir attribuer des tickets dans l'entité (« Être en charge » ou « Voler »), et
  l'écarte sinon sans message. Sur un GLPI qui applique cette règle (détectée dans le code de
  GLPI, pas par le numéro de version), l'aperçu liste les techniciens reconnus mais sans ce droit
  (« reconnus, mais sans droit d'attribution dans l'entité »), avec le conseil de leur donner un
  profil de technicien avant l'import. Après la création d'un ticket, le technicien demandé et celui retenu
  sont comparés : un écart est affiché en avertissement dans le résultat, compté pendant l'import
  et écrit dans le journal CSV (identifiant de la ligne, technicien, raison). Aucun contournement
  de la règle de GLPI, qui est un correctif de sécurité.

### Changed

- **Code dupliqué réduit (#529), catalogues de données.** Les textes des gabarits de suivi, de
  solution et de tâche, les modèles et libellés des notifications personnalisées et les définitions
  du catalogue de formulaires de demande passent dans `src/Data/`, des classes sans logique lues
  par les builders inchangés. La formule d'appel Twig (« Bonjour <nom>, » en six langues), recopiée
  dans deux builders, est partagée par `TemplateGreeting`. `src/Data/` est exclu de la seule
  détection de duplication de SonarQube Cloud (justification dans `sonar-project.properties`).
  Aucun changement de comportement : mêmes gabarits, mêmes traductions, mêmes formulaires.
- **Code dupliqué réduit (#529), code partagé.** La recherche d'une catégorie ITIL par son chemin,
  recopiée dans le catalogue de services, le catalogue de formulaires et la base des formulaires
  du catalogue, devient `CategoryBuilder::findItilCategoryId()`. Les règles d'habilitation LDAP
  par entité et par fonction passent par une seule méthode. Les corrections « Créer les tickets »
  des contrôles de garantie et de matériels incomplets partagent `ParkAudit::openGroupedTicket()`.
  Les cases à cocher de la configuration sont normalisées en 1/0 par une seule liste au lieu d'un
  bloc recopié par champ. Les cartes du tableau de bord ITIL sont décrites par une table. Mêmes
  règles, mêmes tickets, mêmes valeurs enregistrées ; tests ajoutés pour chacun de ces points.
- **Code dupliqué réduit (#529), formulaires du catalogue.** La question « Précisions
  complémentaires », la vérification que chaque question a été créée et le titre de ticket
  « <formulaire> - <réponse> », recopiés dans une trentaine de builders, deviennent des méthodes
  d'`AbstractCatalogFormBuilder`. Les quatre formulaires « lieu et nature du problème »
  (électricité, chauffage et climatisation, pause et restauration, fuite d'eau) partagent
  `AbstractLocationNatureFormBuilder`. Mêmes questions, mêmes rangs, mêmes destinations.

## [1.39.0] - 2026-12-16

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Changed

- CI : gettext et les autres paquets sont installés même quand un dépôt tiers du runner GitHub
  (packages.microsoft.com, 403 sur Ubuntu 26.04) fait échouer `apt-get update` ; contrôles communs
  passés à v1.15.1 (même correctif dans les tests d'intégration).
- **CI : analyse SonarQube Cloud** (parime/glpi-plugin-security#62) : fiabilité, sécurité,
  maintenabilité et couverture des tests unitaires, réglages dans `sonar-project.properties`,
  badges qualité dans les README.
- **CI : couverture des tests d'intégration transmise à SonarQube Cloud.** La suite PHPUnit du job
  GLPI 12 (vrai GLPI, suites unitaire et d'intégration) tourne avec pcov et publie son rapport
  clover ; l'analyse SonarQube Cloud passe dans `continuous-integration.yml`, après ce job, et
  reprend ce rapport (le workflow `sonar.yml` séparé disparaît). L'analyse couvre aussi `front/`,
  `ajax/`, `hook.php` et `setup.php` pour la sécurité, hors calcul de couverture (points d'entrée
  HTTP exercés par les tests de bout en bout, pas par PHPUnit). Sans `SONAR_TOKEN`, le job reste
  vert avec un avis.
- **Code : socle commun des formulaires du catalogue de services.** Les 36 builders de formulaires
  (fuite d'eau, badge, véhicule, congés...) répétaient le même déroulé (conditions d'activation,
  catégorie ITIL, catégorie de formulaire, création idempotente, section, destination ticket) :
  il est regroupé dans `AbstractCatalogFormBuilder`, chaque builder ne décrit plus que ses questions
  et son titre de ticket. Formulaires créés strictement identiques ; environ 6 000 lignes en moins
  et nettement moins de code dupliqué signalé par SonarQube Cloud.
- **Code : socle commun des types d'actifs personnalisés.** Véhicule, serveur, local, sécurité
  incendie et sécurité physique partagent `AbstractAssetBuilder` (création de la définition, droits
  complets pour les seuls profils Super-Admin et Admin, types, association aux tickets) ; chaque
  builder ne déclare plus que ses constantes et sa condition d'activation. Comportement inchangé.
  De même, les quatre contrôles d'audit « rien n'est configuré » (calendriers, SLA, statuts,
  catégories de tickets) partagent `AbstractEmptyTableCheck`, qui compte avec la fonction native
  `countElementsInTable()` de GLPI.

### Security

- **Contrôles de sécurité communs v1.15.2** (parime/glpi-plugin-security#71) : la règle Semgrep
  sur la liste d'adresses autorisées ne signale plus `Toolbox::callCurl()` appelé avec
  `check_url_safeness` à `true`, déjà contrôlé par GLPI lui-même.
- **Contrôles de sécurité communs v1.15.0** : règles Semgrep sur les exports CSV (formules
  neutralisées) et sur la liste d'adresses autorisées de GLPI pour les appels HTTP sortants ;
  analyse SonarQube Cloud par le même workflow commun ; `sonar-project.properties` exclu de
  l'archive publiée.
- **Journal CSV des imports protégé contre l'injection de formules** : le journal téléchargeable
  des imports CSV et Jira reprend des données importées. Toute cellule qui commence par `=`, `+`,
  `-`, `@`, une tabulation ou un retour chariot est désormais préfixée d'une apostrophe (règle
  OWASP), les nombres restant tels quels. Un seul utilitaire, `CsvCell::neutralizeRow()`, sert à
  toute écriture CSV du plugin, en-têtes compris.
- **Appels sortants : le plugin respecte la liste GLPI_SERVERSIDE_URL_ALLOWLIST de GLPI 11
  (protocole et hôte ; le port n'est pas contrôlé, pour ne pas couper les connecteurs
  existants)** : import Jira par API, géocodage, jours fériés, fin de vie des logiciels et version
  publiée du plugin refusent désormais, avant tout accès réseau, une adresse que
  `Toolbox::isUrlSafe()` rejette (la même liste que pour les webhooks, flux RSS et calendriers
  externes du cœur), en plus des protections existantes. Les redirections suivies (jours fériés,
  fin de vie) repassent ce contrôle et ne peuvent mener vers une adresse interne. GLPI 12 n'a plus
  cette liste : son client applique les contextes de
  `GLPI_SERVERSIDE_URL_ALLOWED_PRIVATE_NETWORKS_CONTEXTS`.

### Fixed

- **Import Jira par l'API : refus de la liste d'adresses de GLPI affiché.** Une adresse refusée par
  `GLPI_SERVERSIDE_URL_ALLOWLIST` affichait « Jira injoignable » ; la page montre désormais le message
  du cœur GLPI qui cite l'adresse refusée (la requête était déjà bloquée avant tout appel réseau).

- **CI de nouveau verte avec GLPI 11.0.x** (#531). PHPStan 2.4 signalait à tort le type de retour
  de la détection de GRC Manager (plugin absent de l'analyse) : exception commentée. Les tests
  suivent deux durcissements de GLPI 11.0.x : un technicien n'est attribué à un ticket que s'il
  peut se voir attribuer des tickets dans l'entité (glpi-project/glpi#26375), et la réponse à une
  question « Objet GLPI » d'un formulaire doit figurer parmi les objets visibles par l'utilisateur
  (glpi-project/glpi#26639). Aucun changement du plugin : à l'import CSV ou Jira, un technicien
  sans ce droit n'est plus attribué (règle de GLPI) ; les tâches planifiées, elles, ne sont pas
  filtrées par GLPI et le plugin n'y crée aucun ticket.

## [1.38.0] - 2026-12-02

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Changed

- **Encadré « Version du plugin » : composant commun du modèle** (#498, parime/glpi-plugin-template#12).
  L'onglet Général de la page de configuration affiche un badge « À jour », « Mise à jour
  disponible : vX.Y.Z » (liens vers les notes de version et l'archive) ou « Dernière version
  inconnue », avec la raison (GitHub injoignable, limite de requêtes atteinte, délai dépassé,
  vérification désactivée) et la date de la dernière vérification réussie. Lecture côté serveur
  avec un délai de 3 secondes, cache de 12 heures (dernier résultat réutilisé en cas d'échec),
  en-tête `If-None-Match` (ETag) et proxy de GLPI. Nouvel interrupteur « Vérifier les nouvelles
  versions sur GitHub » pour les serveurs hors ligne ; la vérification ne dépend plus de l'action
  automatique « checkupdate » de GLPI.

## [1.37.0] - 2026-11-30

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Changed

- **Catalogue de services : les treize formulaires IT & SI passent sur le moteur commun** (#320) :
  « Installation ou mise à jour d'un logiciel », « Demande de licence logicielle », « Signaler un
  bug ou dysfonctionnement logiciel », « Création d'un compte utilisateur », « Réinitialisation de
  mot de passe », « Désactivation d'un compte utilisateur », « Demande d'accès VPN », « Demande
  d'accès Wifi », « Demande d'un nouvel écran », « Demande d'un ordinateur portable », « Demande de
  téléphone professionnel », « Demande de boîte mail ou d'alias » et « Demande d'accès à un espace
  collaboratif d'équipe » sont désormais décrits par des données dans `RequestFormLibraryBuilder`
  (leurs builders dédiés disparaissent) et revus question par question : questions affichées selon
  les réponses (remplacement, prestataire, visiteur, compte partagé, mot de passe peut-être
  compromis...), validations natives « Valide si... » (justifications, prénom et nom, numéro de
  téléphone, adresse MAC, nombre de licences au moins 1), approbation du responsable pour les
  achats et les accès, urgence et « qui est touché ? » sur les incidents, appareil choisi associé
  au ticket, collègue bénéficiaire ou responsable en observateur, lieu du ticket pour le Wifi.
- **Reprise des formulaires créés par les versions antérieures à 1.26.0** (#320) : un formulaire
  du catalogue créé avant le suivi des formulaires et jamais enregistré dans l'éditeur de GLPI
  (sa date de modification n'a pas bougé) est reconstruit selon la définition actuelle et suivi
  désormais ; celui qui a été enregistré dans l'éditeur reste tel quel.

## [1.36.0] - 2026-11-27

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Écarts avec le Blueprint appliqué, suite et fin** (#468) :
  - **règles d'affectation des SLA** (« SLA standard : entité #… ») désactivées ou visant un SLA ou
    un OLA supprimé, signalées avec un lien vers leur fiche (le déploiement ne retouche jamais une
    règle existante) ;
  - **actions par écart** : « Réappliquer » (écran de déploiement avec aperçu et confirmation),
    « Adopter » pour un délai de SLA ou d'OLA modifié à la main (la valeur de GLPI devient le palier
    de la configuration, sur clic explicite, droit de modification requis) et « Ouvrir dans GLPI » ;
  - **éléments surveillés** dans Configuration > Plugins > Configuration GLPI Auto, onglet Audit
    (SLA, calendrier, catégories, statuts, règles ; tous par défaut). La comparaison a lieu à chaque
    audit et suit donc la fréquence du rapport périodique. Nouvelle colonne `audit_drift_objects`.

### Changed

- **Catalogue de services : réponses contrôlées avant la création du ticket** (#320) : les
  formulaires de la bibliothèque utilisent les validations natives de GLPI (« Valide si... ») :
  justifications et descriptions du besoin d'au moins 15 caractères, prénom et nom du nouvel
  arrivant en deux mots au moins, référence de l'enregistrement à corriger avec au moins un
  chiffre, périphérique décrit en 5 caractères au moins. Le demandeur voit le message de GLPI et
  corrige avant l'envoi : le support n'a plus à le recontacter.
- **Formulaires d'incident : urgence et impact** (#320) : « Compte bloqué ou session verrouillée »,
  « Problème d'impression d'étiquettes ou de codes-barres » et « Erreur d'interface ou de
  traitement automatique » demandent l'urgence (reprise sur le ticket) et, quand elle est au moins
  haute, qui est touché. Relancer l'assistant met à jour ces formulaires s'ils n'ont pas été
  retouchés dans GLPI.

## [1.35.1] - 2026-11-27

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Fixed

- **Onglets des écrans du plugin lisibles** : les libellés des onglets prennent la couleur du texte
  de la page, quelle que soit la palette de GLPI (contraste d'au moins 4,5:1, relevé par le parcours
  des pages des contrôles de sécurité communs v1.11.3, auxquels passe le dépôt).

## [1.35.0] - 2026-11-24

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Gestion des changements selon ITIL** (#472) : nouvelle option de l'étape 12 de l'assistant
  (« Suivis, validations & modèles »), décochée par défaut. Elle crée, avec les objets natifs de
  GLPI, le groupe **CAB** (vide : l'administrateur y ajoute les personnes qui décident), trois
  familles de catégories réservées aux changements, chacune reliée à son modèle de changement :
  « Changement normal » (analyse d'impact, plan de déploiement et plan de retour arrière
  obligatoires), « Changement urgent » (description et plan de retour arrière obligatoires) et
  « Changement standard (pré-approuvé) » avec un petit catalogue de cinq changements courants dont
  le modèle pré-remplit le titre, la description et les plans. Une règle métier native sur les
  changements envoie à la création une demande d'approbation au groupe CAB (un membre répond pour
  le groupe) pour tout changement normal ou urgent ; les changements standard n'en reçoivent
  aucune. Rien d'existant n'est modifié (un modèle déjà choisi sur une catégorie est conservé) ;
  l'option exige le droit natif « Règles métier pour les changements » en modification. Au
  quotidien, tout se passe dans Assistance > Changements.

### Fixed

- **Tests : plus de modèles « Phpunitdup… » laissés dans la base** (#496) : le test des doublons
  d'intitulés purge dans `tearDown()` (exécuté même quand une assertion échoue) les fabricants,
  modèles et matériels qu'il crée, les règles de dictionnaire et le fabricant « HP » qu'il a
  ajoutés, et rétablit l'option d'unicité telle qu'elle était. Les restes d'anciennes exécutions
  sont purgés avant et après la classe ; le test vérifie qu'il ne reste rien.
- **Import Jira Cloud : requête bornée** (#503) : Jira Cloud refuse une recherche sans
  restriction sur `/rest/api/3/search/jql`. L'import par l'API demande maintenant la clé du ou des
  projets (obligatoire), une date de mise à jour (facultative) et un filtre JQL facultatif ; la
  requête envoyée est toujours bornée par projet, triée par date de création puis clé, et paginée
  par `nextPageToken` jusqu'à la dernière page (`isLast`). Une requête non bornée n'est jamais
  envoyée, un jeton de page répété arrête la lecture, et le client s'annonce sous un nom générique.
  Testé contre un faux Jira Cloud bâti sur la réponse d'exemple de la spécification officielle.

## [1.34.0] - 2026-11-23

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Fixed

- **Tests indépendants de la langue** (#501) : les 12 assertions relevées par le contrôle commun
  ne dépendent plus de la langue de l'instance. Les libellés traduits sont testés en anglais forcé
  puis restauré, les données de test qui ressemblaient à un libellé sont renommées, et les vrais
  faux positifs sont justifiés dans `.glpi-security-exceptions`. Le contrôle passe en mode bloquant.
- **Contrastes et accessibilité** (#495) : badges en `bg-*-subtle text-*-emphasis` au lieu de
  `bg-*-lt` (contraste insuffisant relevé par le parcours des pages), étape courante de l'import
  CSV, bouton « Configuration express » et barre de progression de l'assistant (nom accessible),
  liens soulignés dans les phrases des pages d'import.
- **Types de licence logicielle sur une installation neuve** (#499) : les colonnes
  `software_license_types_enabled` et `software_license_type_icons_enabled` n'étaient créées que par
  la migration d'une mise à jour, pas à l'installation ; l'option de l'assistant ne pouvait pas être
  enregistrée sur un GLPI où le plugin était installé à neuf. Relevé par le test commun de mise à
  jour (glpi-plugin-security v1.10).

### Changed

- **Navigation : réglages dans la page du plugin, usage sous une seule entrée de menu** (#495).
  - L'icône « Configurer » de **Configuration > Plugins** ouvre maintenant une vraie page de
    réglages, en onglets : **Général** (version installée et dernière version publiée, liens vers
    les droits, les notifications et les actions automatiques), **Audit** (délais des contrôles du
    parc, rapport périodique : fréquence, destinataires, envoi seulement en cas de changement) et
    **Fin de support** (activation de endoflife.date, mode hors ligne, correspondances, import d'un
    fichier hors ligne). Ces réglages quittent la page d'audit, qui garde l'usage : constats,
    corrections, « Télécharger les dates » et « Envoyer le rapport maintenant ». Les anciens
    formulaires de la page d'audit restent acceptés pendant cette version et renvoient vers
    l'onglet du réglage. Mêmes droits qu'avant.
  - L'entrée de menu **Configuration > Profils de configuration** devient **Configuration >
    Configuration GLPI Auto**, avec une barre d'onglets commune à ses écrans : Assistant, Profils et
    Blueprints, Audit de configuration, Historique, Plan d'adressage, Importer des tickets (Jira ou
    CSV). La liste des profils et l'historique, jusqu'ici joignables seulement par un lien, sont
    dans le menu et ont un fil d'Ariane complet. Un onglet n'apparaît qu'avec les droits de sa page.
  - Les **types de carburant** apparaissent dans **Configuration > Intitulés**.
  - L'encadré « Version du plugin » passe de l'assistant à l'onglet Général des réglages.
  - Le menu est gardé en session par GLPI : reconnectez-vous après la mise à jour pour voir le
    nouveau nom de l'entrée.
- CI : contrôle d'ergonomie (réglages, menus, fil d'Ariane) et parcours de toutes les pages
  désormais bloquants (#495).
- CI : contrôles de sécurité communs glpi-plugin-security v1.10.1 (secrets, dépendances, CodeQL,
  test de mise à jour depuis la version publiée, tests d'intégration en français, parcours de toutes
  les pages) ; jobs Trivy et Dependency Review de la CI du plugin retirés, couverts par le workflow
  commun.

## [1.33.0] - 2026-11-22

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Fixed

- **Badges verts et bleus sans fond sur la page d'audit** (parime/glpi-plugin-template#10). GLPI et
  Tabler ne définissent les classes `bg-X-subtle` et `text-X-emphasis` que pour les couleurs de
  thème (primary, success, warning, danger...) : dans la section « Fin de support des systèmes et
  du matériel », le badge « Activé » (vert) et le nombre de cycles par produit (bleu) s'affichaient
  sans fond. Le plugin charge désormais la feuille commune
  `public/css/configurationglpiauto.css` (hook `ADD_CSS`), qui définit ces classes pour les douze
  couleurs nommées de Tabler, en thème clair et sombre. Un test unitaire échoue si le code utilise
  une classe de ce type que ni Tabler ni cette feuille ne définissent.

## [1.32.0] - 2026-11-22

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Audit : sessions actives et ré-authentification de GLPI 12** (issue #470) : nouvelle section
  de la page d'audit et nouveau contrôle « Sessions et ré-authentification (GLPI 12) » (poids
  sécurité). Un tableau explique et vérifie, avec un badge de couleur et un lien vers l'écran de
  GLPI où il se règle, chaque réglage lié : ré-authentification avant les actions sensibles
  (constante `GLPI_DISABLE_REAUTH`, critique si elle la désactive), action automatique
  « session » qui ferme les sessions expirées, durée de « Se souvenir de moi » (plus de 7 jours
  signalée) et conservation de l'historique des connexions (0 jour signalé). Les comptes à
  privilèges connectés depuis plus de 24 heures et les autres comptes dont une session a plus de
  7 jours sont listés, avec un lien vers l'onglet « Sessions » de leur fiche. Lecture seule :
  aucune session n'est fermée. Sous GLPI 11, la section affiche « Sans objet sous GLPI 11 » et le
  contrôle sort de la note de durcissement au lieu de paraître conforme.

## [1.31.0] - 2026-11-21

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Audit : écarts avec le dernier Blueprint appliqué** (partie de l'issue #468) : nouvelle section
  de la page d'audit et nouveau contrôle « Conformité au dernier Blueprint appliqué » (poids
  exploitation). La configuration enregistrée du plugin, dernier Blueprint déployé, est comparée à
  GLPI : SLA et OLA du « SLA standard » (délais, calendrier, éléments supprimés ou ajoutés à la
  main), plages du calendrier partagé jour par jour, branches de catégories et statuts choisis mais
  absents. Chaque écart porte un badge Ajouté, Modifié ou Supprimé, la valeur dans GLPI et celle du
  Blueprint. Lecture seule : « Réappliquer le Blueprint » ouvre l'écran de déploiement, qui rappelle
  les écarts et propose (case cochée d'office si des délais ont changé) de réaligner les SLA déjà
  créés ; « Adopter les nouvelles valeurs » renvoie à l'assistant. Rien n'est comparé tant
  qu'aucun Blueprint n'a été appliqué.

## [1.30.0] - 2026-11-21

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Audit : note de durcissement en %, historique et comparaison entre deux audits** (issue #466) :
  la page d'audit affiche une note globale et une note par domaine, calculées sur les contrôles
  applicables (les contrôles désactivés dans les réglages ne comptent pas), avec des badges
  colorés et un encadré qui explique la pondération : 3 pour la sécurité (comptes par défaut, mots
  de passe, double authentification, comptes à privilèges, fin de support), 2 pour l'exploitation,
  1 pour la qualité des données ; un contrôle à surveiller rapporte la moitié de son poids, un
  contrôle critique rien, une information ne retire aucun point. Une photo par jour (note et statut
  de chaque contrôle, sans aucun détail des constats) est gardée dans un historique, alimenté par
  la page et par le rapport périodique ; deux audits se comparent : contrôles améliorés, dégradés,
  nouveaux et retirés, et écart de points. Lecture seule : rien n'est corrigé.

## [1.29.0] - 2026-11-21

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Audit : fin de support des systèmes et du matériel** (issue #467) : contrôle facultatif
  (désactivé par défaut) qui signale le matériel en service dont le système d'exploitation ou le
  modèle est hors support, ou le sera dans le délai choisi (180 jours par défaut), d'après les
  dates publiques d'endoflife.date. Correspondance explicite « Nom dans GLPI = produit [cycle] »,
  avec des propositions pour les systèmes courants ajoutées seulement sur clic. Seule l'API
  endoflife.date est appelée, et seulement sur « Télécharger les dates » ; les dates sont gardées
  en base (nouvelle table `glpi_plugin_configurationglpiauto_eolcaches`) et le contrôle ne lit
  que ce cache. Mode hors ligne : aucun appel, import du fichier JSON d'un produit. Lecture
  seule : « Créer les tickets » ouvre un ticket lié au matériel, sans jamais le modifier.

## [1.28.0] - 2026-11-21

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Audit : revue des comptes à privilèges** (issue #465) : nouveau contrôle qui signale plus de
  3 comptes Super-Admin (profils pouvant modifier la configuration générale), les comptes de
  l'interface standard sans connexion depuis plus de 90 jours, ceux qui ne se sont jamais
  connectés (créés depuis plus de 30 jours) et, quand un annuaire LDAP est actif, plus d'un compte
  local à privilèges. Chaque compte renvoie vers sa fiche. Lecture seule, jamais corrigé
  automatiquement. Le contrôle de double authentification partage la même liste de comptes.

## [1.27.0] - 2026-11-21

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Double authentification** (issue #464) : l'étape Réglages généraux propose d'imposer la
  double authentification native de GLPI (GLPI 11 et plus) aux profils de l'interface standard.
  Super-Admin, Admin et Technicien sont pré-cochés, la case principale reste décochée : rien ne
  change sans le choix de l'administrateur. Chaque profil affiche son état et le nombre de comptes
  sans application d'authentification. Purement additif (une obligation en place n'est jamais
  retirée), droit natif de modification des profils requis, profils retenus par leur nom dans les
  Blueprints.
- **Audit** : nouveau contrôle « comptes à privilèges sans double authentification » (comptes
  actifs ayant un profil de l'interface standard, sans application enregistrée et non soumis à
  l'obligation). Jamais corrigé automatiquement : la correction est proposée dans l'assistant.

### Changed

- CI : contrôles de sécurité communs glpi-plugin-security v1.9.0 (charte commune et contrôle des menus bloquants par défaut).

## [1.26.0] - 2026-11-17

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Changed

- CI : contrôles de sécurité communs v1.8.2 (scripts communs bien pris à la version appelée).
- **CI** : contrôles des points d'entrée, de la matrice d'accès et des exigences marketplace repris
  par les contrôles communs (glpi-plugin-security v1.8.0, issue parime/glpi-plugin-security#11) ;
  les copies de `.github/scripts/` sont retirées. Les fichiers de réglage restent dans ce dépôt.
- **Traductions** : `locales/configurationglpiauto.pot` est désormais versionné, source unique lue
  par Hosted Weblate ; le job « Locale Completeness » échoue s'il n'est plus à jour avec le code.
  Langue des msgid écrite dans `CONTRIBUTING.md` et `AGENTS.md` : le français, sans mélange, sans
  migration imposée (charte commune, sections 2 et 2 bis ; issue #439).

### Added

- **Documentation par rôle** (issue #445) : section « Par où commencer ? » en tête des README et
  parcours courts par rôle (administrateur GLPI avec une première configuration en 10 étapes,
  responsable du parc, responsable du helpdesk, auditeur de configuration) dans `docs/ROLES.md` et
  `docs/ROLES.en.md`, avec les menus et étapes actuels ; pages ajoutées au wiki.
- **Assistant : étape « Inventaire Docker »** (issue #452), affichée seulement si le plugin
  Inventaire Docker (`dockerinventory`, 0.7.0 et plus) est actif. Elle déclare ses connexions sans
  passer par les écrans du plugin : Portainer (adresse, jeton, rappel des limites de Portainer CE),
  WUD (adresse, compte au rôle `ro`), Harbor (adresse, compte robot, registres maîtrisés) et, avec
  Inventaire Docker 0.8.0, Kubernetes (adresse, jeton, certificat d'autorité). Chaque source se
  teste avant l'enregistrement, et le résultat s'affiche tel quel : un avertissement reste un
  avertissement. L'enregistrement refait le test et passe par la classe `Connection` du plugin, qui
  chiffre le secret avec la clé de GLPI ; il n'est jamais renvoyé ni journalisé. Une connexion de
  même adresse déjà déclarée n'est jamais modifiée. Rien n'est importé : « Lancer un premier
  import » ouvre la page du plugin. Exige le droit « Configuration » en modification, celui
  d'Inventaire Docker pour créer une connexion. Nouveau point d'entrée
  `ajax/dockerinventory_connection.php`, ajouté à la matrice d'accès.

- **Encadré d'aide « À quoi sert cette page ? »** en tête de chaque page d'usage (assistant, profils
  de configuration, audit, historique et restauration, déploiement, imports CSV, Jira, Blueprint et
  plan d'adressage) : ce que fait la page et ce qui est attendu, repliable, choix mémorisé par page
  (charte commune, section 8 ; issue #440). Gravité des constats de l'audit en badge commun
  (Critique, À surveiller, Information). Icônes Tabler à la place des deux dernières icônes Font
  Awesome (historique, profils de configuration). Textes traduits dans les 18 langues.
- **Catalogue de services : formulaires plus complets et plus conditionnels** (issue #320, premier
  lot). Cinq nouveaux formulaires dans la rubrique IT & SI : « Arrivée d'un nouveau
  collaborateur » (identité, date, responsable, contrat, site, matériel, accès ; le modèle de
  portable ou le type de téléphone n'est demandé que si ce matériel est coché, la date de fin que
  pour un contrat temporaire), « Départ d'un collaborateur » (matériel à récupérer, sauf mutation ;
  messagerie et fichiers, avec le collègue qui les reprend), « Demande d'accès à une application »
  (niveau d'accès, durée, approbation du responsable désigné), « Signaler un e-mail suspect ou un
  incident de sécurité » (questions propres à l'hameçonnage, à l'appareil perdu ou infecté, à la
  gravité ; la catégorie du ticket suit ce qui est signalé) et « Demande de droits administrateur »
  (périmètre, poste concerné, durée, justification, approbation).
- Formulaires construits en plusieurs **sections**, elles-mêmes conditionnelles, avec de nouvelles
  conditions (une option parmi plusieurs, case cochée, urgence au moins haute) et de nouveaux types
  de question (urgence, lieu, appareil de l'utilisateur, adresse e-mail).
- Ticket calculé depuis les réponses : urgence, lieu, appareil associé, responsable en
  observateur, approbation, et catégorie selon la réponse (une destination par catégorie, créée
  seulement si l'option est choisie). « Restauration de données » demande désormais une vraie
  urgence (reprise sur le ticket) et, si elle est haute, le travail bloqué.
- Texte de présentation de chaque formulaire de la bibliothèque dans le catalogue.

## [1.25.1] - 2026-11-16

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Changed

- Relancer l'assistant **met à jour** un formulaire de la bibliothèque dont la définition a
  changé, sur place (même formulaire, mêmes droits d'accès, même rubrique) et sans doublon, sauf
  s'il a été retouché dans GLPI depuis sa création : il est alors laissé tel quel. Un formulaire mis
  à la corbeille n'est pas recréé ; un formulaire créé par une version précédente n'est pas modifié
  (le supprimer pour obtenir la nouvelle version). Nouvelle table
  `glpi_plugin_configurationglpiauto_managedforms` (empreintes des formulaires construits).
- CI : contrôles de sécurité communs v1.7.1 (exceptions de menus de la charte, correction du jeu de données du contrôle de désinstallation).
- CI : le contrôle « Sécurité commune » ne tourne plus sur chaque push de branche de travail, seulement sur les PR et les branches principales (moins d'exécutions en double et de notifications d'échec).
- Traductions collaboratives sur Hosted Weblate : section « Traductions » des README avec le badge
  d'avancement et le lien pour contribuer.
- Documentation : lien vers la charte commune des plugins ([CHARTE.md](https://github.com/parime/glpi-plugin-template/blob/main/CHARTE.md))
  dans `AGENTS.md` et les README ; contrôles de sécurité communs v1.7.0 (charte commune et
  menus, en avertissement).
- Identifiant de licence standardisé : GPL-3.0-or-later (au lieu de GPLv3) ; contrôle de la
  charte commune passé en mode bloquant.

## [1.25.0] - 2026-11-15

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Étape « Réception des tickets par e-mail »** dans l'assistant (issue #429, étape 19, le
  récapitulatif passe en 20) : une ou plusieurs boîtes à relever (adresse, serveur, IMAP ou POP3,
  sécurité et port, identifiant, dossiers des messages traités et refusés, taille maximale des
  pièces jointes). Chaque boîte devient un collecteur GLPI natif nommé par son adresse, **créé
  désactivé** sauf case « Activer la relève dès maintenant » cochée ; réexécution sans doublon, un
  collecteur déjà actif n'est jamais désactivé. Le mot de passe, facultatif, est transmis à GLPI
  qui le chiffre : jamais enregistré dans la configuration du plugin, l'historique ou un profil
  exporté, jamais réaffiché.
- Routage par boîte : entité (règle de collecteur placée avant la règle « Root » de GLPI),
  catégorie et groupe en charge (règle métier des tickets, à la création), noms recherchés dans
  GLPI et signalés s'ils sont introuvables. Règles reconnues par leur identifiant : renommables,
  déplaçables et désactivables ensuite dans GLPI.
- Refus des messages automatiques, sans réponse : règles natives de GLPI activées (notifications de
  GLPI, en-tête Auto-Submitted, et sur option X-Auto-Response-Suppress), messages d'absence (sujets
  dans les langues du plugin), erreurs de distribution (mailer-daemon, postmaster), et en option
  les expéditeurs hors des domaines autorisés.
- Bouton « Tester la connexion » pour les collecteurs déjà enregistrés : connexion de GLPI lui-même
  (`MailCollector::connect()`), aucun message relevé ni déplacé.
- Audit de configuration : collecteur en erreur, collecteurs sans règle d'entité active (chaque
  message serait refusé), boucle de messages (boîte relevée qui est aussi une adresse d'envoi de
  GLPI, règles natives de refus désactivées).
- Nouveau droit vérifié avant le déploiement : règles des collecteurs (`rule_mailcollector`) ; les
  collecteurs eux-mêmes exigent le droit natif de configuration.

## [1.24.0] - 2026-11-15

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Import générique de tickets depuis un fichier CSV** (issue #430), bouton « Importer des tickets
  (CSV) » sur la page du plugin : pour quitter un autre outil d'assistance ou un suivi tenu dans un
  tableur. Fichier en UTF-8 ou Windows-1252, séparateur (virgule, point-virgule, tabulation) détecté.
  Étape « Colonnes » : la colonne de chaque champ (identifiant d'origine, titre, description,
  statut, type, priorité, catégorie, demandeur et technicien par nom ou adresse e-mail, groupe de
  techniciens, dates d'ouverture et de résolution, commentaires, étiquettes) est proposée d'après le
  nom des en-têtes, en français ou en anglais, avec des exemples de valeurs. Puis le même aperçu à
  blanc que l'import Jira, avec la correspondance des statuts, types, priorités et catégories (une
  catégorie GLPI du même nom est proposée), les mêmes lots avec reprise, le même journal CSV et
  aucune notification. Dates au format français (14/11/2026 09:30) ou ISO.
- Commentaires dans une seule colonne (un par ligne de la cellule, séparés par « | » ou par un
  texte au choix ; « date;auteur;texte » garde la date et l'auteur) ou dans un second fichier lié par
  l'identifiant ; pièces jointes depuis une archive ZIP (un dossier par identifiant, 10 Mo par
  fichier, 200 Mo en tout).
- Modèles de correspondance : les choix de colonnes s'enregistrent pour le fichier suivant du même
  outil, et s'exportent ou s'importent en JSON vers une autre instance.
- Réimport sans doublon grâce à l'identifiant d'origine, propre à chaque outil : un identifiant
  « 42 » d'un tableur ne se confond ni avec un autre outil ni avec une clé Jira.

### Changed

- Import Jira et import CSV partagent le même moteur (aperçu, lots, journal, réimport). Au réimport,
  un commentaire sans date déjà présent à l'identique n'est plus ajouté une seconde fois ; le groupe
  de techniciens indiqué par le fichier est ajouté même si une règle métier en attribue un autre.

- Fichiers de citation et d'attribution : `CITATION.cff`, `NOTICE`, `AGENTS.md` (consignes de licence
  pour les assistants de code) et section « Réutilisation et citation » des README.

## [1.23.0] - 2026-11-08

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Import Jira par lots, avec reprise** (issue #345) : 25 tickets par requête, la page enchaîne
  seule et affiche l'avancement. Une page quittée ou une coupure : au retour, l'import reprend où
  il s'est arrêté (le lot interrompu est rejoué sans doublon). L'import peut être arrêté en gardant
  les tickets déjà importés.
- **Journal de l'import** téléchargeable en CSV (horodatage, message), pendant et après l'import.
- **Étiquette « Sécurité » vers les incidents de sécurité** (issue #345) : avec le plugin GRC
  (grcmanager), l'aperçu propose de relier chaque ticket étiqueté « Sécurité » (ou security, SSI,
  cybersécurité) à un incident de sécurité, par la même fonction que l'action groupée de grcmanager ;
  un ticket déjà relié garde son incident.

## [1.22.0] - 2026-11-08

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Import Jira : entité et catégorie par projet** (issue #345) : l'aperçu propose, pour chaque
  projet Jira, l'entité (celle de l'import par défaut) et la catégorie des tickets créés. Une entité
  hors de celles de l'utilisateur, ou une catégorie invisible depuis l'entité choisie, sont
  ignorées. Un ticket déjà importé garde son entité et sa catégorie.

## [1.21.0] - 2026-11-08

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Import Jira : sujets fréquents** (issue #345) : l'aperçu montre les mots qui reviennent le plus
  dans les titres importés (comptés une fois par ticket, mots vides ignorés), avec deux exemples et
  les formulaires actifs du catalogue de services qui y répondent ; un sujet fréquent sans
  formulaire est signalé comme candidat au catalogue. Lecture seule.

## [1.20.0] - 2026-11-08

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Import Jira : étiquettes** (issue #345, phase 2) : l'aperçu liste les étiquettes Jira. Avec le
  plugin Tag, une case (cochée par défaut) les pose sur les tickets : une étiquette active du même
  nom est réutilisée, sinon elle est créée (récursive) dans l'entité de l'import ; le réimport ne
  duplique ni étiquette ni lien. Sans le plugin Tag, une note l'indique et l'import n'est pas
  modifié.

## [1.19.0] - 2026-11-08

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Import Jira : pièces jointes** (issue #345, phase 2) : lors d'un import par l'API, les pièces
  jointes sont téléchargées pendant la lecture (le jeton n'est pas conservé), puis ajoutées aux
  tickets comme documents GLPI, avec les extensions autorisées par GLPI. Téléchargement seulement
  depuis l'adresse de Jira elle-même (le jeton n'est jamais envoyé ailleurs), 10 Mo par fichier et
  200 Mo en tout ; les pièces écartées sont comptées dans l'aperçu. Le réimport ne les ajoute pas
  une seconde fois.

## [1.18.0] - 2026-11-08

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Import Jira par l'API REST** (issue #345, phase 2) : en plus de l'export CSV, lecture directe
  des tickets par l'API de Jira Cloud (adresse e-mail et jeton d'API) ou Data Center (jeton
  d'accès personnel), filtrée par une requête JQL, paginée et bornée à 5 000 tickets. Même aperçu
  à blanc et même import ensuite. Le jeton sert à cette seule lecture, il n'est jamais enregistré ;
  HTTPS exigé sauf case cochée explicitement. Messages d'erreur dédiés (accès refusé, adresse
  introuvable, requête JQL refusée) et, sur GLPI 12, explication pour autoriser un Jira interne
  (réseau privé) par la constante GLPI_SERVERSIDE_URL_ALLOWED_PRIVATE_NETWORKS_CONTEXTS.

### Changed

- **Marketplace GLPI** (issue #355) : l'import Jira écrit désormais le contenu des tickets et des
  commentaires par des gabarits Twig. Plus aucun affichage HTML n'est écrit en PHP dans le plugin.

## [1.17.0] - 2026-11-06

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Couleur de la charte des notifications publiée pour les autres plugins** (grcmanager #380) :
  quand la charte est appliquée, sa couleur est enregistrée dans la configuration de GLPI (contexte
  `plugin:configurationglpiauto`, clé `notification_branding_color`, valeur `#rrggbb`). GRC Manager
  l'utilise pour habiller ses rappels de tests d'efficacité. Une charte déjà appliquée publie sa
  couleur à la mise à jour ; la clé est retirée à la désinstallation.

### Fixed

- **Tests de la charte des notifications** : les modèles créés par la suite sont de nouveau
  supprimés après chaque test (le motif de nettoyage ne correspondait plus à leur nom).

## [1.16.0] - 2026-11-04

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Fixed

- **Désinstallation : champ « type_carburant » du type d'actif Véhicule retiré.** Sa liste est une
  classe du plugin : il restait après la désinstallation et pointait vers une classe disparue. Le
  type d'actif et ses autres champs sont conservés. Le contrôle commun des restes crée désormais ce
  type d'actif avant de désinstaller, pour détecter une régression.

### Changed

- **« Compte compromis / Fuite de données » scindée en deux** (« Sécurité SI ») : un compte
  compromis est un accès non autorisé, une fuite est une perte de confidentialité, avec ses
  propres obligations (notification RGPD sous 72 h) et un traitement différent.
  - La sous-catégorie existante devient « Compte compromis / Accès non autorisé », renommée en
    place : les tickets déjà classés ne bougent pas ; ceux qui étaient des fuites sont à
    reclasser à la main.
  - Nouvelle sous-catégorie « Fuite de données », créée à la mise à jour sous la branche déjà
    installée (rien n'est créé si la branche n'a pas été choisie), avec sa clé
    `security_data_breach_itilcategories_id` lue par GRC Manager.

### Changed

- **Catégorie « Sécurité SI > Malware / Ransomware »** (anciennement « Indisponibilité / Malware /
  Ransomware ») : une indisponibilité est l'effet d'un incident, pas un type d'incident de
  sécurité ; les pannes ont leurs catégories « Infrastructure & Serveurs » et « Supervision &
  Alertes ». La mise à jour renomme la catégorie en place (les tickets déjà classés ne bougent
  pas), traductions comprises. Une catégorie homonyme créée à la main hors de la branche n'est
  jamais touchée.

### Added

- **Catégories « Sécurité SI » repérables par identifiant** (grcmanager #372) : l'identifiant de
  la branche et de chacune de ses sous-catégories est enregistré dans la configuration de GLPI
  (contexte `plugin:configurationglpiauto`, clés `security_itilcategories_id`,
  `security_malware_itilcategories_id`…), sur le modèle des arrivées et départs. GRC Manager y
  range ses incidents de sécurité et leurs tickets au lieu de créer ses propres catégories. Une
  installation antérieure retrouve une seule fois les catégories déjà créées ; un identifiant
  enregistré n'est jamais remplacé par un homonyme. Supprimé à la désinstallation.

## [1.15.0] - 2026-11-01

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Polonais (pl_PL)** : assistant, audit, formulaires et messages.
- **Variantes régionales des traductions** : en_US, es_MX et les espagnols d'Amérique latine,
  fr_CA, fr_BE, pt_PT. GLPI ne se replie pas d'une variante vers sa langue de base : un
  utilisateur réglé en es_MX voyait le plugin en anglais. Copies tenues à jour par
  `.github/scripts/sync-locale-variants.sh`, vérifiées en CI.

### Added

- **Arrivées et départs** (issue grcmanager #362) : les identifiants des gabarits de tâche et des
  catégories d'arrivée et de départ créés par l'assistant sont enregistrés dans la configuration de
  GLPI (contexte `plugin:configurationglpiauto`, clés `arrival_tasktemplates_id`,
  `arrival_itilcategories_id`, `departure_tasktemplates_id`, `departure_itilcategories_id`). Le
  plugin assetsign les réutilise pour ses tickets d'arrivée et de départ. À la mise à jour, les
  objets déjà créés par une version antérieure sont retrouvés une fois et enregistrés.

### Changed

- **Plus de tiret cadratin** (issue #390) : dans les textes affichés, les noms des objets créés,
  les traductions et la documentation, il est remplacé par « : », une virgule ou « - » selon le
  cas. À la mise à jour, les objets créés par une version antérieure sont renommés (nom, nom de
  gabarit, nom complet des arborescences, traductions, icône comprise), pour que l'assistant les
  retrouve au lieu d'en créer un second. Seuls les noms donnés par le plugin sont touchés : un nom
  modifié par l'administrateur reste tel quel. Les textes déjà enregistrés (descriptions, contenus)
  ne sont pas réécrits.

### Fixed

- Historique de configuration : la liste n'affichait qu'un numéro par ligne ; les sauvegardes
  automatiques ont un libellé, le type et la date s'affichent, les plus récentes d'abord.
- Audit, plan d'adressage, import Jira : le fil d'Ariane indiquait « Profils de configuration »
  avec un bouton « Ajouter » qui créait un profil ; chaque page a désormais sa propre entrée.
- Assistant, étape 1 : les noms et descriptions des profils livrés restaient en français dans
  toutes les langues ; ils sont traduits (un profil renommé par l'administrateur reste tel quel).
- Traduction anglaise : quatre textes de l'audit étaient suivis de leur version française.

## [1.14.0] - 2026-10-29

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- Assistant, intégration GRC Manager (#339) : amorcer le registre des risques de GRC Manager avec
  les risques types de son catalogue (infrastructure ; systèmes d'IA ISO/IEC 27090 en option,
  GRC Manager 2.17 et suivants). Point de départ de l'appréciation des risques ISO 27001 : chaque
  risque est créé « identifié », avec ses menaces, ses questions et ses mesures de l'Annexe A, à
  évaluer ensuite. Décoché par défaut ; nécessite le droit de création sur le registre des risques ;
  un risque type déjà importé n'est jamais recréé.

### Changed

- Compatibilité GLPI 12 revérifiée sur GLPI 12.0.1 (#284) : installation des trois plugins, suite
  d'intégration (655 tests). La CI teste désormais GLPI 12.0.1 et 11.0.12 (au lieu de 12.0.0 et
  11.0.11). Le bug du cœur sur les questions « Élément » des formulaires (élément non lié au ticket,
  glpi-project/glpi#25903) est corrigé dans GLPI 12.0.1 : la limite connue est retirée du README,
  GLPI 12.0.1 ou plus récent est conseillé.

## [1.13.1] - 2026-10-29

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Fixed

- Archive publiée : les fichiers de développement `.editorconfig`, `.phpstan-bootstrap.php`,
  `phpstan.glpi12.neon` et `phpunit.xml` n'y figurent plus (présents depuis la 1.12.0, sans effet
  sur le fonctionnement). Contrôle commun de l'archive à chaque PR (glpi-plugin-security v1.4.0).

## [1.13.0] - 2026-10-29

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Changed

- HTML écrit en PHP passé dans des gabarits Twig (#355, revue de la marketplace GLPI) : formulaire
  de point de sauvegarde (historique), tickets ouverts par le mode Audit (garanties, matériels
  incomplets, matériels fantômes), habillage des e-mails de tickets, modèle du rapport d'audit
  périodique. Les deux articles d'usage de la FAQ du portail sont rangés dans
  `data/faq-portal/<langue>.json`, comme les fiches de bonnes pratiques. Contenu identique, à
  l'encodage près des apostrophes (`&#039;`) ; l'habillage des e-mails échappe désormais aussi
  ses libellés. Reste l'import Jira (4 chaînes).
- Revues périodiques de GRC Manager : la classe est appelée sous son nouveau nom
  (`GlpiPlugin\Grcmanager\PeriodicReview`, GRC Manager 2.17), et sous l'ancien
  (`PluginGrcmanagerPeriodicReview`) avec les versions précédentes. L'ancien nom n'est gardé par
  GRC Manager que comme alias temporaire.
- Analyse statique (#324) : les exceptions PHPStan sur les gardes défensives (`?? défaut`,
  `is_array()`, comparaisons sur des constantes) ne valent plus que pour les fichiers relus un
  par un ; un nouveau cas ailleurs fait échouer la CI au lieu d'être masqué. Aucune ne cachait de
  bogue.

### Fixed

- Sans le dossier `vendor/` (archive incomplète, clone sans `composer install --no-dev`), le plugin
  refuse de s'installer avec un message clair au lieu de provoquer une erreur fatale sur chaque page de
  GLPI (note de la revue de sécurité de la marketplace).

## [1.12.0] - 2026-10-27

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Groupe RSSI de GRC Manager** (issue #339) : quand le plugin GRC Manager est actif,
  l'assistant propose de créer le groupe « RSSI » et de le déclarer comme groupe RSSI de GRC Manager
  (lecture des documents de tous les audits internes et des copies de quiz des formations). Sans
  effet si un groupe RSSI est déjà choisi dans GRC Manager.
- **Revues périodiques de GRC Manager** (issue #339) : option facultative de l'assistant qui active les
  revues périodiques du SMSI de GRC Manager (droits d'accès, comptes à privilèges, matrice des flux,
  registre des risques, tests de restauration…) à leur fréquence recommandée, attribuées au groupe
  RSSI : un ticket récurrent natif par revue. Les revues déjà actives ne sont pas modifiées.
- **Réglages d'assetsign** (issue #339) : quand le plugin assetsign est actif, l'assistant renseigne
  l'entreprise (en tête des PDF de remise, par défaut la première entité de l'arborescence) et le lien
  de la charte informatique (prérequis des campagnes de charte). Seuls les réglages encore vides dans
  assetsign sont renseignés.

## [1.11.0] - 2026-10-27

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Onglet « Configuration GLPI Auto » dans les profils** (Administration > Profils) : matrice des
  droits du plugin (profils de configuration, configuration). Ils n'étaient réglables qu'en base,
  hors Super-Admin. Visible avec le droit « Profils » du cœur et l'accès au plugin. Contrôle commun
  « profile-right » (glpi-plugin-security v1.1.0).

### Fixed

- **Désinstallation complète** : l'historique, les préférences d'affichage, notes, recherches
  enregistrées et liens de documents des objets du plugin sont retirés des tables du cœur.

### Security

- Contrôles de sécurité communs aux plugins GLPI branchés sur la CI
  ([parime/glpi-plugin-security](https://github.com/parime/glpi-plugin-security)) : règles Semgrep,
  contenu des onglets sans droit, cibles de notification, restes après désinstallation.

## [1.10.0] - 2026-10-25

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Gabarits « cyber »** (issue #340) :
  - trois gabarits de tâche d'hygiène informatique, en 6 langues : nettoyage d'un poste infecté,
    accueil d'un prestataire externe, revue des privilèges d'accès ;
  - trois modèles de tickets récurrents : revue annuelle des privilèges d'accès, test de
    restauration des sauvegardes, revue des comptes de service.

- **FAQ : 12 fiches de bonnes pratiques de sécurité** (issue #321), ajoutées à la FAQ du portail
  (case « Ajouter des articles de FAQ ») en 6 langues. Elles couvrent : mot de passe robuste, ne
  jamais partager son mot de passe, verrouiller sa session, moindre privilège, authentification
  multifacteur, hameçonnage, clés USB, mises à jour, télétravail et VPN, où enregistrer ses
  documents, données personnelles (RGPD), et que faire en cas d'incident. Textes rédigés pour le
  plugin.
- Test de compilation de tous les gabarits Twig : une apostrophe non échappée cassait l'assistant
  sans être détectée.
- **Déploiement direct d'un Blueprint, mode MSP** (issue #338) : une configuration exportée d'une
  instance se déploie sur une autre sans repasser par les étapes de l'assistant :
  - à l'application d'un Blueprint, le nouveau bouton **« Appliquer la sélection et déployer »**
    enchaîne sur un écran récapitulatif. Une configuration déjà identique propose directement
    « Déployer cette configuration » ;
  - le **récapitulatif** indique le nombre d'entités de premier niveau (clients ou sites), les
    fonctionnalités activées par thème et les droits GLPI natifs du compte. Un droit manquant
    signale la partie qui sera ignorée ;
  - « Déployer maintenant » (avec confirmation) lance exactement le déploiement du bouton
    « Terminer » de l'assistant : mêmes contrôles, même historique pour annuler, rien n'est
    supprimé.
- **Plan d'adressage : réseaux IP et VLAN par site** (issue #343), bouton « Plan d'adressage (réseaux
  et VLAN) » sur la page du plugin, et lien depuis l'étape « Lieux » de l'assistant :
  - tableau collé depuis un tableur ou fichier CSV (site, VLAN, nom, réseau, passerelle, rôle ;
    titres français ou anglais, ou colonnes dans cet ordre) ;
  - **aperçu** ligne par ligne avant toute création : VLAN hors 1-4094, réseau illisible ou qui
    n'est pas l'adresse du réseau (avec la correction proposée), passerelle hors du réseau, site
    inconnu, réseaux qui se chevauchent dans le tableau. Les lignes en erreur sont ignorées ;
  - création des objets **natifs** de GLPI : VLAN (Configuration > Intitulés > VLAN) et réseaux IP,
    reliés entre eux et rattachés à l'entité du site. Relancer l'import met à jour les noms au
    lieu de dupliquer ;
  - **modèle pour un nouveau site** à partir d'un /16 : un VLAN et un /24 par usage (postes,
    serveurs, voix, imprimantes, administration, invités isolés, DMZ), à relire avant création.
- **Audit : cohérence du réseau** (issue #344), nouveau domaine « Réseau » de l'audit, à partir de
  l'inventaire et du plan d'adressage : adresse IP portée par plusieurs éléments, réseaux IP qui se
  chevauchent sans être rattachés l'un à l'autre (même plage dans deux entités, partenaire relié
  par VPN), VLAN sans réseau IP, adresses inventoriées hors de tout réseau déclaré. Chaque constat
  renvoie vers les éléments concernés ; rien n'est corrigé automatiquement.

### Fixed

- **Profils** : après « Ajouter », la fiche du profil créé s'ouvre (comme les formulaires natifs)
  au lieu d'un formulaire vide.
- **Import Jira** : si un ticket importé avait été supprimé dans GLPI, réimporter le même fichier
  échouait entièrement (« Une erreur est survenue »). Le ticket est désormais recréé.
- **Profils homonymes** : importer plusieurs fois le même Blueprint créait autant de profils du même
  nom, indiscernables à l'étape 1 de l'assistant. Un nom déjà pris reçoit désormais « (2) », « (3) »…
  et l'import le signale.
- Après l'import d'un Blueprint, et avec le bouton « Ajouter » de la liste des profils, la
  redirection menait à une page inexistante (`configurationprofile.form.php`). Elle mène désormais
  à la fiche du profil.
- Le regroupement des réglages (écran d'application et récapitulatif) affichait certains préfixes
  bruts (« Os », « Dropdown », « Locations »…). Ils ont maintenant un libellé traduit.

### Changed

- **Écrans en Twig** (issue #355, exigence du Marketplace GLPI) : import Jira, fiche profil et export
  sélectif de Blueprint, import de Blueprint. Le HTML écrit en PHP passe de 211 à moins de 100 chaînes.
- La barre de boutons de la page du plugin est rendue en Twig (exigence du Marketplace GLPI) : le
  HTML écrit en PHP passe de 231 à 211 chaînes.

## [1.9.0] - 2026-10-24

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Added

- **Import depuis Jira (CSV)** (issue #345, phase 1), bouton sur la page du plugin : export CSV de Jira
  (en-têtes anglais ou français, colonnes répétées, dates Jira), **aperçu à blanc** avec les
  correspondances de statuts et de types proposées puis modifiables (« Att. retour client » → En
  attente, « Non retenu » → Clos avec la solution « Demande non retenue »…), personnes reconnues par
  e-mail ou par nom, jamais créées. Commentaires repris en suivis, dates d'origine conservées, clé
  Jira gardée comme identifiant externe : réimporter met à jour au lieu de dupliquer et n'ajoute que
  les nouveaux commentaires. Aucune notification pendant l'import. Exige le droit de modifier la
  configuration du plugin et le droit natif de créer des tickets.
- **13 nouveaux formulaires du catalogue de services** (issue #346), tirés de catégories de demandes
  récurrentes en support infrastructure et en application métier : accès à un dossier partagé,
  compte bloqué, restauration de données, périphérique USB, impression d'étiquettes, demande d'un
  partenaire externe, correction de données, extraction ou rapport, demande d'évolution, erreur
  d'interface, nouveau site ou entrepôt, mouvement de stock en masse, modèle d'étiquette. Questions
  typées et conditionnelles, titre de ticket calculé, catégorie et type de ticket fixés.
  - L'accès à un dossier partagé, la correction de données et le mouvement de stock en masse
    demandent une **approbation** : le demandeur désigne la personne qui valide, et le ticket naît
    avec une approbation à son nom.
  - Nouvelles catégories : « Application métier » (Données & Corrections, Extractions & Rapports,
    Évolutions, Interfaces & Traitements, Paramétrage), « Étiquettes & Codes-barres » (Impression) et
    « Périphériques & Supports amovibles » (Sécurité SI), traduites dans les 6 langues.
  - Nouveau gabarit de solution « Demande non retenue » (catégorie Informationnel).

## [1.8.0] - 2026-10-24

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Security

- **Niveaux de service et calendriers créés par l'assistant** : ils exigent désormais les droits
  natifs GLPI correspondants (`slm`, `calendar`), comme les règles et la configuration depuis la
  1.7.1. Un profil disposant seulement du droit délégué de ce plugin créait le SLM « SLA standard »,
  ses SLA/OLA et leurs niveaux d'escalade (vérifié par contre-épreuve sur GLPI 11.0.11). Ajouté à
  la vérification des droits de l'assistant et au test d'accès de bout en bout.

### Added

- **Audit : règles de dictionnaire désactivées ou orphelines** (issue #323). Une règle de
  catégorie de logiciel de l'assistant qui vise une catégorie supprimée (GLPI la désactive alors) est
  signalée en avertissement, une règle de dictionnaire de l'assistant désactivée en information, avec
  un lien vers chaque règle et la marche à suivre (relancer l'assistant). Aucune réactivation
  automatique : une désactivation peut être volontaire. Les règles de GLPI et de l'administrateur ne
  sont pas jugées.
- **Assistant : mise à jour des SLA existants** (issue #322). Relancer l'assistant ne modifie
  toujours pas un SLM ou un SLA existant par défaut ; l'étape SLA affiche désormais les écarts
  (calendrier, délais de prise en charge et de résolution, OLA) et une option explicite « Mettre
  à jour les SLA existants », désactivée par défaut, qui exige le droit de modification des
  niveaux de service.

## [1.7.2] - 2026-10-22

- Publiée dans le catalogue de la marketplace GLPI (`configurationglpiauto.xml`).

### Security

- **Test de contrôle d'accès étendu à toutes les pages** : la matrice de bout en bout couvre
  les 10 pages du plugin avec trois profils. Sans droit sur le plugin, chaque page est refusée.
  Avec les seuls droits du plugin, les pages sont utilisables, l'audit est refusé, l'assistant
  n'écrit aucun objet natif privilégié, un géocodage vers une adresse interne est refusé et un
  blueprint piégé (charges XSS) est neutralisé une fois restauré. Le super-admin garde tout. Test
  XSS de bout en bout : charge piégée dans chaque champ texte libre, restituée échappée. La CI
  échoue si une nouvelle page n'y figure pas, sauf justification (`tests/security/not-covered.txt`).
- **Test de l'import de Blueprint de bout en bout** : import refusé sans droit ; script PHP,
  image ou JSON qui n'est pas un Blueprint refusés sans erreur serveur ; Blueprint piégé (charges
  XSS, champs propres à l'instance, géocodage vers une adresse interne) neutralisé une fois
  restauré.
- **Import de Blueprint** : seul le format Blueprint est conservé. Toute autre donnée du fichier
  (y compris plusieurs Mo sans rapport) était stockée telle quelle dans le profil. Trouvé par le
  nouveau test.

## [1.7.1] - 2026-10-20

### Security

- **Revue de sécurité marketplace, re-vérification sur 1.7.0.** Les
  constats du rapport 1.3.0 restaient corrigés, mais des fonctions ajoutées depuis reproduisaient
  le HIGH n°1 (droit propre au plugin, délégable, suffisant pour une opération privilégiée) :
  - l'assistant exige maintenant le droit natif GLPI correspondant avant de créer des règles
    métier des tickets (SLA/OLA, circuit de validation, `rule_ticket`), des règles d'affectation à
    une entité (`rule_import`, et jamais vers une entité hors du périmètre de l'opérateur), des
    dictionnaires et catégories de logiciels (`rule_dictionnary_*`, `rule_softwarecategories`),
    des contrôles d'unicité (`config`), avant d'affecter un calendrier à une entité (`entity`) et
    avant d'écrire la configuration d'assetsign (`plugin_assetsign_config`) ou de créer un type
    d'actif personnalisé (véhicules, serveurs, bâtiments… : `config`). L'avertissement de
    pré-déploiement liste ces droits ;
  - l'audit de configuration (consultation de toute l'instance, corrections par fusion/purge,
    envoi du rapport par e-mail) exige en plus le droit natif `config` (READ pour consulter,
    UPDATE pour corriger ou régler le rapport).
- Proxy de géocodage : la requête est épinglée sur l'adresse IP vérifiée (protection contre le
  rebinding DNS).
- La vérification de la dernière version sur GitHub ne contacte plus api.github.com que si
  l'action automatique native « checkupdate » de GLPI est activée (désactivée par défaut).
- CI : règles Semgrep propres au projet (`.semgrep/`), bloquantes, qui détectent ces classes de
  défaut (droit global au lieu de droit + entité, `entities_id` venant de la requête, `|raw`,
  builder privilégié non conditionné à un droit natif).
- CI : test de contrôle d'accès de bout en bout sur une instance GLPI vierge (profil détenant
  seulement les droits du plugin : audit refusé, aucune écriture d'objet natif privilégié par
  l'assistant), contrôle d'autorisation obligatoire sur chaque point d'entrée, et
  `dependency-review` sur les PR. C'est ce test qui a révélé la création de types d'actif
  personnalisés sans le droit `config`.

## [1.7.0] - 2026-10-19

### Added

- **Rattacher les machines inventoriées à leur entité** (issue #307), à l'étape 3 de
  l'assistant. Pour chaque entité de l'arborescence, on saisit les plages IP du site
  (192.168.10.0/24…) et/ou le tag configuré dans l'agent GLPI. L'assistant crée les règles natives
  d'affectation d'un élément à une entité (critères « Adresse IP est dans le réseau » et « Tag
  d'inventaire »), placées avant les règles de l'administrateur.
  - Une machine qui ne correspond à rien reste dans l'entité par défaut.
  - Une machine déjà rattachée n'est pas déplacée.
  - Relancer l'assistant complète les règles sans doublon.

  Vérifié par de vrais inventaires sur GLPI 12 : une machine dans la plage IP et une machine avec
  le tag arrivent dans la bonne entité, une machine hors plage reste à la racine.
- **Audit : fusion des logiciels en double** (issue #305). Le contrôle détecte les logiciels de
  même nom, même éditeur et même entité. Sa description sert d'aperçu : fiches en trop et nombre
  d'installations à reporter. « Fusionner » garde la plus ancienne fiche et y reporte versions,
  installations, licences, documents et tickets, puis supprime les doublons.
  - Une même version présente des deux côtés est réunie en une seule.
  - Une machine qui avait les deux garde une seule installation.
  - Aucune installation n'est perdue. GLPI ne déplace pas lui-même les versions et licences d'un
    logiciel supprimé : la fusion le fait avant la suppression.

  Vérifié dans le navigateur sur GLPI 12.
- **Catégories de logiciels automatiques** (issue #304). 13 catégories (Navigateurs, Bureautique,
  Communication et messagerie, Sécurité, Accès distant et VPN, Outils d'administration,
  Développement, Environnements d'exécution, Outils constructeur…) pour les 90 logiciels du
  dictionnaire :
  - **à l'inventaire**, la catégorie arrive avec le nom normalisé : c'est le dictionnaire des
    logiciels qui la donne, GLPI n'appliquant pas ses règles de catégorie à l'inventaire ;
  - **à la création manuelle**, par les règles natives « Catégories de logiciels » ;
  - **pour les logiciels déjà en base**, un nouveau contrôle d'audit propose « Classer ». Il ne
    touche qu'aux logiciels sans catégorie.

  Une catégorie choisie à la main n'est jamais remplacée. Option à l'étape 15 de l'assistant
  (cochée par défaut). Vérifié par un inventaire réel sur GLPI 12 : Kaspersky dans Sécurité,
  WinRAR dans Utilitaires, .NET dans Environnements d'exécution, logiciel maison sans catégorie.
- **Revue de tous les dictionnaires** (issue #315).
  - **Systèmes d'exploitation** : GLPI enregistre le nom complet remonté par l'agent, dans la
    langue du poste. Les éditions Windows françaises sont ramenées à leur nom anglais
    (« Microsoft Windows 11 Professionnel » → « Microsoft Windows 11 Pro », Famille → Home,
    Entreprise → Enterprise, Éducation → Education, LTSC…). Ubuntu, RHEL, Rocky, AlmaLinux,
    CentOS et macOS sont ramenés à leur version majeure : « Ubuntu 22.04.4 LTS » devient
    « Ubuntu 22.04 LTS ».
  - **Architectures** : « 64 bits », « 64-bit », « amd64 » → « x86_64 » ; idem pour x86 et ARM64.
  - **Imprimantes virtuelles** : « Microsoft Print to PDF », XPS, OneNote, Fax, imprimantes PDF et
    imprimantes redirigées par le Bureau à distance ne sont plus importées comme fausses
    imprimantes. Rien n'est supprimé de ce qui existe déjà.
  - **Logiciels** : 90 règles au lieu de 60. S'ajoutent Office en licence perpétuelle (éditions
    françaises → nom anglais, année conservée), les runtimes .NET (une fiche par version majeure
    et par architecture), les antivirus d'entreprise, les outils Dell, HP et Lenovo, et les
    messageries.
  - **Volontairement non couverts** : les modèles (des milliers de références propres à chaque
    parc), les versions d'OS (déjà normalisées par l'agent), les types d'écran, de périphérique et
    de téléphone (non remontés par l'agent).
  - Deux nouvelles options à l'étape 15 de l'assistant, cochées par défaut. Vérifié par deux
    inventaires réels sur GLPI 12 (Windows en français et en anglais) : un seul système, une seule
    architecture, et seules les vraies imprimantes importées.

### Fixed

- **Catégories de logiciels créés à la main** : les règles « Catégorie de logiciel » ne s'appliquaient
  jamais quand la règle native de GLPI « Import category from inventory tool » était active (elle
  correspond à tout logiciel et la collection s'arrête à la première règle). Les règles de l'assistant
  passent désormais avant toute autre règle de catégorie.
- **Catégorie de logiciel supprimée puis recréée** : GLPI désactive les règles qui la visaient. Relancer
  l'assistant réaligne désormais l'action de ces règles sur la nouvelle catégorie et les réactive (une
  règle désactivée volontairement, dont la catégorie existe toujours, reste désactivée).
- **Assistant, étape SMTP** : les champs n'étaient jamais pré-remplis depuis la configuration de GLPI ;
  **profils** : la redirection vers la restauration recevait une racine vide. `$CFG_GLPI` n'était pas
  déclarée globale dans ces deux pages (l'avertissement PHPStan qui le signalait était masqué).
- **Tests d'intégration** : plusieurs tests modifiaient durablement l'instance partagée (purge de
  catégories préexistantes, règles d'entité jamais supprimées, icône de la FAQ « Qualité, QHSE &
  Conformité » retirée). Ils restaurent désormais l'état d'origine.

## [1.6.0] - 2026-10-18

### Fixed

- **Pages du plugin qui renvoyaient vers l'accueil ou perdaient le formulaire**. Derrière le point
  d'entrée unique de GLPI 11 et 12 (`public/index.php`), `$_SERVER['PHP_SELF']` vaut
  « /index.php ». Conséquences :
  - après « Corriger » ou « Enregistrer », la page d'audit renvoyait à l'accueil de GLPI ;
  - les formulaires de l'historique (point de sauvegarde), de l'import de Blueprint et des profils
    de configuration étaient envoyés à `/index.php` et n'étaient jamais traités.

  Les 19 usages (9 pages) visent désormais l'adresse réelle de la page (`FrontUrl`). Vérifié dans
  le navigateur sur GLPI 12, avant et après.

### Added

- **Audit du parc, avec création de tickets** (issue #306). Trois nouveaux contrôles dans le mode
  Audit, inclus dans le rapport périodique par e-mail :
  - **matériel qui ne remonte plus à l'inventaire** depuis X jours (30 par défaut), hors statuts
    « hors parc » (en stock, donné, vendu, détruit, volé / perdu, retour fournisseur) ;
  - **garanties** expirées ou qui expirent dans les X jours, sur du matériel en service ;
  - **matériel incomplet** : sans statut, sans lieu, ou « Attribué » sans utilisateur.

  Le bouton « Créer les tickets » ouvre un ticket par machine qui ne remonte plus, et un ticket
  groupé pour les garanties comme pour le matériel incomplet. Chaque ticket est lié aux matériels
  concernés. Il n'y a pas de doublon tant qu'un ticket du même contrôle reste ouvert, et le
  matériel n'est jamais modifié. Les délais se règlent dans le nouvel encadré « Contrôles du
  parc » de la page d'audit (0 = contrôle désactivé).
- **Dictionnaire des logiciels** (issue #303) : une seule fiche par logiciel malgré les variantes
  de nom remontées par l'agent. Par exemple, « Mozilla Firefox (x64 fr) » et « Mozilla Firefox
  131.0 (x64 en-US) » deviennent tous deux « Mozilla Firefox ». La version reste dans la version
  du logiciel. Le nombre d'installations et le suivi des licences redeviennent justes.
  - 60 règles pour les logiciels courants : navigateurs, bureautique, PDF, compression, visioconférence, accès
    distant et VPN, outils d'administration, agents d'inventaire.
  - Java, Python et Visual C++ gardent la partie qui les distingue (« Java 8 », « Python 3.12 »,
    « … 2015-2022 Redistributable (x64) » / « (x86) »), car plusieurs s'installent côte à côte.
  - Les éditions et modules différents restent séparés : Firefox ESR, Edge WebView2, Edge Update,
    Acrobat et Acrobat Reader, TeamViewer Host, packs d'aide LibreOffice, extension Outlook de
    Zoom.
  - Option à l'étape 15 de l'assistant (cochée par défaut). Vérifié par deux inventaires réels sur
    GLPI 12 : un seul logiciel par nom, présent sur les deux machines.

## [1.5.0] - 2026-10-11

### Changed

- **Compatibilité GLPI 12** : installation, suite d'intégration et chargement des classes vérifiés en
  CI sur GLPI 12.0.0 finale (sortie le 7 octobre 2026) au lieu de la 12.0.0-rc3. La limite connue
  sur les questions « Élément » des formulaires reste présente dans le cœur GLPI 12.0.0 (#284).

### Fixed

- **Assistant : plantage en cas de doublon** (« Manufacturer::getFromDBByCrit() expects to get one
  result, 3 found ») : GLPI autorise des noms en double et MySQL compare sans tenir compte de la
  casse (« LENOVO » de l'inventaire et « Lenovo » saisi à la main). Les 405 recherches « trouver ou
  créer » de l'assistant retiennent désormais la plus ancienne ligne (`Lookup::loadFirst()`) au lieu
  de planter ; vérifié sur GLPI 11 et 12, les 46 étapes passent avec des fabricants en double.
- **GLPI 12** : exporter le Blueprint d'un profil qui n'en contient pas provoquait une erreur 500
  (`Html::displayErrorAndDie()` supprimée en GLPI 12) ; message d'erreur et retour à la page
  précédente à la place. La CI analyse désormais aussi le plugin avec PHPStan contre les sources
  de GLPI 12.
- **README** : prérequis base de données corrigés (GLPI 11 exige MySQL 8.0+ ou MariaDB 10.6+ et ne
  prend pas en charge PostgreSQL, annoncé à tort) ; ajout de l'audit de configuration et de son
  rapport périodique par e-mail à la liste des fonctionnalités.
- **CI** : l'analyse PHPStan de la CI officielle GLPI échouait depuis le 7 octobre 2026 (« Ignored
  error pattern … was not matched ») : une exception devenue inutile avec les versions récentes du
  cœur GLPI 11 est désormais tolérée (`reportUnmatched: false`), sans retirer la protection pour les
  autres versions analysées.

### Added

- **Audit : doublons déjà en base, fusion en un clic** (issue #299). Le contrôle signale :
  - les fabricants et éditeurs en double, même écrits autrement (« Acer », « ACER, Inc. ») ou
    créés avant le dictionnaire (« Hewlett-Packard Development Company, L.P. » à côté de « HP ») ;
  - les modèles, types et systèmes d'exploitation de même nom.

  « Corriger » garde une entrée par groupe : le nom exact de la marque s'il existe, sinon la plus
  ancienne. Les matériels, modèles et logiciels qui utilisaient les doublons sont reportés dessus
  par le « Remplacer par » natif de GLPI, puis les doublons sont supprimés. Les logiciels ne sont
  pas fusionnés (versions et installations à réconcilier), seulement bloqués (#298).
- **Plus de doublons de fabricants, éditeurs, logiciels, modèles, types et systèmes
  d'exploitation** (issue #298) : nouvelle option de l'assistant (étape 15, active par défaut, y
  compris après mise à jour). Créer ou renommer une entrée avec un nom qui existe déjà (aux
  majuscules, accents et espaces près) est refusé, et le message donne le numéro de l'entrée
  existante. Un logiciel est en double s'il a le même nom et le même éditeur dans la même entité
  (ou s'il est récursif dans une entité parente). L'inventaire n'est jamais bloqué. Vérifié par
  des inventaires réels et dans le navigateur sur GLPI 12.
- **Dictionnaires complétés** (issue #297) :
  - le dictionnaire des fabricants couvre 66 marques au lieu de 29 (Intel, AMD, Fujitsu, Lexmark,
    Kyocera, Philips, BenQ, Huawei, TP-Link…), dont les noms que l'agent lit dans l'EDID des écrans
    (« Goldstar Company Ltd » → LG, « Ancor Communications Inc » → ASUS) ;
  - chaque règle reconnaît aussi les noms qui *commencent* par la marque. Une variante inconnue
    (« Hewlett-Packard Development Company, L.P. » des imprimantes réseau, « Lenovo (Beijing)
    Limited ») ne crée plus de fabricant en double. HP et HPE restent bien distincts ;
  - nouveau dictionnaire des types d'ordinateur : les types de châssis remontés par l'agent
    (« Notebook », « Laptop », « Mini Tower », « Rack Mount Chassis »…) sont ramenés aux types créés
    par l'assistant (« Ordinateur portable », « Ordinateur de bureau », « Serveur »…), au lieu de
    créer des types en anglais à côté ;
  - relancer l'assistant complète les règles existantes sans les dupliquer. Vérifié par un
    inventaire réel sur GLPI 12.
- **Audit : statuts recommandés manquants** (issue #293) : une instance configurée avant le
  21/09/2026 n'avait pas le statut « Détruit » demandé par le workflow de destruction d'assetsign.
  Nouveau contrôle, corrigible en un clic : crée les statuts recommandés absents comme l'assistant
  (traductions, icônes, visibilité), puis relie les déclencheurs d'assetsign encore vides, sans
  écraser un réglage existant.
- **Rapport d'audit périodique par e-mail** (#285) : nouvelle action automatique `auditreport`
  (désactivée par défaut, hebdomadaire ou mensuelle) qui envoie la synthèse de l'audit de
  configuration via une notification GLPI native, modèle FR/EN et destinataires modifiables :
  contrôles OK / en alerte / en échec, points à traiter avec leur recommandation, évolution
  depuis le rapport précédent. Destinataires par défaut : l'administrateur GLPI et des adresses
  supplémentaires facultatives ; option « seulement s'il y a un changement ou une anomalie ».
  Réglages et bouton « envoyer maintenant » sur l'écran Audit. Aucun secret dans l'e-mail.
- **Déclencheurs assetsign reliés aux statuts d'éléments** (#283) : si le plugin assetsign-glpi est
  actif, l'étape 8 de l'assistant relie ses déclencheurs « changement d'État » aux statuts créés
  (Attribué → remise, Attente restitution → restitution, Donné → don, Vendu → vente, Détruit →
  destruction, Obsolète → réforme), avec un aperçu avant application. Seul un déclencheur vide est
  rempli : un réglage existant n'est jamais modifié.

## [1.4.0] - 2026-10-04

### Added

- **Compatibilité GLPI 11 et GLPI 12 depuis un seul paquet** (plafond `PLUGIN_CONFIGURATIONGLPIAUTO_MAX_GLPI`
  relevé à `12.99.99`), même approche que les plugins jumeaux assetsign-glpi et grcmanager :
  - `$rightname` (typé en GLPI 12, non typé en GLPI 11 : aucune déclaration unique ne passe sur
    les deux) redéclaré par une classe intermédiaire `Compat\Base\…Base` déclarée selon la
    version installée, la valeur propre à chaque classe passant par une constante `RIGHTNAME`.
    Une classe et non un trait : sur PHP 8.2 à 8.4, un trait ne peut pas
    redéclarer une propriété héritée avec une autre valeur (erreur fatale, ou en PHP 8.2 valeur
    partagée en silence avec la classe de GLPI). Nouveau job CI `php-compat` qui charge chaque
    classe concernée sur le vrai cœur GLPI, sous PHP 8.2 à 8.5 × GLPI 11 et PHP 8.3 à 8.5 × GLPI 12 (aussi ajouté au Quality Gate) ;
  - `QueryExpression` → `Glpi\DBAL\QueryExpression`, `$DB->request('table', …)` → forme tableau
    (supprimés en GLPI 12) ;
  - HTTP sortant (jours fériés, géocodage, vérification de version GitHub) via un adaptateur
    `Compat\Http` : `Glpi\Toolbox\HttpClient` en GLPI 12, client Guzzle de GLPI en GLPI 11 ;
  - base de connaissances : GLPI 12 a supprimé `KnowbaseItemCategory` - chaque branche devient un
    article conteneur sous l'article racine (même forme que la migration 11→12 de GLPI), visible
    de toute l'organisation, icônes via `KnowbaseItemTranslation` ;
  - OLA : GLPI 12 exige un groupe assignable par OLA : rattachés au groupe « Support N1 » ;
  - nouveau job CI « GLPI 12 » (installation, cycle désinstallation/réinstallation, suite
    d'intégration complète), ajouté au Quality Gate.

  Vérifié : 454/454 sur GLPI 11.0.9 ; sur GLPI 12.0.0-rc2, 448/454 + 6 tests marqués
  « incomplets » à cause d'un bug du cœur GLPI 12 (`AssociatedItemsFieldStrategy` lit encore
  `items_id` alors que les questions « Élément » envoient désormais `items_ids` : l'élément choisi
  n'est pas lié au ticket). Ces tests redeviennent stricts d'eux-mêmes dès que GLPI corrige. À
  revérifier sur la 12.0.0 finale.

### Fixed

- **Le texte de recommandation de l'audit continu "Comptes par défaut utilisent encore leur mot de
  passe d'usine" apparaissait dupliqué**, sa propre traduction française collée deux fois en
  français, et une copie complète du texte source français ajoutée à la suite de la vraie
  traduction dans les 5 autres langues (anglais, allemand, espagnol, italien, portugais) -
  découvert lors d'un passage en revue manuel de l'écran d'audit sur une instance peuplée de
  données réalistes (le job CI "Locale Completeness" ne vérifie que la *présence* d'une traduction
  par chaîne, jamais son contenu, donc ce genre de corruption ne peut pas y être détecté). Introduit
  par #271 (analyse continue). Les 6 fichiers `locales/*.po` corrigés, `.mo` régénérés
  (`msgfmt`) ; vérifié en direct après un `cache:clear` (GLPI met les traductions compilées en
  cache indépendamment du fichier `.mo` source) que le texte de recommandation ne contient plus la
  duplication, en français comme en anglais.

- **PHPStan n'analysait jamais le vrai code métier** : `phpstan.neon` limitait volontairement le
  scope à `tests/Unit`, avec un commentaire expliquant que le cœur GLPI n'était pas stubé pour
  l'analyse statique : alors que le plugin jumeau `assetsign-glpi` prouvait déjà le contraire via
  un bootstrap dédié (charge le vrai autoload GLPI, sans connexion DB). Même technique reprise ici
  (`.phpstan-bootstrap.php`) : `src/`, `front/`, `ajax/`, `hook.php`, `setup.php` sont désormais
  réellement scannés (109 fichiers auparavant hors de portée). Sur les 243 signalements initiaux
  (niveau 6), plusieurs révélaient de vrais problèmes, corrigés : une clé de traduction dupliquée
  ('Scanner') dans `Translations.php` qui masquait silencieusement une entrée par l'autre (valeurs
  identiques donc inoffensif ici, mais une vraie duplication accidentelle) ; un vestige de
  copier-coller dans `ProjectTaxonomyBuilder.php` lisant un champ `comment` qui n'a jamais existé
  sur `TASK_TYPES` (toujours vide, sans effet) ; une vérification redondante déjà couverte par un
  retour anticipé dans `VehicleIncidentFormBuilder.php` ; plusieurs annotations de type
  `array<string, ...>` en réalité `array<int, ...>`/`array<int|string, ...>` (les tiers SLA/OLA
  sont indexés par des niveaux de priorité entiers, pas des chaînes : un cast `(string)` trompeur
  mais inoffensif, PHP normalisant de toute façon les clés numériques). Le reste (gardes
  défensives contre des données POST/JSON externes, dette de précision de type `array` sans valeur
  précisée) est documenté explicitement dans `ignoreErrors`, jamais masqué silencieusement.

- **Le job CI "PHPStan Analysis" tournait sans aucun GLPI disponible** : contrairement à
  l'exécution locale (conteneur Docker de dev, où `/var/www/html/glpi/vendor/autoload.php` existe
  réellement), ce job se contentait d'un `actions/checkout` + `composer install` sur un runner
  `ubuntu-latest` nu : les deux chemins vérifiés par `.phpstan-bootstrap.php` étaient donc toujours
  absents, PHPStan tournait sans aucune classe du cœur GLPI chargée, et remontait 1000+ faux
  `class.notFound` (constaté sur la PR #274, alors que le même code donnait 0 erreur en local). Le
  job construit désormais son propre GLPI réel via Docker (MariaDB + image officielle `glpi/glpi`,
  auto-installée) et lance PHPStan à l'intérieur via `docker exec` - même recette déjà éprouvée par
  le plugin jumeau `assetsign-glpi` (`.github/workflows/ci.yml`).

- **Le plugin recommandé « remise-glpi » n'existe plus sous ce nom** : `MarketplaceBuilder` et
  `StateBuilder` citaient encore l'ancien nom du dépôt jumeau (`https://github.com/parime/remise-glpi`),
  renommé `assetsign-glpi` il y a longtemps : GitHub redirige encore l'ancienne URL (301), donc le
  lien ne cassait jamais franchement, ce qui a laissé un nom et une description périmés (ne
  mentionnant ni la signature électronique, ni le passeport numérique, ni le score de santé : les
  fonctionnalités phares actuelles du plugin) passer inaperçus dans l'assistant. Corrigé aux deux
  endroits (nom, URL, description), vérifié contre le vrai dépôt (`gh repo view`) plutôt que contre
  une ancienne citation.

- **Aucun statut ne correspondait à la fonctionnalité « Destruction » d'`assetsign-glpi`** :
  `StateBuilder` recommandait déjà "En stock"/"Attribué"/"Donné"/"Vendu"/"Attente restitution" pour
  interopérer avec les déclenchements automatiques de remise/don/vente/restitution du plugin jumeau,
  mais rien pour son déclenchement Destruction (`Assetsign::TYPE_DESTRUCTION`,
  `Config.destruction_states`) - "Obsolète"/"Défectueux" décrivent un état du matériel, pas
  l'événement de mise au rebut lui-même (même distinction déjà faite entre "Attribué"/"En stock" et
  "Donné"/"Vendu"). Nouveau statut "Détruit" ajouté (14 → 15 statuts), marqué recommandé.

### Changed

- **Le panneau « Marketplace & plugins recommandés » était noyé au milieu de l'étape 14** (Réglages
  généraux), entre une dizaine de cases à cocher sans rapport : peu de chances qu'un administrateur
  le remarque avant de cliquer sur "Terminer". Déplacé en bas de l'étape 19 (Récapitulatif), la
  seule page que chaque administrateur lit réellement avant de valider, pour lui donner une vraie
  visibilité. Le deuxième plugin jumeau, `glpi-iso27001-management` (GRC/ISO 27001), a aussi été
  ajouté à la liste : il ne l'était pas alors que les trois plugins sont conçus comme complémentaires.

### Added

- **Analyse continue (issue #131)** : la première tâche planifiée GLPI (`CronTask`) que ce plugin
  enregistre lui-même (`GeneralSettingsBuilder` n'activait jusqu'ici que des CronTasks *existants*
  de GLPI cœur) - `AuditWatchCron` ré-exécute chaque semaine le registre d'audit existant
  (`AuditService`, #112/#125) et accumule un compteur de *nouveaux* constats critiques dans la
  configuration du plugin. "Surveillance en temps réel" et "alertes proactives" (texte de l'issue)
  pris au sens réalisable pour un plugin de configuration ponctuelle : pas de nouvelle
  infrastructure `NotificationTarget`/`NotificationTemplate` (disproportionnée, jamais nécessaire
  jusqu'ici), mais une bannière sur `front/audit.php` à la prochaine visite d'un administrateur,
  acquittée (remise à zéro) dès qu'elle est vue. Nouvelle case à cocher "Analyse continue de la
  configuration" dans l'étape "Réglages généraux", décochée par défaut à l'installation de la tâche
  (jamais active tant que l'assistant ne l'active pas explicitement). Fermeture sans implémentation
  de deux issues restantes du même lot (#128 "Marketplace communautaire", hors périmètre pour un
  plugin unique ; #130 "Recommandations automatiques", doublon du champ `recommendation` déjà porté
  par chaque constat d'audit) ; #126 "API REST complète" reportée (incompatible en l'état avec le
  principe "jamais écrire silencieusement" au-delà de la lecture).
- **Bonnes pratiques automatiques (issue #125)** : 3 nouvelles vérifications ajoutées au registre
  d'audit existant (`AuditService`, issue #112) plutôt qu'une réimplémentation - "analyse continue
  de la configuration" et "suggestions d'amélioration" (texte de l'issue) sont déjà exactement ce
  que fait ce registre, et "optimisation automatique" y est déjà tranchée au sens strict (jamais
  sans clic explicite). `DefaultCredentialsCheck` (nouveau) détecte si l'un des 4 comptes de
  démonstration standards de GLPI (`glpi`, `tech`, `normal`, `post-only`) utilise encore son mot de
  passe d'usine (`password_verify()` contre le hash réel, jamais de mot de passe lu ou stocké en
  clair) : un vrai risque de sécurité ISO27001 (A.9, comptes par défaut), confirmé en conditions
  réelles sur l'instance de développement partagée. `WeakPasswordPolicyCheck` (nouveau) signale une
  longueur minimale de mot de passe sous les 8 caractères (plancher ANSSI/NIST, pas une valeur
  propre à une organisation) ou l'absence de toute exigence de complexité. `NoTicketCategoriesCheck`
  (nouveau) comble un trou de couverture ITIL (catégorisation des tickets), même structure que les
  vérifications de statuts/calendrier/SLA déjà en place. Les 3 sont, comme toutes les vérifications
  existantes, jamais corrigibles automatiquement : deviner un mot de passe, une politique ou une
  catégorie à la place d'un humain serait pire que le constat lui-même.
- **Guide ITIL complet (issue #124)** : nouveau document `docs/ITIL_GUIDE.md` expliquant, pour
  chaque pratique ITIL 4 (gestion des incidents/demandes, SLA/OLA et escalade N1→N2→N3, gestion
  des changements/problèmes, workflow d'approbation, gestion de la connaissance, enquêtes de
  satisfaction), quelle étape de l'assistant la construit concrètement : l'audit interne déjà
  présent dans `ROADMAP.md` montrait que l'essentiel de ces pratiques est déjà implémenté depuis
  longtemps, il manquait une explication pensée pour un administrateur, pas une réimplémentation.
  Seul vrai manque concret identifié : deux cartes de conformité SLA natives à GLPI
  (`bn_count_tickets_expired_by_tech`/`_group`) n'apparaissent sur aucun tableau de bord par
  défaut. `DashboardBuilder` (nouveau) crée un tableau de bord GLPI natif dédié ("Tableau de bord
  ITIL", case à cocher dans l'étape "Réglages généraux") les mettant en avant, en plus des
  indicateurs déjà présents sur le tableau de bord "Assistance" - jamais recréé sur un second
  passage de l'assistant (`Dashboard::saveItems()` fait un remplacement complet, pas une fusion :
  toute personnalisation d'un administrateur sur ce tableau de bord doit survivre).
- **Configuration SMTP avancée (issue #121)** : nouvelle étape d'assistant (18/19, "Configuration
  SMTP") pour revoir directement les réglages d'envoi de mail natifs de GLPI (serveur, port,
  adresse d'expédition, identifiants, vérification du certificat TLS). `SmtpBuilder` (nouveau)
  écrit **directement** dans `Config::setConfigurationValues('core', ...)` - jamais dans `Config`
  propre à ce plugin ni dans `BlueprintSerializer`/`ConfigHistory` : un mot de passe SMTP qui y
  transiterait fuiterait en clair dans chaque export de Blueprint et chaque entrée d'historique
  automatique. GLPI cœur chiffre déjà `smtp_passwd` via `GLPIKey` (confirmé en lisant `Config::
  setConfigurationValues()`) : cette classe ne réimplémente aucun chiffrement, et le mot de passe
  n'est jamais pré-rempli/renvoyé au navigateur (même convention que l'écran natif GLPI). "Tests de
  connectivité" et "gestion des certificats" (texte de l'issue) sont déjà couverts par GLPI cœur
  (`NotificationMailing::testNotification()`, réglage `smtp_check_certificate`) : un simple lien
  vers l'écran natif remplace toute réimplémentation, GLPI ne teste de toute façon que la
  configuration réellement enregistrée, jamais un formulaire en cours de saisie.
- **Import/Export avancé (issue #117)** : appliquer un Blueprint (`front/profile.form.php`)
  redirige désormais vers l'écran de diff+application sélective déjà construit pour la
  restauration d'historique (#114, `front/history_restore.php`, généralisé aux deux itemtypes) -
  fini l'écrasement complet sans revue ("conflict resolution"). Cet écran affiche aussi un
  nouveau bandeau "Corrections automatiques", listant les valeurs que `Config` ajusterait
  silencieusement de toute façon (branche de catégorie disparue, statut hors liste blanche...) -
  jamais bloquant, juste informatif ("validation automatique"). Exporter un Blueprint propose
  maintenant un écran de sélection par catégorie de réglages avant le téléchargement ("export
  sélectif"), via `BlueprintSerializer::filterConfig()`. La "planification des imports" annoncée
  par l'issue est explicitement hors périmètre v1 (décision utilisateur) : elle romprait la règle
  "jamais d'écriture silencieuse sur `Config`" appliquée à toutes les fonctionnalités de ce
  plugin, aucun `CronTask` n'existant nulle part aujourd'hui.
- **Mode Dry Run amélioré (issue #115)** : l'étape "Récapitulatif" de l'assistant affiche
  désormais un avertissement pré-déploiement sur les droits GLPI natifs manquants (création/
  modification d'entités, règles LDAP, configuration générale) : jusqu'ici, une fonctionnalité
  entière pouvait être silencieusement ignorée à l'étape finale sans que l'opérateur délégué le
  sache. La durée estimée, jusqu'ici un texte statique identique dans tous les cas, devient un
  ordre de grandeur par palier ("quelques secondes" à "plusieurs minutes") calculé à partir du
  nombre réel d'éléments sélectionnés. Aucune nouvelle table ni classe : entièrement porté par
  `front/wizard.php`/`templates/wizard.html.twig`, périmètre volontairement limité à l'écran de
  l'assistant : une vraie visualisation d'impact contre l'état réel de la base (N nouveaux/M déjà
  existants) exigerait de retoucher chacun des ~30 `*Builder`, explicitement hors périmètre.
- **Fonctionnalité de Rollback (issue #114)** : historique automatique des configurations
  (`ConfigHistory`) capturé juste avant chaque écrasement réel de `Config` (fin de l'assistant,
  application d'un Blueprint), plus des points de sauvegarde créés à la demande
  (`front/history.php`, bouton "Créer un point de sauvegarde") : les 20 entrées automatiques les
  plus récentes sont conservées, les points de sauvegarde manuels ne sont jamais purgés. Restaurer
  une entrée (`front/history_restore.php`) affiche d'abord un diff champ par champ contre la
  configuration actuelle, avec une case à cocher par champ pour un rollback sélectif : jamais une
  notion de "module" figée, un simple regroupement visuel par préfixe de nom de champ. Comme pour
  les Blueprints, restaurer ne réécrit jamais silencieusement la configuration : ça pré-remplit
  `Config` puis redirige vers l'assistant pour revue humaine de chaque étape.
  `BlueprintSerializer::import()`/`diff()` étendus pour porter cette sélectivité, entièrement
  rétrocompatibles.
- **Système de Blueprints (issue #113)** : un profil de configuration
  (`front/profile.php`/`profile.form.php`) peut désormais capturer l'état actuel de `Config` comme
  instantané JSON standardisé ("Blueprint"), l'exporter en fichier `.json`, et importer un fichier
  Blueprint (`front/blueprint_import.php`) comme nouveau profil. Appliquer un Blueprint ne réécrit
  jamais silencieusement la configuration : il pré-remplit `Config` puis redirige vers l'assistant
  pour revue humaine, comme le choix d'un profil à l'étape 1. Portabilité par fichier entre
  instances, pas un service de partage en ligne. `src/Blueprint/BlueprintSerializer.php` (pur,
  testable) gère l'aller-retour export/import, avec repli sur les vraies valeurs par défaut pour
  tout champ absent d'un Blueprint exporté par une version plus ancienne du plugin.
- **Mode Audit avancé (issue #112)** : nouvel écran "Lancer l'audit" analysant l'état réel de
  l'instance GLPI (pas seulement ce que ce plugin a lui-même configuré) : 6 vérifications
  (notifications désactivées, entités sans adresse, adresse email d'administration restée au
  défaut d'usine, aucun statut/calendrier/SLA configuré), chacune avec une recommandation claire,
  et une correction en un clic pour la seule vérification dont le bon état n'est pas ambigu
  (notifications). Noyau extensible (`AuditService`/`AuditCheckInterface`,
  `src/Audit/`) : ajouter une future vérification ne demande qu'une nouvelle classe.

### Fixed

- `GeneralSettingsBuilderTest` fusionnait `Config::getDefaults()` (tous les groupes de réglages
  généraux activés par défaut) en ne surchargeant que `inventory_enabled`, faisant écrire à chaque
  exécution de la vraie configuration GLPI cœur (`auto_create_infocoms`, `use_notifications`, 3
  CronTasks natifs, une vraie ligne `ValidationStep`, l'état de la tâche `auditwatch`) que
  `tearDown()` ne remettait jamais à zéro : sauf `enabled_inventory`, seul réglage que ce fichier
  prétend tester. Trouvé en conditions réelles : `auto_create_infocoms` restait activé sur
  l'instance de développement partagée bien après l'exécution de cette suite, ce qui a fait échouer
  la suite de tests d'écriture Infocom d'un plugin jumeau installé sur la même instance. Corrigé en
  forçant explicitement à 0 chaque groupe non concerné.

### Documentation

- Fermeture sans implémentation de l'issue #126 (« API REST complète ») : contredit le principe
  déjà établi « jamais écrire silencieusement sur `Config` » pour tout ce qui dépasserait la
  lecture seule, et aucun consommateur réel identifié pour une API en lecture seule à ce jour.
- Documente dans `ROADMAP.md` un vrai casse-compatibilité GLPI 12 confirmé en lisant le code
  source réel de `12.0.0-rc1` : le cœur type désormais strictement `CommonGLPI::$rightname`
  (`public static string`), ce que 4 classes de ce plugin (`Config`, `ConfigurationProfile`,
  `ConfigHistory`, `FuelType`) redéclarent sans type (motif GLPI 11) : une règle stricte
  d'héritage PHP rend impossible un même fichier compatible avec GLPI 11 et 12 à la fois.
  Confirmé sans solution de compatibilité côté cœur GLPI (issue
  [glpi-project/glpi#25399](https://github.com/glpi-project/glpi/issues/25399)). Aucun changement
  de code pour l'instant, décision délibérée : `MAX_GLPI = 11.99.99` reste tel quel (c'est la
  configuration protectrice correcte tant que GLPI 12 n'est pas stable et que ce plugin n'a pas
  reçu son propre correctif de typage) : chantier dédié (nouvelle branche/version majeure) prévu
  une fois GLPI 12 stable réellement publié.
- Marque "Profils communautaires" (Version 1.2, issue #118) comme fermé dans `ROADMAP.md` :
  même thématique de partage/catalogue communautaire que le Marketplace de configurations (#116,
  déjà fermé), décision du porteur du plugin de ne pas en faire une priorité actuelle : et de
  toute façon pas réalisable comme simple fonctionnalité de plugin ("catalogue de profils
  certifiés" suppose une vraie infrastructure d'hébergement/modération).
- Clarifie dans `ROADMAP.md` que la numérotation de version 1.1 à 2.0 est le schéma spéculatif
  d'origine, sans rapport avec la vraie numérotation SemVer (déjà à la v1.3.2) : même note
  corrective que celle déjà présente sur la section "Version 1.0".
- Marque "Assistant ISO27001 complet" (Version 1.4, issue #123) comme abandonné dans
  `ROADMAP.md` : doublon fonctionnel avec le plugin dédié `glpi-iso27001-management` (GRC
  Manager), qui couvre déjà l'audit de conformité, la génération de documentation et les
  recommandations de sécurité de façon bien plus complète.

## [1.3.2] - 2026-09-12

### Security

- **Contournement d'autorisation : les opérations privilégiées du wizard n'étaient gardées que par
  le droit propre du plugin** (`plugin_configurationglpiauto_config`), un droit explicitement
  délégable à un profil non-super-admin (voir `Profile.php`). Un opérateur délégué pouvait ainsi
  créer une règle `RuleRight` assignant le profil "Super-Admin" à tout utilisateur importé par LDAP
  correspondant à un groupe qu'il possède lui-même (escalade de privilège complète à la prochaine
  synchronisation), créer des entités hors de son propre périmètre, ou modifier la configuration
  cœur de GLPI (palette, réglages généraux, clé d'enregistrement GLPI Network, modèles de
  notification) : sans détenir les droits natifs correspondants (`rule_ldap`, `entity`, `config`).
  `front/wizard.php` vérifie désormais le droit natif GLPI adapté à chaque action avant d'invoquer
  le bâtisseur correspondant (les fonctionnalités concernées sont silencieusement ignorées plutôt
  que de faire échouer tout l'assistant), les entités écrites sont filtrées par
  `Session::haveAccessToEntity()`, et `Config::prepareInput()` refuse désormais d'assigner le profil
  "Super-Admin" via le mapping LDAP à un opérateur qui ne le détient pas lui-même.
- **XSS stocké : `calendar_days`/`calendar_day_hours` contournaient la sanitization et étaient
  émis `|raw` dans un bloc `<script>`.** `Config::prepareInput()` normalisait par nom de *champ de
  formulaire* (`calendar_day`, singulier) alors que `CommonDBTM::update()` écrit par nom de
  *colonne* - une requête nommant directement la colonne (`calendar_days`) atteignait la base non
  sanitizée, puis le template. Même défaut structurel corrigé sur `entity_tree` (jamais un point
  d'injection, mais contournait le plafond de profondeur) et, en profondeur, sur `sla_tiers`/
  `ola_tiers`. Le template utilise désormais les accesseurs sanitizants (`getCalendarDays()`/
  `getCalendarDayHours()`) rendus via `|json_encode`, plus jamais la ligne brute en base.
- **Clé d'enregistrement GLPI Network déchiffrée pour tout détenteur du droit lecture du plugin.**
  `front/wizard.php` ne la pré-remplit désormais que si l'opérateur détient le droit natif
  `config` UPDATE (le même que l'écran natif exige) ; laisser le champ vide au moment de valider ne
  supprime jamais une clé déjà enregistrée.
- **Durcissement SSRF du proxy de géocodage** (`ajax/geocode.php`) : l'hôte de l'endpoint configuré
  est désormais résolu et rejeté s'il pointe vers une adresse privée/loopback/link-local, et les
  redirections HTTP ne sont plus suivies : empêchait un détenteur du seul droit UPDATE du plugin de
  transformer ce proxy en SSRF semi-aveugle vers le réseau interne du serveur.
- Le DDL brut d'installation (`src/Install/Installer.php`) n'utilise plus `die($DB->error())` - une
  erreur de création de table est désormais journalisée et l'installation échoue proprement.
- `Installer::uninstall()` supprime désormais le thème personnalisé (`cga_custom.scss`) et
  réinitialise `core.palette` s'il était encore la palette active : auparavant seul un nouveau run
  du wizard avec la palette décochée faisait ce ménage, jamais une désinstallation directe.
- L'appel GitHub de vérification de version (`Config::getLatestGithubVersion()`) porte désormais un
  timeout total (`CURLOPT_TIMEOUT`), pas seulement un timeout de connexion : un hôte acceptant la
  connexion sans jamais répondre ne bloque plus indéfiniment le rendu de la page de l'assistant.
- **`FuelType::$rightname` pointait vers le droit natif GLPI `'config'`**, dont
  `\Config::getRights()` retire CREATE/DELETE/PURGE - "Ajouter"/"Purger" sur cet écran étaient donc
  impossibles pour tout le monde, super-admin inclus. Corrigé vers le droit propre du plugin
  (`Profile::RIGHT_CONFIG`), l'exact motif pour lequel ce droit dédié existe déjà.
- Suppression de `BrandingBuilder::applyMailingSignatures()`, code mort sans appelant ni test
  depuis son introduction.

### Added

- Tests de régression pour chacun des correctifs de sécurité ci-dessus : contournement de
  `prepareInput()` par nom de colonne (`calendar_days`/`calendar_day_hours`/`entity_tree`/
  `sla_tiers`/`ola_tiers`), restriction du profil "Super-Admin" dans le mapping LDAP (via un vrai
  utilisateur non-super-admin impersonné le temps du test), et le droit natif de `FuelType`
  (`can(CREATE)`/`can(PURGE)` exercés réellement, pas seulement lus). `calendar_begin`/
  `calendar_end` sont désormais aussi normalisés par `sanitizeTimeString()`, comme les champs
  `calendar_lunch_begin`/`_end` l'étaient déjà.
- Tests d'intégration réels pour `Config` et `Install\Installer` - les deux dernières classes du
  plugin sans aucune couverture, complétant la campagne "aucune classe sans test". `Config` couvre
  `prepareInputForAdd()`/`prepareInputForUpdate()` (toute la sanitization d'entrée : arbre d'entités
  avec profondeur plafonnée et réglages par client, tiers SLA/OLA, palette, endpoint de géocodage,
  droits LDAP...) appelés directement sur une instance fraîche plutôt que via un vrai `add()`/
  `update()` - ce sont des fonctions pures sans accès DB, donc sans aucun risque d'écrire sur la
  vraie ligne singleton (id=1) de cette instance. `Install\Installer::install()` est ré-exécuté pour
  de vrai sur cette instance déjà installée (chaque `CREATE TABLE` est gardé par `tableExists()`,
  chaque migration par `addField()`/`dropField()`, tous idempotents) ; `uninstall()` n'est
  volontairement pas testé ici (vrai `DROP TABLE` sur les tables réelles dont dépend le reste de
  cette suite) : ce chemin est déjà exercé pour de vrai à chaque run CI par le job dédié qui
  installe/active/désactive/désinstalle dans un conteneur jetable et vérifie l'absence de résidus.
- Tests d'intégration réels pour `LocationBuilder`, `CountryHolidayBuilder`, `FuelType`,
  `ConfigurationProfile` et `Profile` - aucune de ces 5 classes n'avait de test dédié.
  `LocationBuilder` couvre la règle "pas de données, pas de Location" à toute profondeur de
  l'arborescence, le rattachement au plus proche ancêtre ayant une Location, et les sous-lieux
  purement manuels imbriqués. `CountryHolidayBuilder` reste volontairement limité aux chemins
  vérifiables sans réseau (même raisonnement déjà documenté dans `RSSFeedBuilderTest` pour cette
  classe) : désactivé, chemin vide, pays non reconnu : jamais le vrai appel Nager.Date, pour ne pas
  faire dépendre la CI de la disponibilité d'un service tiers. `Profile::uninstall()` est exercé
  puis immédiatement restauré via `install()` dans un bloc try/finally, pour ne pas laisser les
  droits Super-Admin réels de cette instance cassés en cas d'échec d'assertion en cours de route.

### Fixed

- **`EntityBuilderTest::testBuildIsIdempotentAndReturnsTheSameEntityIds` comptait les entités
  "Atelier" par nom seul, sans les scoper à leur parent** - révélé en ajoutant `LocationBuilderTest`
  (qui crée sa propre entité "Atelier" sous un parent différent) : les deux arborescences de test
  sont parfaitement valides indépendamment (des entités de même nom sous des parents différents ne
  sont pas des doublons), mais l'assertion, elle, ne distinguait pas les deux. Corrigé en scopant le
  comptage à l'entité "Site Sud" précise créée par ce test : bug de test, pas de comportement réel
  du plugin.

- Tests d'intégration réels pour `SlaBuilder` et `MarketplaceBuilder` - aucune des deux classes
  n'avait de test dédié. `SlaBuilder` est la classe la plus complexe du plugin (SLM, SLA/OLA par
  priorité, escalade N1→N2→N3) : couvre `build()`/`buildFromOverride()`, `assignToEntities()`/
  `assignMap()` (règles `RuleTicket` avec leurs critères/actions réels), et les 3 niveaux
  d'escalade (relève de priorité, réassignation de groupe avant échéance, réassignation à
  l'échéance). Les assertions sur les valeurs d'heures passent par `buildFromOverride()` avec un
  nom de client unique par test plutôt que par le nom fixe `build()` - l'instance de dev partagée a
  déjà un vrai SLM "SLA standard" issu d'exécutions réelles antérieures, jamais mis à jour sur les
  clés déjà résolues (`getOrCreateLevelAgreement()` ne réécrit jamais les heures d'un SLA déjà
  existant), donc y asserter des heures précises aurait testé de la donnée réelle laissée par un
  humain, pas ce test.
- Tests d'intégration réels pour `ProjectTaskTemplateBuilder`, `ProjectTemplateBuilder`,
  `EntityBuilder` et `EntityAddressBuilder` - aucune de ces 4 classes n'avait de test dédié.
  `EntityAddressBuilder` est testé avec une véritable arborescence d'entités créée au préalable via
  `EntityBuilder` (résolution indépendante par chemin, comme documenté dans la classe).
- Regression guard sur `TaskTemplateBuilder` pour la même correction (voir section Fixed).

### Fixed

- **`ProjectTaskTemplateBuilder`/`ProjectTemplateBuilder`/`TaskTemplateBuilder` laissaient
  définitivement une référence à `0` (`projecttasktypes_id`/`projecttypes_id`/`taskcategories_id`)
  quand l'étape correspondante (`ProjectTaxonomyBuilder`/`TaskCategoryBuilder`) n'avait pas encore
  été exécutée au moment de la création** - trouvé en écrivant les tests ci-dessus : 3 gabarits de
  tâches de projet, 2 projets modèles (et leurs 9 tâches), tous bloqués à `0` sur l'instance de test
  de ce projet. Cause : `getOrCreateTemplate()`/`getOrCreateTask()` retrouvent la ligne existante par
  nom et la retournent telle quelle, sans jamais revérifier sa clé étrangère une fois la
  dépendance disponible. Corrigé en mettant à jour la clé étrangère à chaque exécution si elle est
  encore à `0` et qu'une résolution valide existe désormais ; les lignes déjà en défaut sur cette
  instance ont été corrigées par le simple fait de relancer les constructeurs concernés.

### Added

- Tests d'intégration réels pour `DocumentManagementBuilder`, `FollowupLibraryBuilder`,
  `ManufacturerDictionaryBuilder` et `PlanningEventBuilder` - aucune de ces 4 classes n'avait de test
  dédié. `ManufacturerDictionaryBuilder` vérifie les 29 règles de dictionnaire fabricant avec leurs
  vrais critères (correspondance exacte, pas sous-chaîne) et action `assign`, idempotence comprise
  (`addMissingCriteria()` n'ajoute jamais de doublon). `PlanningEventBuilder` vérifie la distinction
  réelle documentée dans la classe (seul le gabarit "Astreinte" utilise `background=1`, le rendu
  "bloc occupé" propre à la couverture d'astreinte).
- Tests d'intégration réels pour `StateBuilder` : sélection individuelle d'un seul état (isolée des
  13 autres, sélectionnés par défaut et déjà exercés comme dépendance de configuration ailleurs),
  configuration exacte de visibilité (`DropdownVisibility`) pour les 9 types d'actifs concernés,
  idempotence, et regression guard sur `Translations::applyIcon()`.

### Fixed

- **`VehicleAssetBuilder`/`BuildingAssetBuilder`/`ServerAssetBuilder`/`PhysicalSecurityAssetBuilder`/
  `FireSafetyAssetBuilder` laissaient des milliers de lignes en trop dans `glpi_dropdownvisibilities`
  à chaque ré-exécution de l'assistant**, trouvé en auditant la base de test de ce projet (6552
  doublons sur 6678 lignes au total). Cause : ces 5 classes appellent
  `AssetDefinition::update()` sans condition à chaque exécution pour synchroniser
  `helpdesk_item_type` (correctif documenté dans leur propre docblock) : or GLPI core resynchronise
  alors `DropdownVisibility` pour chaque dropdown existant (`State` entre autres) contre le type
  d'actif personnalisé, sans vérifier les doublons. Corrigé en sautant l'appel `update()` dès que
  tous les profils sont déjà synchronisés : un second passage de l'assistant ne modifie plus du
  tout cette table. Correctif rétroactif sur le principe (n'efface rien d'existant), et les 6524
  lignes en trop déjà présentes sur cette instance ont été nettoyées.

### Added

- Tests d'intégration réels (vraie soumission via `AnswersHandler`) pour
  `TeamCollaborationSpaceFormBuilder`, `UserAccountCreationFormBuilder`,
  `UserAccountDeactivationFormBuilder` et `WebsiteUpdateFormBuilder` - les 4 derniers des 33
  formulaires de la vague de généralisation du catalogue (issue #207), qui ont désormais tous un
  test dédié.
- Test d'intégration réel pour `HelpdeskFormBuilder` - seule classe `*FormBuilder` du plugin qui ne
  crée pas de formulaire mais modifie les 2 formulaires natifs "Report an issue"/"Request a service"
  de GLPI 11 pour y masquer Urgency/Observers/Location. Vérifie directement le mécanisme réel
  documenté dans la classe (`VisibilityStrategy::VISIBLE_IF` + liste de conditions vide, la seule
  façon d'obtenir un masquage permanent : il n'existe pas de stratégie "toujours masqué" native).
  `setUp()`/`tearDown()` capturent et restaurent l'état d'origine de chaque question ciblée pour ne
  laisser aucune trace sur l'instance de dev partagée.
- Tests d'intégration réels (vraie soumission via `AnswersHandler`) pour
  `PreventiveMaintenanceFormBuilder`, `CurativeMaintenanceFormBuilder`, `InstrumentCalibrationFormBuilder`
  et `RelocationArchivingFormBuilder` - 4 autres des 33 formulaires de la vague de généralisation du
  catalogue (issue #207).
- Tests d'intégration réels (vraie soumission via `AnswersHandler`) pour `AuditRequestFormBuilder`,
  `ContractReviewFormBuilder`, `DeliveryTrackingFormBuilder` et `MailPrintingFormBuilder` - 4 autres
  des 33 formulaires de la vague de généralisation du catalogue (issue #207).
  `MailPrintingFormBuilder` couvre le même mécanisme de champ conditionnel que
  `VpnAccessFormBuilder`/`WifiAccessFormBuilder` (destinataire/adresse visible uniquement pour
  "Envoi de courrier", jamais pour "Reprographie").
- Tests d'intégration réels (vraie soumission via `AnswersHandler`) pour `WorkplaceSafetyFormBuilder`,
  `SocialMediaPostFormBuilder`, `StaffMovementFormBuilder` et `InvoicePaymentFormBuilder` - 4 autres
  des 33 formulaires de la vague de généralisation du catalogue (issue #207).
  `StaffMovementFormBuilder` couvre le seul formulaire du catalogue utilisant
  `LogicOperator::OR` (le champ "Poste concerné" doit être visible pour une Arrivée *ou* une
  Mutation, mais pas pour un Départ) : mécanisme jamais testé jusqu'ici. `InvoicePaymentFormBuilder`
  vérifie qu'une soumission sans la pièce jointe optionnelle reste valide.
- Tests d'intégration réels (vraie soumission via `AnswersHandler`) pour `BreakRoomFormBuilder`,
  `EventSupportFormBuilder`, `RecyclingRequestFormBuilder` et `SupplyOrderFormBuilder` - 4 autres
  des 33 formulaires de la vague de généralisation du catalogue (issue #207).
  `EventSupportFormBuilder` couvre en particulier une question `QuestionTypeCheckbox`
  (multi-sélection) : plusieurs types de support choisis à la fois, jamais testé jusqu'ici.
- Tests d'intégration réels (vraie soumission via `AnswersHandler`) pour `VpnAccessFormBuilder`,
  `SoftwareLicenseFormBuilder`, `FurnitureRequestFormBuilder` et `MailboxRequestFormBuilder` - 4
  autres des 33 formulaires de la vague de généralisation du catalogue (issue #207).
  `VpnAccessFormBuilder` couvre le même mécanisme de champ conditionnel que `WifiAccessFormBuilder`
  (date de fin d'accès optionnelle pour un accès permanent, prise en compte pour un accès
  temporaire).
- Tests d'intégration réels (vraie soumission via `AnswersHandler`) pour `CleanlinessRequestFormBuilder`,
  `HeatingClimateFormBuilder`, `ElectricalInterventionFormBuilder` et `WaterLeakFormBuilder` - 4
  autres des 33 formulaires de la vague de généralisation du catalogue (issue #207), tous du même
  patron "localisation + nature du problème" (Bâtiment & Moyens Généraux).
- Tests d'intégration réels (vraie soumission via `AnswersHandler`) pour `AccessBadgeFormBuilder`,
  `OfficeSuppliesFormBuilder`, `WifiAccessFormBuilder` et `SoftwareInstallFormBuilder` - 4 des 33
  formulaires de la vague de généralisation du catalogue (issue #207) qui n'avaient encore aucun
  test. `WifiAccessFormBuilder` couvre en particulier le champ conditionnel "Date de fin d'accès"
  (`VisibilityStrategy::VISIBLE_IF`) : réellement optionnel quand masqué (accès permanent),
  réellement pris en compte quand visible (accès temporaire).
- Tests d'intégration réels pour `ServerAssetBuilder`, `SatisfactionSurveyBuilder`,
  `PaletteBuilder` et `NotificationBrandingBuilder`. `ServerAssetBuilder` suit le même patron que
  `VehicleAssetBuilder`/`BuildingAssetBuilder` (forme de la définition, regression guard
  `helpdesk_item_type`). `SatisfactionSurveyBuilder` : mêmes deux portes que
  `TagBuilder`/`VipBuilder` (config + plugin tiers actif), le chemin de création restant hors
  portée sans le plugin "satisfaction" installé. `PaletteBuilder` : fichier de thème réel écrit
  sous `GLPI_THEMES_DIR` et bascule de `core.palette`, avec regression guard sur la désactivation
  qui doit réellement réinitialiser l'instance (bug documenté dans la classe, trouvé 2026-08-20).
  `NotificationBrandingBuilder` : les 23 événements natifs `Ticket` sont réellement réassignés à
  des gabarits dédiés, idempotence via marqueur HTML vérifiée (y compris la reprise après édition
  manuelle d'un admin) - `setUp()`/`tearDown()` capturent et restaurent l'état d'origine de chaque
  événement pour ne laisser aucune trace sur l'instance de dev partagée.

### Fixed

- **Les questions de type "objet lié" (véhicule, salle de réunion, équipement de sécurité...) ne
  liaient en réalité jamais l'objet choisi au ticket créé**, sans aucune erreur nulle part : trouvé en
  écrivant `MeetingRoomFormBuilderTest`, un test qui vérifie le vrai lien `Item_Ticket` créé plutôt
  que de se contenter d'un formulaire qui s'enregistre sans erreur. Cause : GLPI restreint, par profil
  (`glpi_profiles.helpdesk_item_type`), la liste des types d'objets qu'on peut associer à un ticket -
  un réglage que l'interface d'administration de GLPI fait cocher à la création manuelle d'un type
  d'actif personnalisé, mais que ce plugin, en créant ses actifs (Véhicule, Local, Sécurité physique...)
  par programmation, ne renseignait jamais. Chaque profil se retrouvait donc avec une liste vide pour
  ces actifs, y compris "Self-Service" - le profil des demandeurs eux-mêmes, premiers concernés par
  ces formulaires de catalogue. Corrigé dans chacun des 5 générateurs d'actifs personnalisés
  (`VehicleAssetBuilder`, `BuildingAssetBuilder`, `PhysicalSecurityAssetBuilder`,
  `FireSafetyAssetBuilder`, `ServerAssetBuilder`) : le nouvel actif est désormais automatiquement
  rendu associable pour tous les profils existants. Correctif rétroactif (s'applique aussi aux actifs
  déjà créés par une version antérieure du plugin, sans réinstallation).

### Added

- Tests d'intégration réels pour `ServiceCatalogBuilder` et `CategoryBuilder` (aucun des deux
  n'avait de test dédié) : activation/désactivation, sélection de branches, `is_helpdeskvisible`
  réservé aux branches racine, idempotence, routage réel d'un ticket soumis vers l'`ITILCategory`
  mappée, et un regression guard sur `Translations::applyIcon()`.
- Tests d'intégration réels pour `VehicleAssetBuilder` et `BuildingAssetBuilder` (les seules classes
  du plugin qui créent un vrai type d'actif GLPI 11 natif) : forme réelle de la définition créée
  (capacités, droits par défaut), champs personnalisés attendus, seed des types natifs sans
  duplication, et un regression guard sur `helpdesk_item_type`.
- Tests d'intégration réels pour `SupportTierBuilder`, `UserCategoryBuilder`, `WaitReasonBuilder`,
  `TagBuilder` et `VipBuilder` : forme réelle des groupes/catégories/gabarits créés, idempotence,
  regression guard sur `Translations::applyIcon()`, et pour `WaitReasonBuilder` la distinction réelle
  entre automatisation complète et manuelle vérifiée directement en base.
- Tests d'intégration réels pour `ManufacturerBuilder`, `KnowbaseCategoryBuilder` et
  `FieldUnicityBuilder` : forme réelle des fabricants/catégories créés, filtrage par branche
  vérifié pour la base de connaissances, et pour `FieldUnicityBuilder` la configuration exacte qui
  bloque réellement un doublon de numéro de série.
- Tests d'intégration réels pour `TaskCategoryBuilder`, `LineOperatorBuilder` et `RSSFeedBuilder` :
  forme réelle des catégories créées, et pour `LineOperatorBuilder` un regression guard direct sur le
  `mcc`/`mnc` exact de chaque opérateur (bug documenté dans la classe : les omettre créait
  silencieusement un seul opérateur sur quatre, sans erreur visible).
- Tests d'intégration réels pour `TaskTemplateBuilder`, `TicketTemplateBuilder`,
  `ValidationTemplateBuilder` et `ChangeProblemTemplateBuilder` : la scission simplifié/complet de
  `TicketTemplateBuilder` vérifiée directement via `TicketTemplate::getAllowedFields(true)`, et
  l'asymétrie réelle de `ChangeProblemTemplateBuilder` (`impact` obligatoire sur Change uniquement)
  vérifiée en base plutôt que sur le seul nombre de gabarits créés.
- Test de non-régression (`VehicleIncidentFormBuilderTest`) pour le bug d'urgence corrigé en 1.3.1 :
  simule une vraie soumission de formulaire (le même chemin que `SubmitAnswerController`, pas juste
  une inspection de la config de destination) et vérifie l'urgence réellement enregistrée sur le
  ticket créé : exactement ce qui avait permis de détecter le bug initial. Étendu pour vérifier aussi
  le lien réel véhicule/ticket (voir le correctif ci-dessus).
- Tests de non-régression pour le correctif ci-dessus, sur les autres formulaires du catalogue qui
  lient un actif personnalisé à un ticket : `MeetingRoomFormBuilderTest` (salle de réunion),
  `FuelCardFormBuilderTest` et `VehicleMaintenanceFormBuilderTest` (véhicule), et
  `VideoSurveillanceFormBuilderTest`/`DoorLockBadgeFormBuilderTest` (équipement de sécurité physique,
  question optionnelle à double condition : branche(s) + bascule dédiée).
- Tests de non-régression (vraie soumission, avec une session temporairement basculée sur un vrai
  utilisateur créé pour l'occasion : pas seulement le compte superadmin du bootstrap) pour le
  mécanisme `ObserverField`(`FORM_FILLER_SUPERVISOR`, ajoute automatiquement le supérieur hiérarchique
  du demandeur comme observateur) : `LeaveRequestFormBuilderTest`, `AbroadMissionFormBuilderTest`,
  `RemoteWorkFormBuilderTest`, `TrainingRequestFormBuilderTest`.
- Tests de non-régression pour les formulaires utilisant `QuestionTypeUserDevice` (pointe vers un
  vrai appareil GLPI natif déjà affecté au demandeur, pas un actif personnalisé de ce plugin) +
  `AssociatedItemsField` : `SoftwareBugFormBuilderTest`, `LaptopRequestFormBuilderTest`,
  `ProfessionalPhoneFormBuilderTest`, `NewScreenFormBuilderTest`. Documentent au passage un piège de
  format d'entrée découvert en les écrivant : la réponse brute attendue pour ce type de question est
  une chaîne `"<Itemtype>_<id>"`, pas le tableau `{itemtype, items_id}` qu'attend `QuestionTypeItem`
  - les deux se ressemblent mais ne partagent pas le même format côté soumission.
- Tests de non-régression (vraie soumission, vraies assertions) pour les 3 derniers formulaires du
  catalogue restant à couvrir depuis la vague v1.3.0 : `ItemReturnFormBuilderTest`,
  `NonConformityFormBuilderTest` (`RequestTypeField` + titre calculé, ces deux formulaires n'ayant pas
  d'actif à associer) et `PasswordResetFormBuilderTest` (`QuestionTypeItem` pointant vers un `User`
  natif). Les 17 formulaires approfondis en v1.3.0 ont désormais chacun un test de ce type.
- Corrige au passage un bug de test-isolation préexistant (`FireSafetyAssetBuilderTest`/
  `PhysicalSecurityAssetBuilderTest` vidaient le cache de définitions d'assets sans jamais le
  recharger) et un second, plus profond (le cache process-wide de GLPI pour les règles métier,
  `SingletonRuleList`, ne se rechargeait jamais après l'ajout d'une nouvelle règle en cours de suite
  de tests : corrigé en activant `TU_USER`, le contournement que GLPI documente lui-même pour ce cas
  précis dans ses propres tests).

## [1.3.1] - 2026-09-05

### Fixed

- **"Déclarer un sinistre ou un dommage véhicule" : la question "Le véhicule est-il immobilisé ?"
  ne pilotait pas réellement l'urgence du ticket**, malgré une configuration `UrgencyFieldStrategy::SPECIFIC_ANSWER`
  qui semblait correcte à la lecture du code. Confirmé en soumettant réellement le formulaire et en
  inspectant la colonne `urgency` du ticket créé (retombait systématiquement sur la valeur par
  défaut, 3, quelle que soit la réponse) : un `QuestionTypeRadio` stocke sa réponse brute sous forme
  de tableau (`["4"]`), même pour un choix unique - `UrgencyFieldStrategy::getUrgencyFromSpecificAnswer()`
  exige `is_numeric($answer)`, qui échoue silencieusement sur un tableau, sans aucune erreur ni
  échec de soumission. Remplacé par une vraie question `QuestionTypeUrgency` (dont le format de
  réponse brute est un scalaire, compatible), pilotée via `UrgencyFieldStrategy::LAST_VALID_ANSWER`
  (le mécanisme réellement prévu par GLPI pour ce cas). Le libellé de la question reste centré sur
  l'état objectif du véhicule ("Dans quelle mesure le véhicule est-il immobilisé ou inutilisable ?"),
  pas sur un ressenti personnel d'urgence: l'intention initiale (éviter l'auto-évaluation
  subjective, anti-pattern déjà documenté dans `HelpdeskFormBuilder`) reste respectée, seul le
  mécanisme technique était cassé. Revérifié de bout en bout : un ticket réellement soumis avec
  "Très haute" porte maintenant `urgency = 5`.

## [1.3.0] - 2026-09-05

### Added

- Formulaires de catalogue de services « vraiment poussés » : deuxième passe d'approfondissement sur
  17 des services déjà « intelligents » (issues #207/#208, généralisation v1.2.0), sur demande
  explicite du mainteneur qui a jugé le premier niveau (types de question basiques uniquement)
  insuffisant. Exploite cette fois les types de question GLPI 11 réellement avancés, chacun vérifié
  directement dans le code source GLPI 11 avant implémentation (jamais deviné) :
  - `QuestionTypeUserDevice` (matériel réellement affecté au demandeur, `CommonItilObject_Item::
    getMyDevices()`) sur `SoftwareBugFormBuilder`, `LaptopRequestFormBuilder`,
    `ProfessionalPhoneFormBuilder`, `NewScreenFormBuilder` - remplace ou complète un champ texte libre
    par un vrai poste/appareil GLPI, rattaché au ticket comme élément lié réel via
    `AssociatedItemsField`.
  - `QuestionTypeItem` pointant vers les actifs personnalisés déjà créés par ce même plugin
    (`VehicleAssetBuilder` → « Vehicule », `BuildingAssetBuilder` → « Local », réservable,
    `PhysicalSecurityAssetBuilder` → « SecuritePhysique ») : `VehicleIncidentFormBuilder`,
    `VehicleMaintenanceFormBuilder`, `FuelCardFormBuilder` (véhicule réel au lieu d'une immatriculation
    tapée à la main), `MeetingRoomFormBuilder` (salle réelle et réservable au lieu d'un nom de salle),
    `VideoSurveillanceFormBuilder`/`DoorLockBadgeFormBuilder` (équipement de sécurité réel, en
    complément optionnel, avec repli si le catalogue d'actifs correspondant n'existe pas). Également
    `QuestionTypeItem` vers l'itemtype natif `User` sur `PasswordResetFormBuilder` (vrai compte GLPI
    au lieu d'un identifiant tapé à la main).
  - `QuestionTypeFile` (pièce jointe attachée automatiquement au ticket,
    `AbstractCommonITILFormDestination::setFilesInput()`, aucune configuration de destination requise)
    sur `SoftwareBugFormBuilder`, `ItemReturnFormBuilder`, `NonConformityFormBuilder`.
  - `ObserverField` piloté par `ITILActorFieldStrategy::FORM_FILLER_SUPERVISOR` (aucune question
    posée : lit directement `users_id_supervisor`, même colonne native que la règle d'approbation
    déjà utilisée par `ValidationRoutingBuilder`) sur `AbroadMissionFormBuilder`,
    `RemoteWorkFormBuilder`, `LeaveRequestFormBuilder`, `TrainingRequestFormBuilder` - le supérieur
    hiérarchique du demandeur est notifié automatiquement, sans lui demander qui il est.
  - `RequestTypeField` (Incident/Demande) épinglé explicitement par service concerné (aucune question
    posée), pour un typage de ticket cohérent plutôt que le défaut GLPI implicite.
  - `QuestionTypeUrgency` délibérément **non utilisé** nulle part : l'auto-évaluation de l'urgence par
    le demandeur est un anti-pattern ITSM documenté que ce plugin évite déjà explicitement ailleurs
    (`HelpdeskFormBuilder` masque la question native « Urgency » des formulaires natifs GLPI pour
    cette exacte raison ; `WaterLeakFormBuilder` tire la même conclusion indépendamment dans son
    propre docblock) : l'ajouter aurait directement contredit un choix de conception déjà établi et
    documenté dans ce même plugin.
  - Les ~31 autres services restent inchangés : soit sans itemtype GLPI fiable à référencer
    (fournitures, mobilier, équipement industriel/technique non modélisé comme actif dans ce plugin),
    soit déjà bien servis par leur structure existante (branchement conditionnel, radio objectif).
  - 9 nouveaux libellés de champ traduits dans les 6 langues du plugin, `.mo` recompilés, vérifié avec
    le même mécanisme que le job CI « Locale Completeness ».

## [1.2.0] - 2026-09-05

### Added

- Généralisation des formulaires de catalogue de services « intelligents » à l'ensemble du
  catalogue (suite des issues #207/#208, sur demande explicite du mainteneur qui a jugé la première
  vague de 6 services trop conservatrice) : 42 services supplémentaires de `ServiceCatalogBuilder`
  passent du simple couple Titre/Description à des questions structurées ciblées (listes
  déroulantes/cases à cocher/dates/nombres/pièces jointes selon le service), de la logique
  conditionnelle là où elle apporte une vraie valeur (`Demande d'accès Wifi`, `Demande d'un
  ordinateur portable`, `Demande de téléphone professionnel`, `Déclarer un sinistre ou un dommage
  véhicule`, `Demande de télétravail ou d'aménagement du temps de travail`, `Envoi de courrier ou
  demande de reprographie`) et, pour la totalité des 42, un titre de ticket calculé automatiquement
  via le système natif de balises de formulaire de GLPI 11 (`Glpi\Form\Tag\AnswerTagProvider` /
  `FormTagProvider`), jamais de `<span>` HTML écrit à la main. Chaque service a son propre
  constructeur dédié dans `src/`, même mécanisme que les 6 builders existants
  (`Glpi\Form\Question` `visibility_strategy`/`conditions` pour le conditionnel), et un champ texte
  libre optionnel « Précisions complémentaires » systématique en fin de formulaire comme filet de
  sécurité. Sur les ~50 services du catalogue, seuls 2 restent volontairement inchangés : « Demande
  administrative RH » (catch-all RH intentionnel aux côtés de 4 autres services RH déjà bien
  définis) et « Signaler un incident ou une urgence sécurité » (rapport d'urgence où minimiser la
  friction de soumission prime sur la structuration). Raisonnement complet par service dans le
  docblock de `ServiceCatalogBuilder`. 65 nouveaux libellés de champs traduits dans les 6 langues du
  plugin (dont le pt_BR ajouté entre-temps par #216), vérifié avec le même mécanisme que le job CI
  « Locale Completeness ».

## [1.1.1] - 2026-09-05

### Fixed

- `locales/pt_BR.mo` manquant : v1.1.0 livrait `locales/pt_BR.po` mais pas son binaire compilé, alors
  que `Plugin::loadLang()` (GLPI core, `src/Plugin.php`) ne lit jamais le `.po` directement : il
  vérifie l'existence d'un fichier `.mo` précompilé pour la langue de session
  (`$CFG_GLPI["languages"][$lang][1]`) et, à défaut, retombe silencieusement sur `en_GB.mo` puis sur
  le `msgid` brut (français, langue source de ce plugin), sans aucune erreur. Résultat en v1.1.0 :
  une session `pt_BR` voyait le cœur de GLPI correctement en portugais (son propre `.mo` est fourni
  par GLPI) mais l'intégralité de l'interface du plugin (assistant, page de configuration) restait en
  français : trouvé en testant réellement l'assistant avec un compte `pt_BR` sur l'instance partagée,
  pas seulement en relisant le code. `.mo` compilé via `msgfmt` (comme `de_DE.mo`/`en_GB.mo`/
  `es_ES.mo`/`it_IT.mo`, déjà suivis par git - `.gitattributes` les marque `binary` - mais qu'aucune
  étape de `vendor/bin/extract-locales` ni de la CI ne recompile ou ne vérifie automatiquement ;
  point de vigilance à garder pour toute future mise à jour de `locales/*.po`). Revérifié en réel
  après correctif : assistant et page de configuration entièrement en portugais pour une session
  `pt_BR`.

## [1.1.0] - 2026-09-05

### Added

- Traduction complète en portugais du Brésil (pt-BR), issue #215 : proposée à l'origine par
  @andrefelipeufcg (Universidade Federal de Campina Grande), produite ici directement par un
  mainteneur pour la livrer sans attendre une contribution externe. `locales/pt_BR.po` couvre les
  468 chaînes extraites par `vendor/bin/extract-locales` (interface de l'assistant, `front/*.php`,
  `src/*.php`) : vérifié à blanc contre la même boucle de complétude que la CI (`msgmerge` +
  `msgattrib --untranslated`) pour les 6 langues désormais supportées, aucune chaîne manquante.
  Terminologie ITSM/GLPI cohérente avec l'usage brésilien courant (« chamado » pour ticket,
  « requisição » pour le type ITIL Demande, « escalonamento » pour l'escalade, « localização » pour
  Lieu...), forme plurielle `nplurals=2; plural=(n > 1);` (comme fr_FR/es_ES/it_IT/de_DE : confirmé
  être la règle standard de gettext pour pt_BR, distincte de pt_PT qui utilise `plural=(n != 1)`).
  `pt_BR` ajouté à la boucle de vérification de complétude du workflow CI (job "locales", #174) pour
  qu'un futur `__()` non traduit dans cette langue soit détecté automatiquement, comme pour les 5
  autres.
- Au-delà des chaînes d'interface (`locales/*.po`), extension à `pt_BR` de tout le contenu que ce
  plugin génère lui-même dans les 5 autres langues et qui ne passe pas par `__()` : les ~341 entrées
  de `Translations::MAP` (noms d'états, catégories, types d'actifs...) utilisées par
  `applyIcon()` sur une dizaine de builders, les 6 valeurs natives `RequestType` de GLPI
  (`RequestTypeTranslationBuilder`), les deux articles de FAQ (`FaqBuilder`), les modèles de suivis
  (`FollowupLibraryBuilder`), les types/gabarits de solution (`SolutionLibraryBuilder`), les
  checklists de tâches (`TaskTemplateBuilder`) et les libellés des e-mails de notification
  personnalisés (`NotificationBrandingBuilder`) : sans quoi seule l'interface du wizard aurait été
  en portugais, tout le contenu réellement créé dans GLPI serait resté en français/anglais pour un
  utilisateur pt_BR.

## [1.0.0] - 2026-09-03

Premier jalon de version majeure : le plugin est considéré stable au sens de
[Semantic Versioning](https://semver.org/spec/v2.0.0.html) : engagement de ne plus introduire de
changement cassant hors bump majeur. Ce n'est pas un aboutissement fonctionnel nouveau (voir
ROADMAP.md : le périmètre initial de la v1.0 était déjà entièrement livré depuis plusieurs dizaines
de versions 0.x, cf. les audits de complétude ITIL/ISO 27001 successifs), mais une reconnaissance
de la maturité déjà atteinte après 75 releases incrémentales validées en réel.

### Added

- Deux articles de FAQ pour les utilisateurs finaux (issues #143 et #144) : « Comment utiliser le
  catalogue de services pour faire une demande » et « Signaler un incident ou faire une demande :
  quelle différence et comment s'y prendre », rédigés en langage simple pour un employé non
  technique (aucun terme interne au plugin), et vérifiés mot pour mot contre le vrai portail
  libre-service (`/Helpdesk`, `/ServiceCatalog`, `/front/helpdesk.faq.php`) pour reprendre les
  intitulés réels des menus. Nouveau `FaqBuilder`, gardé par une nouvelle case à cocher « Ajouter
  des articles de FAQ pour les utilisateurs finaux » (étape 15, cochée par défaut) : contrairement
  à une documentation statique dans ce dépôt, les deux articles sont de vrais `KnowbaseItem`
  (`is_faq=1`) créés à l'exécution de l'assistant, donc visibles immédiatement dans la FAQ native
  de l'instance configurée : même logique que `KnowbaseCategoryBuilder`/`SolutionLibraryBuilder`
  plutôt qu'un fichier markdown que personne n'ouvrirait depuis l'instance déployée. Visibilité
  vérifiée en lisant `KnowbaseItem::getVisibilityCriteriaKB()` (GLPI 11.0.8) : `is_faq=1` seul ne
  suffit pas, une ligne `Entity_KnowbaseItem` (entité 0, récursive) est nécessaire, comme pour
  toute visibilité globale ailleurs dans ce plugin. Contenu traduit dans les 5 langues via
  `KnowbaseItemTranslation` (mécanisme natif dédié à la base de connaissances, distinct de
  `DropdownTranslation`), même principe que `SolutionLibraryBuilder` pour son propre contenu
  long : les deux articles ne passent pas par `__()`/`locales/*.po`, réservé aux textes d'interface
  courts, pas à la prose longue. Vérifié en réel : les deux articles apparaissent, lisibles et bien
  mis en forme, dans `/front/helpdesk.faq.php` avec le compte de démonstration `post-only`.

- Généralisation des formulaires de catalogue de services « intelligents » (issue #207, suite du
  pilote #208) : sur les ~50 services de `ServiceCatalogBuilder`, 6 identifiés comme bénéficiant
  réellement d'un titre de ticket calculé et/ou de questions conditionnelles (les ~44 autres restent
  volontairement inchangés, un champ structuré n'y apporterait pas de valeur par rapport au simple
  texte libre) : « Demande de licence logicielle » (titre calculé), « Demande d'accès VPN » (question
  conditionnelle : date de fin masquée si accès permanent, titre calculé), « Demande de badge
  d'accès » (titre calculé), « Demande de congé ou absence » (question conditionnelle : justificatif
  médical affiché seulement pour une absence maladie, titre calculé), « Déclarer une arrivée, un
  départ ou une mutation » (question conditionnelle avec `OR` : poste concerné affiché pour une
  arrivée ou une mutation, pas un départ, titre calculé), « Réservation ou problème d'équipement de
  salle de réunion » (question conditionnelle à deux branches selon le type de demande). Chaque
  service a son propre constructeur dédié (`SoftwareLicenseFormBuilder`, `VpnAccessFormBuilder`,
  `AccessBadgeFormBuilder`, `LeaveRequestFormBuilder`, `StaffMovementFormBuilder`,
  `MeetingRoomFormBuilder`), même mécanisme natif GLPI 11 que le pilote (`Glpi\Form\Question`
  `visibility_strategy`/`conditions`, `Glpi\Form\Tag\AnswerTagProvider`/`FormTagProvider` pour les
  titres calculés). L'entrée correspondante dans `ServiceCatalogBuilder::SERVICES` reste présente
  (aperçu de l'assistant) mais n'est plus construite par cette classe. Étape « Catalogue de services »
  de l'assistant mise à jour avec des badges (« titre calculé » / « question conditionnelle ») sur
  les services concernés. Vérifié en réel : les 6 formulaires soumis avec de vraies réponses,
  bascule de visibilité des questions conditionnelles observée dans le DOM rendu, ticket créé pour
  chacun avec le titre calculé et la catégorie ITIL attendus.

- Pilote de formulaire de catalogue de services « intelligent » (issue #208, premier exemple concret
  pour #207) : nouveau service « Demande de droit d'accès / mission à l'étranger » (branche
  Ressources Humaines), avec de vraies questions typées (pays de destination, date de début, date
  de fin, motif) au lieu du simple couple Titre/Description des autres services du catalogue, et un
  titre de ticket calculé automatiquement à partir des réponses (nom du formulaire + dates + pays),
  via le système natif de balises de formulaire de GLPI 11
  (`Glpi\Form\Destination\CommonITILField\TitleField` + `Glpi\Form\Tag\FormTagsManager`). Contenu du
  ticket en configuration automatique (récapitulatif Question/Réponse généré par GLPI). Nouveau
  constructeur `AbroadMissionFormBuilder`, nouvelle case à cocher dans l'étape « Catalogue de
  services » de l'assistant (`abroad_mission_form_enabled`, activée par défaut).

### Fixed

- Fil d'Ariane incorrect sur les 5 écrans du plugin (Types de carburant, Profil de configuration,
  Assistant) : `Html::header()` déclarait la catégorie `'admin'` (Administration) alors que le
  plugin est enregistré sous `'config'` (Configuration) dans `Hooks::MENU_TOADD`, confirmé en
  direct (fil d'Ariane affichait "Administration" au lieu de "Configuration"). Corrigé partout.

## [0.71.0] - 2026-08-24

### Changed

- Catégorie ITIL « Certificats SSL & Vulnérabilités » (branche Informatique > Sécurité SI)
  scindée en deux catégories distinctes, « Certificats SSL » et « Vulnérabilités » : ce sont deux
  sujets différents, et le plugin glpi-vulnerability-manager cherche désormais une catégorie
  nommée « Vulnérabilités » à cet emplacement pour y rattacher ses tickets de remédiation au lieu
  de créer la sienne, si ce plugin est installé (voir son propre CHANGELOG). Ce constructeur ne
  supprime ni ne renomme jamais une catégorie déjà créée sur une instance existante (comme les
  autres constructeurs de ce plugin) : l'ancienne catégorie combinée reste en place si elle
  existait déjà, seules les deux nouvelles catégories sont ajoutées.

- README (FR/EN) : la liste des fonctionnalités mentionne désormais les types de certificat, la
  bibliothèque de tickets récurrents, l'inventaire natif GLPI, le suivi de version GitHub, les
  flux RSS et les statuts de projet supplémentaires, absents de la liste bien qu'ajoutés au code
  depuis plusieurs versions.

## [0.70.0] - 2026-08-23

### Added

- **Traductions complétées dans les 5 langues** (#174) : régénéré `locales/*.pot` via l'outil
  d'extraction officiel (`vendor/bin/extract-locales`, dépendance dev `glpi-project/tools`) plutôt
  qu'une comparaison manuelle, ce qui a révélé 25 chaînes ajoutées au fil des dernières
  fonctionnalités (suivi de version, inventaire natif, types de licence/certificat, tickets
  récurrents, flux RSS, statuts de projet, jours fériés par pays...) jamais traduites en
  anglais/allemand/espagnol/italien. Traduites dans les 4 langues, `fr_FR.po` complété (langue
  source, chaîne identique). 9 chaînes devenues obsolètes par des changements de libellé antérieurs
  dans cette même session marquées comme telles (`#~`), pas supprimées.
- **Vérification CI de complétude des traductions** (#174, demande explicite de l'issue) : nouveau
  job "Locale Completeness" qui régénère le `.pot` à chaque run et échoue si une chaîne du code
  n'a pas de traduction dans une des 5 langues, pour éviter que ce manque se reproduise à chaque
  nouvelle fonctionnalité.

### Fixed

- **CI cassée sur chaque push vers `main`** : le job Semgrep SAST scanne tout le dépôt sur un
  événement `push` (contrairement aux PR, où il ne scanne que le diff), et signalait depuis
  plusieurs merges déjà un faux positif préexistant dans `PaletteBuilder.php` (`unlink($path)`,
  règle `php.lang.security.unlink-use.unlink-use`), invisible sur les PR car ce fichier n'était
  touché par aucune d'entre elles. `$path` n'a jamais contenu d'entrée utilisateur (constante
  d'installation GLPI + littéral codé en dur), confirmé en lisant le code et en rejouant le scan
  Semgrep en local avant/après le correctif. Supprimé via `// nosemgrep` ciblé sur la ligne, avec
  justification en commentaire, pas une modification du comportement.

## [0.69.0] - 2026-08-23

### Added

- **Bibliothèque de modèles de tickets pour les tâches récurrentes courantes** (#149) : "Revue
  mensuelle des comptes utilisateurs inactifs", "Maintenance planifiée du parc informatique",
  "Vérification des mises à jour système", contenu (titre + checklist) prêt à l'emploi uniquement.
  Décision délibérée de **ne pas** activer la planification native `TicketRecurrent` de GLPI
  automatiquement : elle exige un groupe responsable, une fréquence et une date de début que seul
  l'admin peut décider, les deviner créerait de vrais tickets sans personne pour les traiter.
  L'admin sélectionne lui-même un de ces modèles dans Configuration > Intitulés > Assistance >
  Tickets récurrents une fois ces choix faits.

## [0.68.1] - 2026-08-23

### Added

- **Flux RSS des notes de version de GLPI** en plus du CERT-FR déjà proposé (#148, évaluation des
  flux souvent utiles sur une instance GLPI) : `https://github.com/glpi-project/glpi/releases.atom`
  (flux Atom natif GitHub), confirmé réel et pertinent (inclut les correctifs de sécurité, ex.
  11.0.8 et ses CVE). `SimplePie` (utilisé nativement par `RSSFeed` dans GLPI) parse l'Atom comme le
  RSS sans traitement particulier. `RSSFeedBuilder` passe d'un flux unique codé en dur à une liste,
  même bascule "Ajouter des flux RSS utiles" pour les deux.

## [0.68.0] - 2026-08-23

### Added

- **Types de certificat courants** (#151, revue des recommandations ITIL/ISO 27001 en matière de
  gestion d'actifs) : SSL/TLS, signature de code, S/MIME, authentification client (VPN/mTLS),
  autorité de certification, signature de document. `Certificate` et son suivi d'expiration
  (`NotificationTargetCertificate`) sont natifs à GLPI depuis la version 10, mais `CertificateType`
  n'a aucune valeur par défaut sur une installation neuve, même lacune que ce plugin comble déjà
  pour les fabricants et les types de licence logicielle. Aucun nouveau type d'actif personnalisé
  créé : `Certificate` existe déjà nativement, contrairement aux véhicules/sécurité incendie/
  sécurité physique qui n'avaient aucune table GLPI à réutiliser.

- **Deux types de licence logicielle supplémentaires** (#146, revue de la liste introduite en
  v0.64.0) : "Perpétuelle" (la distinction SAM la plus basique, licence non limitée dans le temps,
  à l'opposé de l'entrée "Abonnement (SaaS)" déjà présente, curieusement absente) et "Académique /
  Éducation" (un canal d'acquisition à part entière, avec ses propres conditions tarifaires/de
  renouvellement, pas juste une variante d'une entrée existante). Rattrape aussi les installations
  déjà configurées avant cet ajout, pas seulement les nouvelles.

## [0.67.1] - 2026-08-23

### Fixed

- **Décocher "Ajouter des icônes" retire maintenant vraiment les icônes déjà appliquées lors d'un
  précédent lancement de l'assistant** (#178), sur les ~20 builders qui passent par
  `Translations::applyIcon()` (états, catégories tickets/tâches/KB, modèles de tickets/changements/
  problèmes/tâches/validation/solutions/suivis, fabricants, types de licences logicielles, types
  d'actifs, événements de planning, motifs d'attente, taxonomie projet). Chaque builder appelait
  `applyIcon()` uniquement quand sa case était cochée, donc rien ne se passait quand elle était
  décochée après coup. `applyIcon()` gère déjà le cas d'une icône vide (retombe sur le texte traduit
  seul), chaque builder l'appelle désormais systématiquement, avec `''` à la place de l'icône quand
  la case est décochée, au lieu de sauter l'appel.
  `FireSafetyAssetBuilder`/`PhysicalSecurityAssetBuilder`/`RequestTypeTranslationBuilder` n'étaient
  pas concernés (icône déjà bakée dans le nom natif, retrait actif déjà en place) ;
  `ProjectTemplateBuilder` non plus (pas de bascule icônes : `Project` n'a pas de couche de
  traduction à activer/désactiver).

## [0.67.0] - 2026-08-23

### Added

- **Proposer d'activer l'inventaire natif de GLPI (agents FusionInventory/GLPI Agent)** dans
  l'étape "Réglages généraux" de l'assistant, sur demande explicite de l'utilisateur (#147) :
  ouvre `Config::enabled_inventory` (contexte `inventory`) via `\Config::setConfigurationValues()`.
  Décoché par défaut, comme la validation N+1 juste en dessous : ouvre un vrai point d'entrée
  réseau, pas juste du contenu, à activer seulement si l'organisation compte réellement déployer
  des agents.

### Changed

- `VehicleAssetBuilder` : le champ "Type de carburant" est renommé "Type de carburant /
  motorisation" (#161), `FUEL_TYPES` liste déjà Électrique/Hybride/Hybride rechargeable à côté
  des vrais carburants (Essence/Diesel/GPL/Hydrogène), donc la distinction demandée existe déjà
  dans les données ; seul l'ancien libellé prêtait à confusion pour un véhicule électrique. Scinder
  la liste des types de véhicule elle-même par motorisation a été envisagé et volontairement pas
  fait (explosion combinatoire pour la même information déjà portée par ce champ), laissé en
  question ouverte sur l'issue.

## [0.66.1] - 2026-08-23

### Added

- **Message d'information à l'étape "Récapitulatif" de l'assistant**, sur demande explicite de
  l'utilisateur (#141) : prévient que la création peut prendre plusieurs minutes selon le nombre
  d'options cochées, pour éviter qu'un admin ferme la page ou clique plusieurs fois sur "Terminer"
  en pensant que le wizard est bloqué.
- **Suivi de version en tête de l'assistant** (`Config::getLatestGithubVersion()`), sur demande
  explicite de l'utilisateur (#153) : affiche la version installée à côté de la dernière version
  publiée sur GitHub (badge orange si différentes, vert si identiques), même mécanisme que les
  plugins jumeaux assetsign-glpi et glpi-vulnerability-manager. Appel `Toolbox::getURLContent()`
  vers l'API GitHub, mis en cache 24h (`$GLPI_CACHE`, même durée que `RSSFeed` du cœur GLPI) pour
  rester sous la limite de 60 requêtes/heure de l'API non authentifiée.

## [0.66.0] - 2026-08-23

### Added

- **Icônes sur les sources de demandes natives de GLPI** (`RequestTypeTranslationBuilder`,
  nouvelle case "Ajouter des icônes"), sur demande explicite de l'utilisateur (#154) : même
  mécanisme d'icône que les autres référentiels du plugin, appliqué à la fois au nom natif anglais
  et aux 4 traductions déjà en place.
- **3 statuts de projet supplémentaires** (`ProjectTaxonomyBuilder`) : En pause, En attente de
  validation, Annulé, sur demande explicite de l'utilisateur (#155). GLPI ne livre nativement que
  3 statuts (Nouveau/En cours/Fermé, confirmé par lecture directe de la table), sans notion de
  pause ni d'annulation. Couleurs distinctes des 3 natifs pour rester lisibles sur un même Kanban ;
  "Annulé" marqué `is_finished` comme "Fermé".
- **4 nouveaux référentiels natifs GLPI** (`AssetTypeBuilder`), sur demande explicite de
  l'utilisateur, chacun vérifié réel via `DESCRIBE`/recherche de classe avant d'être codé (pas
  supposé) : `Glpi\SocketModel` (type et modèle de prise/connectique, RJ45, fibre LC/SC, USB-A/C,
  HDMI, DisplayPort, secteur, même table GLPI pour les deux), `UserTitle` (intitulés de poste),
  `SoftwareCategory` (catégories de logiciel, seul `CommonTreeDropdown` de cette classe, seedé en
  racine uniquement), `ApplianceEnvironment` (Production/Pré-production/Test/Développement).
  Aucun référentiel natif GLPI équivalent pour "toron de câble" ou "modèle d'applicatif"
  (confirmé par recherche de table/classe), voir les issues correspondantes.
- `CableType` : Ethernet Cat3/Cat7, Coaxial, fibre monomode (OS2) et multimode (OM3/OM4) en plus
  des entrées existantes.
- `RackType` : Baie murale, Micro-baie (mini-rack).
- `DatabaseInstanceType` : Cache en mémoire, Base vectorielle (IA/RAG).

### Changed

- README (FR/EN) : retire 6 tirets cadratin introduits par erreur lors de la mise à jour de la
  section Installation (#175), régression sur le nettoyage de #136, corrigée avant de se
  propager. `CHANGELOG.md` et `ROADMAP.md` restent à traiter (fichiers volumineux, déjà signalés
  comme incomplets par le commit d'origine), voir #142.
- README (FR/EN) : ajout de deux fonctionnalités absentes de la liste (actifs personnalisés
  Véhicule/Serveur/Local/Sécurité incendie/Sécurité physique, types de licence logicielle et
  d'instance de base de données), et section Installation étoffée (méthode release ZIP
  recommandée en premier, sans Git ni Composer, section Mise à jour ajoutée).

### Fixed

- **`Translations::applyIcon()`/`applyContent()` ne faisaient jamais que `add()`, jamais `update()`**
 , trouvé en développant l'icône des sources de demande (#154) : appeler ces méthodes une seconde
  fois avec une valeur différente laissait l'ancienne traduction figée indéfiniment, sans erreur
  nulle part. Cause : `DropdownTranslation::update()` rejette silencieusement un input qui ne
  contient que `id`/`value` (sa validation interne redérive `itemtype`/`items_id`/`field`/
  `language` depuis l'input, pas depuis la ligne chargée). Corrigé pour les deux méthodes, avec un
  test de non-régression. Ne corrige pas le cas plus large "décocher les icônes ne les retire pas"
  sur les ~20 builders qui utilisent ce mécanisme, voir #178.
- **Décocher "Personnaliser la couleur principale" (ou "Ajouter un logo par entité") dans
  l'assistant ne retirait jamais la couleur/le logo déjà appliqués**, signalé par l'utilisateur :
  `BrandingBuilder::apply()` faisait `return false` sans rien retirer dès que `branding_enabled`
  était désactivé, laissant le bloc CSS déjà écrit dans `custom_css_code` appliqué indéfiniment
  (même bug que celui déjà corrigé sur `PaletteBuilder` en v0.65.1, mais pas ici). `entity_logos_enabled`
  avait le même défaut côté logo (`applyLogos()` n'était simplement jamais rappelé). Corrigé en
  retirant activement le bloc CSS concerné (couleur ou logo, indépendamment l'un de l'autre) quand
  la case correspondante est décochée.
- **`release.yml` échouait sur `gh release create` si une release existait déjà pour le tag**
  (ex. v0.65.1, créée manuellement sans archive via l'UI GitHub), ce qui empêchait la publication
  automatisée du ZIP d'installation. Le step bascule maintenant sur `gh release upload` +
  `gh release edit` quand la release existe déjà, au lieu d'échouer.
- README (installation depuis les sources) : le dossier cloné doit être renommé en
  `configurationglpiauto` (nom attendu par GLPI dans `plugins/`) avant `composer install`, ce que
  les instructions précédentes omettaient.
- **Erreur SQL ("Unknown column ..._trans_name") en listant les actifs "Sécurité incendie &
  premiers secours" ou "Sécurité physique" dès que l'option "Ajouter des icônes" était cochée dans
  l'assistant**, signalé par l'utilisateur. `Translations::applyIcon()` créait une ligne
  `DropdownTranslation` sur la classe dynamiquement générée `Glpi\CustomAsset\<...>AssetType`, dont
  la table réelle (`glpi_assets_assettypes`) est partagée par tous les actifs personnalisés de
  l'instance, pas une table dédiée comme pour les ~20 autres référentiels où ce mécanisme est déjà
  utilisé. Le générateur de requêtes de recherche de GLPI émettait alors une jointure de traduction
  manquante, cassant l'affichage de la liste. Corrigé en intégrant directement l'icône dans le champ
  `name` de l'entrée plutôt que via `DropdownTranslation`. Reproduit et vérifié en conditions
  réelles (assistant → activation des icônes → liste de l'actif), avec test de non-régression ajouté.

## [0.65.1] - 2026-08-20

### Fixed

- **`DatabaseInstanceType` jamais réellement peuplé malgré la mention "fait" en v0.64.0**
  (`AssetTypeBuilder`) : la classe était importée et le docblock décrivait déjà le contenu prévu
  (Relationnelle, Document/NoSQL, Clé-valeur, Colonne large, Graphe, Séries temporelles,
  Recherche/index), mais aucune entrée `DatabaseInstanceType::class` n'existait dans la constante
  `TYPES` réellement parcourue par `build()` ; régression de documentation confirmée en relisant le
  code (pas supposée), corrigée en ajoutant la vraie entrée avec ce contenu.
- **Impossible de revenir à la palette GLPI native après avoir coché une palette personnalisée ou
  choisi une palette native dans le wizard** (`PaletteBuilder`), signalé par l'utilisateur.
  `PaletteBuilder::apply()` faisait `return false` sans rien écrire dès que ni
  `custom_palette_enabled` ni `native_palette` n'étaient actifs ; décocher/repasser sur "Aucune" ne
  faisait donc que *ne pas réappliquer*, sans jamais annuler ce qu'une exécution précédente du
  wizard avait déjà écrit dans `core.palette` (confirmé en reproduisant en direct : coche → écrit
  `cga_custom` → décoche → reste bloqué sur `cga_custom`). Corrigé en réécrivant activement
  `core.palette` sur `''` (valeur native GLPI, "aucune surcharge") dans ce cas, et en supprimant le
  fichier de thème `.scss` orphelin laissé par une exécution précédente dans `GLPI_THEMES_DIR`.

## [0.65.0] - 2026-08-19

### Added

- **Deux nouveaux actifs personnalisés ESM (Enterprise Service Management)**, sujet remonté par le
  forum GLPI officiel (topic https://forum.glpi-project.org/viewtopic.php?id=293900, "ITSM → ESM",
  issue GitHub #132) : même mécanisme `Glpi\Asset\AssetDefinition` + capacités modulaires que
  `VehicleAssetBuilder`/`ServerAssetBuilder`/`BuildingAssetBuilder`, API re-vérifiée en réel contre
  l'instance de test GLPI 11.0.8 avant d'écrire le code (`AssetDefinition::add()`, format
  `capacities`/`profiles`, dropdown "type" natif généré par définition) plutôt que supposée.
  - **`FireSafetyAssetBuilder`** (nouveau) : actif "Sécurité incendie & premiers secours"
    (`SecuriteIncendieSecours`), 6 sous-types via le dropdown "type" natif (Extincteur, RIA, système
    de désenfumage, détecteur de fumée/alarme incendie, éclairage de sécurité/issue de secours, et
    (ajouté en cours de sprint) défibrillateur automatisé externe/DAE, qui partage exactement le
    même besoin de champ "date de vérification périodique" qu'un extincteur, donc regroupé dans le
    même type d'actif plutôt qu'un second). Un champ (date de vérification périodique), capacités
    Infocom/Contrats/Documents/Historique/Notes/Liens/Recherche globale ; **pas réservable**
    (contrairement à `VehicleAssetBuilder`/`BuildingAssetBuilder`, la réservabilité n'a aucun sens
    pour ce type d'équipement). Déclenché par un nouveau réglage dédié
    (`fire_safety_assets_enabled`), affiché dans le panneau de la branche "Bâtiment & Moyens
    Généraux" à l'étape Catégories, en plus de la case de branche elle-même (qui continue de
    déclencher seule `BuildingAssetBuilder`) ; opt-in séparé plutôt qu'automatique : toute
    organisation qui coche "Bâtiment" ne souhaite pas forcément suivre ses extincteurs comme des
    actifs GLPI.
  - **`PhysicalSecurityAssetBuilder`** (nouveau) : actif "Sécurité physique" (`SecuritePhysique`),
    6 sous-types (caméra de vidéosurveillance, centrale d'alarme intrusion, détecteur de mouvement,
    contrôle d'accès/lecteur de badge, serrure électronique, interphone/vidéophone), chacun
    explicitement rattaché à une clause nommée de l'ISO/IEC 27001:2022 Annexe A.7 "Mesures
    physiques" dans le code (A.7.1 à A.7.5), ce plugin se positionnant déjà comme aligné
    ITIL4/ISO27001. Deux champs (zone couverte, date de dernière maintenance/vérification), mêmes
    capacités non-réservables que `FireSafetyAssetBuilder`, délibérément sans capacité réseau/
    inventaire matériel (`ServerAssetBuilder` couvre déjà le versant "device réseau managé" du même
    matériel si besoin). Déclenché par la branche "Sécurité & Protection des Personnes" (`securite`),
    pas "Bâtiment", confirmé en relisant `CategoryBuilder::CATEGORIES` que cette branche a déjà
    pour enfants "Contrôle d'Accès & Badges" et "Vidéosurveillance & Alarmes", un rattachement
    thématique direct plutôt qu'un choix arbitraire. Même schéma opt-in dédié
    (`physical_security_assets_enabled`).
  - Chaque sous-type traduit dans les 5 langues du plugin via `Translations::applyIcon()`
    (mécanisme `DropdownTranslation` déjà prouvé sur ~20 autres builders), contrairement à
    `VehicleAssetBuilder`/`ServerAssetBuilder`/`BuildingAssetBuilder`, qui ne traduisent pas leurs
    types seedés (lacune préexistante, non corrigée ici, hors du périmètre demandé). Chaque
    `getPreview()` bien câblé dans `front/wizard.php`/`templates/wizard.html.twig` (le bug
    inverse, méthode écrite mais jamais appelée depuis le wizard, déjà rencontré une fois sur
    `ManufacturerDictionaryBuilder`, voir plus bas dans ce fichier).
  - Piste "mobilier" (issue #132, item évalué mais non tranché par l'utilisateur) délibérément
    laissée de côté : pas de champ de conformité réglementaire universel comme la vérification
    incendie/le contrôle d'accès, valeur essentiellement inventaire générique déjà couverte par les
    actifs natifs GLPI. Voir ROADMAP.md pour le raisonnement complet.
  - Vérifié de bout en bout contre l'instance Docker réelle : suite d'intégration PHPUnit dédiée
    (`tests/Integration/FireSafetyAssetBuilderTest.php`,
    `tests/Integration/PhysicalSecurityAssetBuilderTest.php` : déclenchement par branche+case à
    cocher, capacités, champs personnalisés, dropdown "type", idempotence) **et** soumission réelle
    du formulaire du wizard par HTTP (login + CSRF réels, pas de mock) avec les deux nouvelles cases
    cochées : les deux `AssetDefinition` sont créées avec les bons champs/capacités, les 12
    sous-types au total sont seedés et traduits (vérifié en base, `glpi_dropdowntranslations`).
- **11e gabarit de solution "Demande incomplète"** (`SolutionLibraryBuilder`), catégorie
  "Informationnel" existante (aux côtés de "Fonctionnement normal constaté"/"Ticket doublon"),
  sujet remonté par le forum GLPI officiel (topic
  https://forum.glpi-project.org/viewtopic.php?id=294630, réponse du contributeur LaDenrée : pas
  besoin de toucher au workflow natif, un gabarit de solution type suffit). Demande au demandeur une
  description précise, une capture d'écran et les étapes de reproduction avant de pouvoir traiter le
  ticket, mêmes icône/traductions/structure Twig (salutation itemtype-aware) que les 10 gabarits
  existants. Vérifié en réel : gabarit créé sous le bon type via une vraie soumission du wizard,
  appliqué à un vrai ticket créé pour l'occasion (`ITILSolution::add()`), salutation Twig rendue
  correctement ("Bonjour glpi,"), ticket passé au statut Résolu.

### Changed

- **Lien tutoriel visible dès le haut du README** (`README.md`, `README.en.md`) : le seul lien vers
  `docs/TUTORIAL.md` était dans la section Documentation, en bas de page, invisible depuis la page
  d'accueil GitHub sans faire défiler. Le tutoriel lui-même est déjà bilingue FR/EN depuis la
  v0.64.1 (vérifié en direct sur GitHub : sélecteur de langue, 18 captures d'écran par étape × 2
  sections).
- Corrige deux notes ROADMAP.md devenues obsolètes (palettes natives, variables de logo
  `BrandingBuilder`) : voir commit `0700fdd`.

### Fixed

- **Dérive de version entre `setup.php` et `composer.json`** (`composer.json` affichait encore
  `0.62.0` dans `extra.glpi-plugin.version` alors que `setup.php` était déjà à `0.64.1`) : remise en
  cohérence au passage de cette version, conformément à la vérification prévue par
  `CONTRIBUTING.md` avant chaque tag.

## [0.64.1] - 2026-08-17

### Fixed

- **Un calendrier dédié par pays, partagé entre tous les sites du même pays** (`front/wizard.php`) :
  bug réel remonté par l'utilisateur, présent depuis la sortie de v0.64.0 : quand tous les
  sites/clients partagent le même calendrier (pas de "Calendrier différent par site" activé), les
  jours fériés d'un site allemand s'attachaient malgré tout au *même* calendrier que les sites
  français, invisiblement mélangés, et consulter le mauvais calendrier (le calendrier natif GLPI
  "Default", jamais touché par le plugin) donnait l'impression que rien n'avait été créé. Corrigé :
  dès qu'un pays est explicitement saisi pour un site, ce site utilise désormais un calendrier
  nommé d'après le pays ("Horaires, Allemagne", "Horaires, Italie"...), partagé entre tous les
  sites du même pays plutôt qu'un calendrier par site ("je veux un calendrier par pays", pas un
  calendrier par site avec le pays dans le nom). Vérifié en réel avec 4 sites (Paris/Lyon sans
  pays explicite ou "France", Berlin/Allemagne, Italie/Italie) : 4 calendriers distincts créés et
  correctement assignés, chacun avec exactement les jours fériés de son pays (5 pour l'Allemagne,
  11 pour l'Italie, 8 pour la France), Paris et Lyon (tous deux France) confirmés partager le même
  calendrier.
- **Calendriers du plugin invisibles depuis un sous-site** (`CalendarBuilder`) : bug plus ancien,
  remonté en testant le correctif ci-dessus : `Calendar::add()` n'a jamais reçu `entities_id`/
  `is_recursive` explicites, héritant silencieusement du défaut GLPI (entité racine, **non
  récursif**). Résultat : tout calendrier créé par ce plugin (depuis les tout premiers sprints, pas
  seulement les nouveaux calendriers par pays) était invisible dans Configuration > Calendriers
  depuis le contexte d'un site enfant (ex. "Site Berlin"), bien que l'entité pointe correctement
  vers le bon calendrier en interne (SLA/OLA/jours fériés fonctionnaient déjà), ça donnait
  l'impression que rien n'avait été créé. Corrigé : `entities_id => 0, is_recursive => 1` à la
  création, plus une migration rétroactive (`Installer::install()`) qui corrige les calendriers
  déjà créés par ce plugin (repérés par préfixe de nom "Horaires standard"/"Horaires, *", jamais
  les calendriers d'un tiers comme "Default").

### Changed

- **README.md/README.en.md séparés** (sélecteur de langue en haut) ; **CONTRIBUTING.md/SECURITY.md/
  docs/TUTORIAL.md** restructurés en deux grandes sections FR/EN au lieu de paragraphes entrelacés
  en italique : remplace un format difficile à lire pour qui ne veut qu'une langue. Référence
  obsolète corrigée au passage (menu "Administration" au lieu de "Configuration" pour l'accès à
  l'assistant, depuis le déplacement de ce menu en v0.63.2).

## [0.64.0] - 2026-08-17

### Added

- **`SoftwareLicenseType` (types de licence logicielle)** (`SoftwareLicenseTypeBuilder`, nouveau) :
  dernière table native `*Types` encore différée du grand audit des dropdowns vides (voir
  `AssetTypeBuilder`) : c'est un `CommonTreeDropdown`, pas un dropdown plat comme les 26 déjà
  traités, nécessitant `add()` shaped comme la construction d'arbre de `CategoryBuilder`.
  10 catégories réelles de gestion de licences logicielles (OEM, Volume, Boîte, Abonnement SaaS,
  Open Source, Essai, Site, Concurrente, Nommée, Don/Occasion), en liste plate (le dropdown est un
  arbre côté GLPI, mais une licence se catégorise sur un seul axe, pas une hiérarchie de sujets).
- **`DatabaseInstanceType` (types d'instance de base de données)** (`AssetTypeBuilder`) :
  délibérément différé lors de l'audit initial par crainte de dériver vers une liste de produits
  DBMS (territoire `Manufacturer`), résolu en catégorisant par *nature du moteur* (relationnelle,
  document, clé-valeur...) plutôt que par produit, confirmé distinct de `manufacturers_id` et de
  `databaseinstancecategories_id` (déjà natifs sur `DatabaseInstance`).
- **Types natifs pour les actifs personnalisés Véhicule/Serveur/Local** (`VehicleAssetBuilder`,
  `ServerAssetBuilder`, `BuildingAssetBuilder`) : chaque définition d'actif personnalisé reçoit
  automatiquement de GLPI son propre dropdown "type" (`Glpi\CustomAsset\<X>AssetType`, confirmé en
  réel), jusqu'ici jamais peuplé, laissant "Véhicule types"/"Serveur types"/"Local types" vides
  dans le menu. Peuplé avec des catégories réelles : type de véhicule (Voiture, Utilitaire léger,
  Poids lourd, Moto/Scooter, Vélo, Engin de chantier), forme de serveur (Rack, Tour, Lame, Virtuel,
  NAS, SAN), type de local (Bureau, Salle de réunion, Entrepôt, Atelier, Salle serveur/Datacenter,
  Site industriel, Boutique). Le libellé de menu généré par GLPI lui-même ("Véhicule types" au lieu
  de "Types de véhicule") reste en anglais même en session française : confirmé être un manque de
  traduction du cœur GLPI 11 (`Glpi\Asset\AssetType::getTypeName()`, chaîne core `'%s type'/'%s
  types'` non traduite en `fr_FR`), hors de portée d'un plugin.

### Changed

- **Fermetures de calendrier automatiques selon le pays, France incluse** (`CountryHolidayBuilder`,
  `CalendarBuilder`, `front/wizard.php`) : la case "Ajouter les jours fériés français" (calendrier,
  8 jours codés en dur) était indépendante du pays réellement détecté : cochée, elle attachait des
  jours fériés *français* même au calendrier d'un site allemand. Remplacée par le même mécanisme
  déjà utilisé pour les pays étrangers (Nager.Date, confirmé retourner les 8 mêmes jours fixes pour
  la France que l'ancienne liste codée en dur) : chaque site/client de premier niveau sans pays
  saisi (ou sans étape "Lieux" utilisée du tout) est par défaut la France, un pays réellement saisi
  l'emporte toujours. `CalendarBuilder::attachFrenchHolidays()` et `calendar_holidays_enabled`
  supprimés ; la case "Fermetures automatiques selon le pays" (étape Lieux) couvre désormais les
  deux cas. Vérifié en réel : run par défaut (aucune adresse saisie) → 8 jours fériés français
  créés et rattachés ; test direct avec la Slovénie → 16 jours fériés récupérés et rattachés au bon
  calendrier.
- **Couverture pays étendue à toute l'Europe** (`CountryHolidayBuilder`) : `COUNTRY_CODES` ne
  reconnaissait qu'une vingtaine de pays ; complété avec les 10 pays européens manquants (Bulgarie,
  Croatie, Chypre, Estonie, Lettonie, Lituanie, Malte, Slovaquie, Slovénie, Islande), couvre
  désormais l'intégralité de l'Union européenne plus Royaume-Uni/Suisse/Norvège/Islande, confirmé
  un par un contre les 204 pays réels de Nager.Date.

## [0.63.2] - 2026-08-17

### Changed

- **"Profils de configuration" déplacé du menu "Administration" vers le menu "Configuration"** :
  ce CRUD ne gère que les modèles de profil propres au plugin (données utilisées par l'étape 1 de
  l'assistant), rien qui touche Utilisateurs/Groupes/Entités/Règles ; le classer dans
  "Administration" mélangeait un écran propre au plugin avec les réglages natifs de GLPI. Retour
  utilisateur direct sur ce placement.

### Fixed

- **Plantage SQL à la finalisation de l'assistant quand un logo d'entité était uploadé** (`BrandingBuilder`) :
  `buildLogoCss()` répétait la donnée `data:` en base64 du logo 8 fois (une par variable CSS de logo GLPI :
  `--glpi-logo`, `-reduced`, `-light`, `-light-reduced`, `-dark`, `-dark-reduced`, `-light-login`,
  `-dark-login`), gonflant la valeur stockée à ~8× la taille réelle du logo et dépassant la limite MySQL
  `TEXT` (65 535 octets) de la colonne `glpi_entities.custom_css_code` pour quasiment n'importe quel logo
  réaliste, provoquant une erreur SQL non rattrapée qui faisait planter toute la finalisation de
  l'assistant. Corrigé par déduplication : le `data:` URI n'est désormais stocké qu'une seule fois, dans
  une unique propriété personnalisée CSS (`--cga-logo-url`), référencée par `var()` depuis les 8 autres
  déclarations. Un garde-fou de taille a aussi été ajouté (`mergeCssBlock()` retourne `false` et ignore
  proprement l'entité plutôt que d'écrire une valeur invalide en base si la limite est dépassée malgré
  tout, même protection ajoutée sur `applyMailingSignatures()`), avec un nouveau message d'avertissement
  dans l'assistant indiquant combien de logos ont été ignorés et pourquoi. Vérifié en conditions réelles
  via l'assistant complet : un petit logo s'applique désormais sans erreur, un logo volumineux est ignoré
  proprement avec message explicite au lieu de faire planter toute la finalisation.
- **Bouton "Terminer avec les réglages recommandés" non responsive** (`wizard.html.twig`, étape 1) :
  le panneau de configuration express est une `.alert` (`display: flex` par défaut chez Tabler), et son
  bouton (`white-space: nowrap`) débordait hors de l'écran à largeur normale au lieu de passer à la ligne.
  Corrigé avec les utilitaires flex de Tabler (`d-flex flex-wrap align-items-center gap-3` sur le
  conteneur, `flex-fill` sur le texte, `flex-shrink-0` sur le bouton) : vérifié à 900px, 1536px et 1920px,
  aucun débordement horizontal à aucune largeur.
- **Libellé "Configuration" illisible dès que son sous-menu est ouvert, avec une palette personnalisée**
  (`PaletteBuilder`) : troisième bogue de la même famille que le correctif v0.63.1 (menu latéral au
  survol), trouvé séparément. GLPI cœur stylise un item de menu actif/ouvert (`.nav-link.show`/`.active`)
  avec `color: color-mix(in srgb, var(--tblr-primary), transparent 10%)` : dans une palette personnalisée
  où le fond de la barre latérale *est* `--tblr-primary`, ce texte devient quasi invisible sur son propre
  fond (confirmé par `getComputedStyle()` : la couleur du texte et le fond partagent la même teinte, et
  par une capture d'écran montrant le libellé "Configuration" totalement invisible tant que son sous-menu
  reste ouvert, plus visible avec la souris hors du menu qu'au-dessus, l'inverse de ce qu'on attend d'un
  état actif). Corrigé par une règle CSS ciblée forçant la couleur de premier plan calculée
  (`{fg} !important`) sur ce sélecteur précis, vérifiée en réel : le libellé reste lisible en blanc gras
  que son sous-menu soit ouvert ou non.

## [0.63.1] - 2026-08-17

### Fixed

- **Texte illisible au survol du menu latéral avec la palette personnalisée** (`PaletteBuilder`) :
  `--tblr-primary` (couleur du texte au survol) et `--glpi-mainmenu-bg` (fond de la barre latérale)
  étaient réglés sur la même couleur de marque choisie par l'administrateur : dans GLPI natif ce
  sont deux couleurs différentes (accent vif sur fond neutre sombre), donc le survol est lisible ;
  avec une seule couleur pour les deux, le texte survolé devenait presque invisible sur son propre
  fond. GLPI a en plus sa propre règle CSS pour le sous-menu de la sidebar
  (`.sidebar #navbar-menu ... .dropdown-item:hover`, dans son CSS compilé) qui code la couleur en
  dur et ignore les variables génériques ; un premier correctif sur les variables seules n'a donc
  pas suffi, confirmé en inspectant les règles CSS réellement appliquées sur un élément survolé.
  Corrigé en fixant explicitement la couleur du texte au survol sur la couleur de premier plan déjà
  calculée pour contraster avec le fond de la sidebar (blanc ou gris foncé selon la luminosité de la
  couleur choisie), y compris pour la règle spécifique de GLPI. Vérifié en direct avec deux couleurs
  de marque opposées (bleu clair → texte blanc, jaune clair → texte foncé).

## [0.63.0] - 2026-08-17

### Added
- **Habillage HTML étendu à tous les événements de ticket** : `NotificationBrandingBuilder` ne
  couvrait que 4 événements (nouveau/mise à jour/résolu/nouveau suivi) sur les 23 exposés par
  `NotificationTargetTicket`/`NotificationTargetCommonITILObject`. Couvre désormais l'ensemble :
  clôture, suppression, rappel des tickets non résolus, suivi modifié/supprimé, tâche créée/
  modifiée/supprimée, nouveau demandeur/groupe demandeur, nouvel observateur/groupe observateur,
  nouvelle assignation (utilisateur/groupe/fournisseur), utilisateur mentionné, nouveau document,
  demande de validation et réponse à la validation. Chaque événement affiche les champs qui lui
  sont propres (auteur, dates, priorité, pièce jointe, commentaire de validation...), tous des
  tags GLPI natifs vérifiés un par un dans le code source du cœur, jamais devinés. Le bouton
  d'action des e-mails de demande de validation pointe vers `##ticket.urlvalidation##` (le lien de
  traitement direct), tous les autres vers `##ticket.url##` : deux tags résolus par GLPI lui-même
  depuis `Configuration générale > URL de l'application`, jamais reconstruits à la main ici.
  Mêmes 5 langues que le reste du gabarit.

### Fixed
- `configurationglpiauto.xml` (manifeste de soumission au [Plugin Directory GLPI](https://plugins.glpi-project.org)) :
  4 captures d'écran référençaient encore l'ancienne numérotation des étapes du tutoriel (avant le
  renommage `01-profil.png`...`18-recapitulatif.png`), ce qui aurait affiché des images cassées sur
  la fiche du plugin. Balise `<changelog>` manquante ajoutée (requise par le schéma officiel).
  Balise `<php-version>` (non prévue par le schéma) retirée de chaque `<version>` : confirmé
  bloquant par le validateur réel du formulaire de soumission
  (`INVALID_XML: <version> should contain only <num>, <compatibility> and <download_url>`).

### Changed
- Documentation bilingue français/anglais sur README.md, CONTRIBUTING.md, SECURITY.md et
  docs/TUTORIAL.md : chaque paragraphe/section/liste en français est immédiatement suivi de sa
  traduction anglaise, dans le même fichier. Même traitement que sur les plugins jumeaux
  assetsign-glpi et glpi-vulnerability-manager.
- README et docs/TUTORIAL.md enrichis pour donner une vision plus complète et engageante du
  plugin sans avoir à l'installer : nouvelle section "Ce qui le distingue" et 2 captures d'écran
  embarquées directement dans le README, explications du "pourquoi" (pas seulement du "quoi") pour
  chacune des 18 étapes du tutoriel, nouvelle section "Et ensuite ?" décrivant le résultat concret
  une fois le récapitulatif validé.

## [0.62.0] - 2026-08-16

### Added
- Infrastructure de tests d'intégration, sur demande explicite de l'utilisateur ("augmente les
  test unitaire, si il faut monter une stack de docker pour les test unitaire fait le") : jusqu'ici
  `tests/Unit` ne couvrait que deux classes d'assistants purs sans dépendance GLPI
  (`EntityBuilder`, `RuleRightBuilder`), toute la logique métier réelle (écritures en base, moteur
  de règles) n'était vérifiée qu'à la main via Docker/Playwright pendant chaque cycle de
  développement, jamais rejouée automatiquement.
  - `tests/integration-bootstrap.php` (nouveau) : démarre une vraie instance GLPI via
    `new \Glpi\Kernel\Kernel('production')` (le mécanisme réellement utilisé par `bin/console`,
    confirmé en lisant sa propre source) plutôt que le classique `require inc/includes.php` des
    contrôleurs `front/*.php`, qui n'établit *pas* de connexion DB hors d'une vraie requête HTTP
    sous GLPI 11. Charge ensuite l'autoload Composer propre au plugin, puis ouvre une vraie session
    (`Auth::login('glpi', 'glpi')`) pour que les contrôles de droits GLPI (`Session::haveRight()`)
    fonctionnent normalement dans les tests.
  - `phpunit.xml` (nouveau, versionné, retiré du `.gitignore` qui l'excluait par une convention
    générique inadaptée ici) : déclare les suites `unit`/`integration` sous ce nouveau bootstrap.
    Distinct de `phpunit.xml.dist` (inchangé, `tests/Unit` seul, sans GLPI) : deux fichiers, deux
    contextes d'exécution. Repéré en lisant le code source du workflow réutilisable officiel de
    GLPI (`glpi-project/plugin-ci-workflows`) que ce plugin utilise déjà pour sa CI : il exécute
    `vendor/bin/phpunit` à l'intérieur d'un vrai conteneur GLPI+BDD dès qu'un fichier nommé
    littéralement `phpunit.xml` (pas `.dist`) existe à la racine, ce qui n'avait jamais été le cas
    jusqu'ici. La stack Docker demandée par l'utilisateur pour la CI existait donc déjà côté GLPI,
    il ne restait qu'à la câbler correctement.
  - `.github/workflows/continuous-integration.yml` : job `phpunit` (sans GLPI) désormais épinglé
    explicitement sur `-c phpunit.xml.dist`, pour ne pas tenter de charger le nouveau
    `phpunit.xml` (qui suppose un noyau GLPI démarrable) et échouer.
  - `tests/Integration/CalendarBuilderTest.php` (nouveau, 6 tests) : couvre notamment un test de
    non-régression pour le vrai bug corrigé en [0.61.1] (chevauchement de plage lors d'une
    resoumission aux horaires modifiés), plus construction standard, idempotence, coupure déjeuner
    et surcharge d'horaires par jour.
  - `tests/Integration/AssetTypeBuilderTest.php` (nouveau, 3 tests) : construction des 130 types
    natifs, idempotence (pas de doublon en base sur une deuxième exécution), désactivation.
  - `tests/Integration/ValidationRoutingBuilderTest.php` (nouveau, 4 tests) : exécute le vrai
    moteur de règles GLPI de bout en bout (création d'utilisateurs, d'un ticket de type Demande,
    lecture de `glpi_ticketvalidations`), pas seulement la création de la règle. Découverte en
    vérifiant en réel avant d'écrire le test : GLPI 11 route la cible résolue via les colonnes
    `itemtype_target`/`items_id_target` ("User"/<id du superviseur>), la colonne historique
    `users_id_validate` restant à 0, comportement confirmé par une exécution réelle plutôt que
    supposé d'une version antérieure de GLPI.
  - Suite complète vérifiée en réel dans `docker-compose.test.yml` : 23 tests, 47 assertions, 0
    échec ; `phpunit.xml.dist` (10 tests, sans GLPI) toujours vert en parallèle ; aucune donnée
    résiduelle en base après exécution (chaque test nettoie ce qu'il crée).
  - **Corrigé après un premier échec réel sur la CI officielle de GLPI** (PR #100) : le bootstrap
    forçait `new \Glpi\Kernel\Kernel('production')`, ce qui fonctionnait par coïncidence sur
    `docker-compose.test.yml` (pas de `GLPI_ENVIRONMENT_TYPE` défini localement) mais échouait
    silencieusement sur l'image CI officielle de GLPI : celle-ci démarre visiblement sous
    l'environnement `testing`, qui redirige `GLPI_CONFIG_DIR` vers `tests/config/` ; forcer
    `production` faisait donc chercher la config DB au mauvais endroit, laissant `global $DB` à
    `null` (pas d'exception immédiate, GLPI tolère une base non configurée pour son propre
    assistant d'installation) jusqu'à la première vraie requête, plus loin dans `Auth::login()`
    (`Call to a member function request() on null`). Corrigé en ne forçant plus aucun
    environnement (`new \Glpi\Kernel\Kernel()`), exactement comme le fait `bin/console` lui-même
    (`$options['env'] ?? null`) : les commandes `database:install`/`plugin:install`/
    `plugin:activate` qui préparent l'instance juste avant, dans le même conteneur, résolvent donc
    le même environnement que le bootstrap PHPUnit qui s'exécute ensuite.
  - **Second échec réel sur la même CI, après correction du premier** : une fois `global $DB`
    correctement établi, `Auth::login()` échouait encore plus loin, dans
    `User::prepareInputForUpdate()` (mise à jour de la date de dernière connexion) via `isAPI()`,
    avec « Call to a member function getMainRequest() on null ». Une première tentative de
    correctif (pousser une requête sur le service Symfony `request_stack`) s'est révélée insuffisante
    et corrigeait le mauvais diagnostic, vérifié en réel plus tard (voir ci-dessous).
  - **Troisième échec réel, exactement le même symptôme malgré ce correctif**, a motivé un
    changement de méthode : plutôt que d'itérer à l'aveugle sur GitHub Actions, l'image utilisée par
    la CI officielle de GLPI (`ghcr.io/glpi-project/githubactions-glpi-apache:php-8.2-glpi-11.0.x`)
    a été récupérée et reproduite en local (base MariaDB jetable + conteneur GLPI dédié), pour
    obtenir le même échec exact hors CI et itérer en quelques secondes plutôt qu'en plusieurs
    minutes par essai. Deux causes réelles distinctes ont été trouvées :
    1. Sur cette image, `isAPI()` (src/autoload/misc-functions.php) est codée différemment de
       l'image `docker-compose.test.yml` locale (patch GLPI 11.0.x plus récent) :
       `global $kernel; $kernel->getMainRequest()...` au lieu d'un simple
       `Request::createFromGlobals()`. `public/index.php` et `bin/console` fonctionnent parce que
       leur `$kernel` est assigné au tout premier niveau du script, ce qui en fait une vraie
       variable globale PHP, alors que le bootstrap PHPUnit est `include_once` depuis
       *l'intérieur* d'une méthode (`Application::loadBootstrapScript()`), où un simple
       `$kernel = ...` reste local à cette méthode et n'atteint jamais `$GLOBALS`. Le correctif
       précédent (`request_stack`) ne pouvait pas fonctionner : c'est `$kernel` lui-même que
       `global $kernel` ne trouvait pas, pas la requête (`Kernel::getMainRequest()` sait déjà
       retourner `Request::createFromGlobals()` seule quand aucune requête HTTP n'est passée par
       `Kernel::handle()`). Corrigé en assignant explicitement `$GLOBALS['kernel'] = $kernel;`
       juste après l'instanciation.
    2. Une fois ce point passé, un tout autre échec est apparu à l'étape suivante de PHPUnit
       lui-même (construction de la suite de tests, pas notre bootstrap) : « Call to undefined
       method PHPUnit\TextUI\Configuration\TestDirectory::groups() ». Cause réelle : le cœur GLPI
       11 embarque désormais PHPUnit **11.5** en dépendance de développement
       (`ghcr.io/.../vendor/phpunit`), alors que `composer.json` de ce plugin exigeait encore
       PHPUnit **^10.0** : les deux arborescences `vendor/` finissent chargées dans le même
       processus PHP (notre bootstrap doit charger l'autoload de GLPI pour démarrer le Kernel), et
       les classes `PHPUnit\...` du plugin et du cœur GLPI, de générations incompatibles, se
       mélangent selon l'ordre d'enregistrement des autoloaders. Corrigé en alignant la contrainte
       du plugin sur celle du cœur GLPI 11 (`phpunit/phpunit: ^11.5`, confirmée en lisant
       `composer.json` du cœur GLPI directement dans l'image officielle).
    - Les deux correctifs vérifiés ensemble, en réel, dans une reproduction complète de
      l'environnement CI officiel (image GLPI + MariaDB jetable, `database:install`/
      `plugin:install`/`plugin:activate`, puis `vendor/bin/phpunit -c phpunit.xml`) : 23 tests, 47
      assertions, 0 échec, plus PHPStan et PHP-CS-Fixer toujours verts avec le nouveau PHPUnit 11.
      Suite complète revérifiée aussi sur `docker-compose.test.yml` (23 + 10 tests, toujours verts).

## [0.61.1] - 2026-08-14

### Fixed
- `CalendarBuilder` : correction d'un vrai bug remonté par l'utilisateur en conditions réelles
  (capture d'écran d'une soumission complète du wizard) : erreur GLPI native "Impossible d'ajouter
  une plage chevauchant une plage existante" apparaissant en toast, en parallèle du message de
  succès habituel. Cause réelle : le garde-fou existant ("ne recrée pas un segment identique") ne
  protège que contre une resoumission *identique*. Dès que les horaires changent d'une exécution du
  wizard à l'autre (un vendredi modifié, la coupure déjeuner activée/désactivée...), un nouveau
  segment peut recouvrir un ancien aux bornes différentes sur le même jour, et la validation native
  de `CalendarSegment` refuse l'insertion, silencieusement du point de vue du plugin, qui ne
  vérifiait jamais la valeur de retour de `add()`. Corrigé en vidant systématiquement les segments
  existants d'un (calendrier, jour) juste avant d'écrire ceux de la soumission en cours : chaque
  resoumission remplace intégralement l'horaire du jour au lieu de tenter de fusionner avec ce qui
  était déjà là, ce qui est aussi le comportement attendu par un admin qui revient modifier les
  horaires. Reproduit et vérifié en réel avec les données réellement laissées par une session de
  test antérieure (un vendredi à horaires personnalisés en conflit avec une resoumission aux
  horaires par défaut) : plus d'erreur, segments remplacés proprement, resoumission toujours
  idempotente (10 segments stables, pas de doublon).

## [0.61.0] - 2026-08-14

### Added
- `AssetTypeBuilder` : troisième tranche, sur poursuite autonome ("continu") de l'audit des
  dropdowns "Types" natifs vides. 12 itemtypes de plus (69 types au total) : Appliance, Budget,
  Cluster, Consommable, Contact, Contrat, Domaine, Ligne, Équipement passif datacenter,
  Fournisseur, Machine virtuelle, Capteur, ferme la liste des ~30 tables natives vides identifiées
  lors de l'audit initial, à l'exception de `SoftwareLicenseType` (arbre, toujours différé) et des
  deux déjà exclus (`AgentType`/`Assets_AssetType`). `DeviceGeneric` et `DatabaseInstance`
  volontairement toujours exclus (contenu trop générique ou risque de dériver vers une liste de
  produits éditeurs). Contenu de `ConsommableItemType` délibérément distinct de
  `CartridgeItemType` (déjà couvert) : objets GLPI différents (consommables généraux vs.
  traçabilité des cartouches d'imprimante avec son propre mécanisme de stock), pas de doublon.
  `VirtualMachineType` sans rapport avec le champ texte libre "hyperviseur" de
  `ServerAssetBuilder` : ce dropdown alimente les objets natifs `VirtualMachine` remontés par
  l'agent d'inventaire, pas le champ personnalisé de l'actif Serveur. 3 des 12 (Appliance, Domaine,
  Cluster) confirmés scopés par entité via `DESCRIBE`. Traductions EN/DE/IT/ES ajoutées pour les
  icônes des 69 nouvelles entrées. Vérifié en réel : 130 types au total (61 existants + 69
  nouveaux), comptage exact par table confirmé en base, resoumission idempotente (toujours 130,
  pas de doublon).

## [0.60.0] - 2026-08-14

### Added
- `ServerAssetBuilder` (nouveau) : actif personnalisé GLPI 11 "Serveur", généré automatiquement dès
  que la branche de catégorie "IT & SI" est sélectionnée, sur demande explicite de l'utilisateur
  ("fait serveur et batiment"). Même mécanique que `VehicleAssetBuilder` (voir son docblock pour le
  détail de l'API `AssetDefinition`). Délibérément distinct de l'actif natif `Ordinateur` : un poste
  de travail n'a aucun usage pour la position en baie, le RAID ou l'hyperviseur. 17 capacités,
  proches de celles d'un `Ordinateur` natif (inventaire, ports réseau, système d'exploitation,
  logiciels, composants) plus les capacités propres aux serveurs : montable en baie, machines
  virtuelles hébergées, administration à distance (iLO/iDRAC/IPMI), certificats, instances de bases
  de données. 3 champs personnalisés en texte libre (position en baie, configuration RAID,
  hyperviseur), pourraient devenir des menus déroulants comme "Type de carburant" si demandé, rien
  ne l'impose pour l'instant.
- `BuildingAssetBuilder` (nouveau) : actif personnalisé "Local", généré dès que la branche "Bâtiment
  & Moyens Généraux" est sélectionnée. Nommé "Local" (pas "Bâtiment") et pensé comme complément
  (pas doublon) du `Location` natif de GLPI déjà construit par `LocationBuilder` : un `Location` dit *où*
  se trouve un actif (arbre hiérarchique bâtiment/étage/salle), sans aucune capacité propre ; un
  actif "Local" permet de suivre une salle/un bureau comme un vrai actif géré (valeur d'achat/loyer,
  contrats d'entretien ou d'assurance, documents comme les plans, réservable, typiquement une salle
  de réunion). 8 capacités, aucune capacité d'inventaire matériel (contrairement à Véhicule/Serveur,
  un local n'a ni ports réseau ni composants). 3 champs personnalisés : surface (m²) et capacité
  (personnes) en nombre, type de local en texte libre.
- Les deux vérifiés en réel de bout en bout : branches décochées → rien créé ; cochées → actifs
  créés avec les bonnes capacités/champs (confirmés en base) ; resoumission idempotente ; formulaires
  réels testés avec un vrai élément créé pour chacun, valeurs correctement enregistrées dans
  `glpi_assets_assets.custom_fields`.

## [0.59.0] - 2026-08-14

### Added
- `VehicleAssetBuilder` : champ "Immatriculation" marqué obligatoire, sur demande explicite de
  l'utilisateur. Correction d'une première recherche erronée (voir section Fixed) : GLPI 11 a bien
  un mécanisme natif "Obligatoire" par champ personnalisé (`Glpi\Asset\CustomFieldType\
  AbstractType::getOptions()` expose une vraie `BooleanOption('required', 'Mandatory')` sur chaque
  type de champ, la case que coche un admin sur l'onglet "Champs"), appliqué via
  `field_options => ['required' => true]` à la création. Vérifié en réel : attribut HTML `required`
  bien présent sur le formulaire, soumission vide effectivement bloquée côté formulaire.
- `FuelType` (nouveau) : premier dropdown propre à ce plugin (GLPI n'a aucun concept natif "type de
  carburant" à réutiliser, contrairement à tous les autres dropdowns peuplés par ce plugin) : classe
  `CommonDropdown` minimale, table dédiée, 2 contrôleurs front (`fueltype.php`/`fueltype.form.php`,
  GLPI route toujours les classes de plugin vers leurs propres fichiers `front/`, jamais vers le
  contrôleur générique `dropdown.common.php` réservé au cœur). "Type de carburant" bascule de texte
  libre à un vrai menu déroulant (`Glpi\Asset\CustomFieldType\DropdownType`, `itemtype` pointant
  vers `FuelType`), peuplé de 7 valeurs courantes (Essence, Diesel, Électrique, Hybride, Hybride
  rechargeable, GPL, Hydrogène), reseedé à chaque soumission indépendamment de l'existence de
  l'actif Véhicule lui-même (même logique que `ManufacturerDictionaryBuilder`). Vérifié en réel :
  champ rendu en vrai `<select>` (select2), valeur "Diesel" sélectionnable et correctement
  enregistrée comme référence vers la ligne `FuelType` correspondante.
- **Unicité sur l'immatriculation : explicitement non retenue.** `FieldUnicity` (déjà utilisé par
  `FieldUnicityBuilder`) ne fonctionne que sur de vraies colonnes de base de données (confirmé dans
  `FieldUnicity::dropdownFields()`, liste `$DB->listFields()`), pas sur les clés du champ JSON
  `glpi_assets_assets.custom_fields` où vit "immatriculation". Le champ natif "Numéro de série",
  déjà éligible à `FieldUnicityBuilder` (l'actif Véhicule s'enregistre automatiquement dans
  `$CFG_GLPI['unicity_types']` au démarrage, confirmé dans `AssetDefinitionManager::
  bootstrapDefinition()`), aurait permis une vraie unicité en base, mais l'utilisateur a choisi de
  garder le libellé "Immatriculation" plus clair plutôt que de basculer dessus.

### Fixed
- Correction d'une recherche erronée dans la session précédente : "GLPI 11 n'a aucun mécanisme
  natif de champ obligatoire" était faux : la recherche initiale n'avait grep que
  `CustomFieldDefinition.php`, pas la classe de base `AbstractType.php` où l'option `required` est
  réellement définie. Corrigé avant toute implémentation erronée.
- Un vrai piège d'infrastructure GLPI découvert en re-testant : la purge propre d'un
  `AssetDefinition` (`delete(..., true)`) ne nettoie ni `glpi_dropdownvisibilities` ni les
  `glpi_assets_customfielddefinitions` orphelines, contrairement à `glpi_displaypreferences`
  qu'elle nettoie bien. Recréer un actif de même `system_name` après une purge "propre" aurait donc
  quand même pu re-percuter une collision de contrainte d'unicité sur `dropdownvisibilities`. Pas un
  bug de ce plugin ; noté ici pour toute future recréation d'actif personnalisé sur l'instance de
  test.

## [0.58.0] - 2026-08-14

### Added
- `VehicleAssetBuilder` (nouveau) : actif personnalisé GLPI 11 "Véhicule", généré automatiquement
  dès que la branche de catégorie "Flotte Automobile & Mobilité" (`CategoryBuilder`, clé `flotte`)
  est sélectionnée : aucune case dédiée, cette sélection est déjà le déclencheur (idée cadrée avec
  l'utilisateur début de session : "la branche Flotte Automobile activée créerait un type d'actif
  Véhicule"). Mécanisme 100% natif GLPI 11 (`Glpi\Asset\AssetDefinition`, migré de l'ancien plugin
  externe "Generic Object") ; API vérifiée en créant un vrai actif à la main via l'interface admin
  réelle et en relisant ce qui atterrit en base, pas supposée depuis le code seul :
  `capacities` doit être `[{name: FQCN}, ...]`, `profiles` un plan `{profil_id: droits_int}`,
  `CustomFieldDefinition.type` stocke le FQCN de la classe de type de champ. 8 capacités retenues
  (financier/garanties, contrats, documents, historique, notes, liens, recherche globale,
  réservable), pas les capacités matérielles (ports réseau, OS, logiciels...) qui n'ont aucun sens
  pour un véhicule. Droits complets accordés par défaut aux profils Super-Admin/Admin uniquement,
  même raisonnement que le groupe natif de `VipBuilder`. 5 champs personnalisés créés
  (immatriculation, type de carburant, date de mise en circulation, date de contrôle technique,
  date d'expiration d'assurance), texte libre/date uniquement, pas de liste déroulante inventée
  nécessitant sa propre table native. Vérifié en réel de bout en bout : branche décochée → rien
  créé ; branche cochée → actif créé avec les 8 capacités et les 5 champs corrects (confirmés en
  base) ; resoumission idempotente ; formulaire réel du nouvel actif affichant bien les 5 champs
  sans configuration supplémentaire de `fields_display` ; création d'un vrai véhicule de test avec
  valeurs sauvegardées correctement (`glpi_assets_assets.custom_fields`), onglets Contrats/Gestion/
  Documents/Réservations/Liens/Historique tous présents comme attendu. **Un vrai piège de test
  découvert et corrigé avant tout envoi** : une suppression manuelle antérieure d'un actif de test
  via `DELETE` SQL brut (plutôt qu'une vraie purge côté objet) avait laissé des lignes
  `glpi_displaypreferences`/`glpi_dropdownvisibilities` orphelines, provoquant une collision de
  contrainte d'unicité (erreur 500) au resoumission suivante avec le même `system_name`, pas un bug
  du builder, mais un rappel que `DELETE FROM` brut sur un objet GLPI ne nettoie jamais les tables
  liées, contrairement à `purge()`.

## [0.57.0] - 2026-08-14

### Added
- `CalendarBuilder` : horaires par jour + coupure déjeuner, demandé explicitement par l'utilisateur
  (gap documenté depuis longtemps dans ROADMAP.md). `glpi_calendarsegments` n'a jamais eu de
  limitation ici (plusieurs segments par jour toujours supportés nativement), seul ce plugin ne
  créait qu'un seul segment uniforme pour tous les jours cochés. Un horaire par jour coché
  (`Config::getCalendarDayHours()`, ex. "vendredi 9h-12h seulement", seuls les jours qui diffèrent
  du reste ont besoin d'une entrée), plus une coupure déjeuner optionnelle qui scinde en deux
  segments (matin + après-midi) tout jour dont les horaires couvrent réellement la pause ; un jour
  dont les horaires ne la couvrent pas (ex. vendredi 9h-12h avec une pause 12h-13h) garde un segment
  unique plutôt qu'un segment de longueur négative ou nulle. Même capacité ajoutée au calendrier par
  client/site (mode MSP). Vérifié en réel : jours Lun-Jeu scindés en 08h-12h + 13h-18h, Vendredi
  resté en un seul segment 09h-12h, resoumission idempotente (mêmes 9 lignes, pas de doublon), même
  vérification faite côté panneau par client (Lundi/Mercredi scindés correctement).

## [0.56.0] - 2026-08-14

### Added
- `ValidationRoutingBuilder` (nouveau) : routage automatique de validation vers le supérieur
  hiérarchique du demandeur ("N+1"), demandé explicitement par l'utilisateur. Mécanisme 100% natif
  GLPI confirmé en lisant le code source (`RuleCommonITILObject::getActions()`) : l'action
  `responsible_id_validate` ("Send an approval request, Supervisor of the requester") résout via
  `CommonITILObject::manageValidationAdd()`'s case `requester_responsible`, qui lit directement
  `glpi_users.users_id_supervisor`. Distinct de l'action au nom trompeusement proche
  `users_id_validate_requester_supervisor`, qui cible en réalité le manager du *groupe* du
  demandeur (`Group_User.is_manager`), un mécanisme différent. Une seule `RuleTicket` créée, scopée
  sur `type = Demande` (pas Incident, les workflows d'approbation concernent les demandes, pas les
  incidents à traiter en urgence), globale (`is_recursive = 1`). Case décochée par défaut,
  contrairement au reste de l'étape "Réglages généraux GLPI" : un changement de comportement réel
  (approbation obligatoire sur chaque ticket concerné), pas juste du contenu, même exception déjà
  appliquée au branding. Vérifié en réel avec deux utilisateurs de test : demandeur avec superviseur
  renseigné → validation créée ciblant le bon utilisateur ; demandeur sans superviseur → aucune
  validation créée, aucune ligne cassée (comportement robuste plutôt que supposé).

## [0.55.1] - 2026-08-14

### Removed
- Nettoyage du dépôt demandé explicitement par l'utilisateur, chantier resté ouvert depuis
  2026-08-14 (première tentative peu fiable, abandonnée). Audit refait avec une méthode fiable :
  `git grep` par nom de classe sur tout le dépôt pour les 45 classes `src/*.php` (aucune morte),
  audit des méthodes privées (aucune morte), audit des méthodes statiques publiques (plusieurs faux
  positifs, dispatchées par le cœur GLPI, écartés après vérification, un vrai cas trouvé).
  Supprimés : `ROADMAP_original.md` (doublon figé du 2026-08-07, supplanté depuis longtemps par
  `ROADMAP.md`), `.tx/config` (config Transifex vestige de la même infrastructure jamais
  fonctionnelle que `.github/workflows/locales-sync.yml`, déjà supprimé en v0.30.0),
  `ManufacturerDictionaryBuilder::getPreview()` (méthode publique jamais câblée dans le wizard,
  contrairement à ses équivalents sur d'autres builders). `logo.png`/`misc/logos/logo.png` et
  `tools/HEADER` vérifiés et confirmés légitimes malgré une apparence de doublon/fichier isolé, non
  touchés.

## [0.55.0] - 2026-08-14

### Added
- `TagBuilder` (nouveau) : troisième intégration cross-plugin, même schéma que
  `SatisfactionSurveyBuilder`/`VipBuilder` : quand le plugin tiers "Tag" (`tag`) est installé et
  activé, l'étape "Réglages généraux GLPI" propose de créer une bibliothèque de 6 tags génériques
  (Prioritaire, Urgent, À vérifier, Obsolète, Garantie active, Confidentiel), chacun avec une couleur
  distincte, utilisables sur tout objet GLPI (`type_menu` laissé vide = tag global, confirmé via
  `PluginTagTag::canItemtype()`). Section absente du formulaire si le plugin n'est pas installé.
  Vérifié dans remise-glpi (README/ARCHITECTURE via `gh api`) qu'aucune fonctionnalité de tag
  n'existe déjà là-bas, pas de doublon avec le plugin sœur de l'utilisateur. Écrit directement dans
  `glpi_plugin_tag_tags` via `$DB` (pas de dépendance dure vers les classes PHP du plugin tiers).
  Volontairement pas d'automatisation sur l'affectation réelle des tags aux tickets/matériels
  (`glpi_plugin_tag_tagitems`) : seules les définitions de tags sont généralisables, leur usage
  réel dépend de chaque organisation. Vérifié en réel : section absente si le plugin est désactivé,
  6 tags créés à la soumission, resoumission idempotente (pas de doublon).

## [0.54.1] - 2026-08-14

### Fixed
- `VipBuilder` : correction d'un contresens signalé par l'utilisateur, le texte du wizard et de la
  documentation décrivait à tort le groupe natif "VIP" créé comme un « groupe technicien ». Le
  plugin tiers "VIP" sert en réalité à signaler des personnes ou groupes prioritaires **côté
  demandeur** (direction, actionnaires, tout interlocuteur dont les tickets doivent être mis en
  évidence pour le support), pas une équipe de support. Le code lui-même n'avait pas ce défaut (le
  groupe créé n'a jamais eu `is_assign` forcé), seul le texte affiché à l'administrateur et la
  documentation étaient trompeurs, corrigés dans `templates/wizard.html.twig`, le commentaire écrit
  sur le groupe natif créé, `CHANGELOG.md` et `ROADMAP.md`. Traductions EN/DE/IT/ES régénérées.
  Revérifié en direct sur l'instance de test que le nouveau texte s'affiche correctement.

## [0.54.0] - 2026-08-14

### Added
- `VipBuilder` (nouveau), deuxième intégration cross-plugin, même schéma que
  `SatisfactionSurveyBuilder` : quand le plugin tiers "VIP" (`vip`) est installé et activé, l'étape
  "Réglages généraux GLPI" propose de créer un groupe natif nommé "VIP" (pas un groupe de
  techniciens, le plugin sert à signaler des personnes/groupes prioritaires côté demandeur, ex.
  direction, actionnaires) et de le marquer comme groupe VIP auprès du plugin
  (`glpi_plugin_vip_groups.isvip = 1`), à charge ensuite pour l'administrateur d'y ajouter les
  vraies personnes à mettre en avant dans les tickets. Section absente du
  formulaire si le plugin n'est pas installé (`Plugin::isPluginActive('vip')`, vérifié côté serveur).
  Schéma réel de `glpi_plugin_vip_groups` lu via `DESCRIBE` avant d'écrire le builder : clé primaire
  `id` qui reflète directement `glpi_groups.id` sans auto-incrément (confirmé dans le code source du
  plugin tiers, `Group::processMassiveActionsForOneItemtype()`), une ligne singleton `id=0`
  pré-existante dès l'installation du plugin tiers. Volontairement pas d'automatisation sur son moteur
  de règles (`RuleVip`, affectation depuis des critères LDAP), dépend de la structure AD/LDAP propre
  à chaque organisation, même raisonnement que l'exclusion des diagnostics LDAP de ce plugin. Vérifié
  en réel : activé/désactivé le plugin tiers pour confirmer l'apparition/disparition de la section,
  soumission complète créant le groupe natif + la ligne `isvip=1`, resoumission idempotente (pas de
  doublon).

## [0.53.0] - 2026-08-14

### Added
- `SatisfactionSurveyBuilder` (nouveau), première intégration cross-plugin de ce projet : quand le
  plugin tiers "More satisfaction" (`satisfaction`) est installé et activé, l'étape "Réglages
  généraux GLPI" propose de créer une enquête toute faite (3 questions : note sur 5, résolution
  oui/non, remarques libres), activée sur toute l'instance. La section n'apparaît **pas du tout**
  dans le formulaire si le plugin n'est pas installé (`Plugin::isPluginActive('satisfaction')`,
  vérifié côté serveur avant même de rendre le template), pas une case qui ne ferait rien.
  Plugin installé et activé en réel sur l'instance de test (marketplace débloqué), schéma de ses
  tables (`glpi_plugin_satisfaction_surveys`/`surveyquestions`) lu directement via `DESCRIBE` avant
  d'écrire le builder, écrit directement dans ces tables via `$DB` plutôt que d'instancier les
  classes PHP du plugin tiers (pas de dépendance dure vers un plugin qui peut ne pas être installé,
  et hors du périmètre couvert par PHPStan). Vérifié en réel : activé/désactivé le plugin tiers pour
  confirmer que la section apparaît/disparaît correctement, soumission complète créant la bonne
  enquête + les 3 questions avec les bons types/échelles, resoumission idempotente.

### Documentation
- ROADMAP.md : recherche sur 8 plugins tiers proposés par l'utilisateur (PDF, Used items export,
  More satisfaction, VIP, Oauth IMAP, Data Injection, Tag, Carbon), vérifiés en direct sur le
  marketplace natif. Correction : le plugin "Tag" natif est un système de tags génériques, pas de
  l'impression d'étiquettes, le vrai candidat est "QR Code Label". Vérifié que remise-glpi n'a pas
  déjà de fonctionnalité d'étiquette. Ajout aussi du nettoyage du dépôt (code mort, fichiers
  inutilisés) à la liste des chantiers.

### Fixed
- 3 PR Dependabot passées en revue (bumps de SHA d'actions GitHub épinglées) : #39 mergée. #40/#41
  approuvées mais laissées ouvertes, le jeton `gh` de cette session n'a pas le scope `workflow`
  requis pour merger une PR modifiant `.github/workflows/*.yml`.

## [0.52.0] - 2026-08-14

### Added
- `CountryHolidayBuilder` (nouveau), étape "Lieux" : crée les jours fériés natifs GLPI (`Holiday`)
  des pays saisis sur les adresses de la wizard (hors France, déjà couverte à l'étape Calendrier).
  Source réelle : l'API publique gratuite Nager.Date, vérifiée en direct avant construction (vrais
  jours fériés allemands actuels retournés). Seulement les jours fériés à date fixe, déterminé
  empiriquement en comparant deux années consécutives, même simplification déjà appliquée à la
  France (`Holiday.is_perpetual` ne gère pas les dates mobiles type Pâques). Filtre aussi sur le
  champ `global` de l'API pour exclure les jours fériés régionaux (confirmé en réel pour
  l'Allemagne : "Heilige Drei Könige"/"Mariä Himmelfahrt" ne sont pas fériés dans tout le pays).
  ~25 pays reconnus (noms français/anglais courants), un pays non reconnu ou non couvert par le
  service est simplement ignoré, rien n'est inventé. Les jours fériés créés ne sont pas rattachés
  automatiquement à un calendrier (aucun moyen fiable de savoir depuis les données du plugin à quel
  calendrier un pays donné devrait s'appliquer), à faire par l'admin dans Configuration >
  Calendriers une fois créés. Toggle dédié (`country_holidays_enabled`), activé par défaut.

## [0.51.0] - 2026-08-14

### Added
- `AssetTypeBuilder` étendu de 6 à 14 catégories : Racks (serveur 19″, réseau, ouvert), PDU
  (basique, mesuré, commuté, commuté+mesuré, classification standard du secteur), Certificats
  (SSL/TLS, signature de code, client, S/MIME), Disques durs (HDD, SSD SATA, SSD NVMe, hybride
  SSHD), Batteries (Li-ion, Li-Po, NiMH, plomb-acide), Boîtiers (tour, rack-mount, SFF, AIO),
  Câbles (Ethernet Cat5e/6/6a, fibre optique, alimentation, USB), Cartouches d'impression (toner,
  encre, tambour, kit de maintenance), 33 nouveaux types, 61 au total sur les 14 tables. Icônes
  optionnelles incluses. Racks/PDU/Certificats sont scopés par entité (racine + récursif),
  confirmé via `DESCRIBE` que ces 3 tables ont bien les colonnes `entities_id`/`is_recursive`,
  contrairement aux 11 autres.
- `Enclosure` (Châssis), candidat listé dans l'audit précédent, confirmé sans table `Type` du tout
  dans GLPI (`glpi_enclosuretypes` n'existe pas), écarté du périmètre, pas juste différé.

### Added
- `AssetTypeBuilder` (nouveau) : crée des types courants pour les 6 catégories de matériel déjà
  couvertes par `ManufacturerBuilder`/`FieldUnicityBuilder`, Ordinateurs (bureau, portable,
  serveur, mini PC, tablette), Écrans (LCD/LED, tactile, vidéoprojecteur), Matériel réseau (switch,
  routeur, pare-feu, point d'accès Wi-Fi, répartiteur de charge), Périphériques (clavier, souris,
  webcam, casque, station d'accueil, scanner, disque externe), Téléphones (smartphone, fixe, DECT,
  softphone), Imprimantes (laser, jet d'encre, multifonction, étiquettes). Les 6 tables natives
  confirmées vides sur une instance fraîche. Icônes optionnelles (`asset_type_icons_enabled`), même
  mécanisme que les autres intitulés à icônes de ce plugin. Activé par défaut.
- Sur les ~30 tables natives "Types" vides identifiées lors de l'audit précédent, seules ces 6 sont
  traitées dans cette passe (les mêmes déjà couvertes par fabricants/unicité), le reste (Racks,
  PDU, Cluster, DatabaseInstance, DeviceSensor...) nécessite sa propre recherche de contenu par
  itemtype avant d'être seedé, volontairement pas traité d'un bloc. `AgentType` et
  `Assets_AssetType` exclus délibérément (le premier est auto-créé par GLPI lui-même à la première
  connexion d'un agent d'inventaire réel, le second dépend d'une définition d'actif personnalisée
  que l'admin doit créer avant qu'il ait un sens).

### Added
- `LineOperatorBuilder` (nouveau) : crée les 4 grands opérateurs mobiles français (Orange, SFR,
  Bouygues Telecom, Free) dans `LineOperator`, natif GLPI, vide par défaut. France-first,
  assumé, un opérateur télécom n'a de sens que dans un pays donné, contrairement à un fabricant
  matériel mondial. MCC/MNC réels renseignés (208 + un par opérateur, recoupés sur 3 sources
  indépendantes), activé par défaut.

### Fixed
- Bug réel trouvé pendant la vérification de `LineOperatorBuilder` : `glpi_lineoperators` a un
  index `UNIQUE(mcc, mnc)`, et GLPI met `0` par défaut (pas `NULL`) sur ces champs entiers quand ils
  ne sont pas fournis à `add()`, sans les renseigner explicitement, seul le premier opérateur était
  créé, les 3 suivants étaient silencieusement rejetés par la contrainte d'unicité (0/0 en
  doublon), sans aucune erreur visible dans le message de succès du wizard ni dans les logs GLPI.
  Uniquement repéré en comptant les lignes en base après soumission.

### Added
- `MarketplaceBuilder` (nouveau), étape "Réglages généraux GLPI" : champ pour saisir une clé
  d'enregistrement GLPI Network (au moins gratuite), écrite directement dans la config native GLPI
  (`\Config::setConfigurationValues('core', ['glpinetwork_registration_key' => ...])`, le mécanisme
  exact de la page native "Enregistrement", jamais dupliquée dans la table de ce plugin, qui n'a
  aucun chiffrement au niveau champ contrairement au stockage natif via `GLPIKey`). Sans cette clé,
  le marketplace natif de GLPI reste vide.
- Panneau "plugins recommandés" (informationnel, pas d'installation automatique) : `remise-glpi`
  (l'un des plugins sœurs, absent du marketplace natif, lien GitHub direct), `Escalade` (clé
  marketplace confirmée `escalade`) et `One-Time Secret` (clé confirmée `onetimesecret`, vérifiée
  en direct sur le marketplace natif, différente du nom du dépôt GitHub `one-timesecret`).
  Installation volontairement laissée à l'admin (un clic dans Configuration > Plugins > Marketplace
  une fois la clé renseignée) plutôt qu'automatisée depuis ce wizard, télécharger/exécuter du code
  tiers est une catégorie de risque différente du reste de ce plugin.

## [0.47.0] - 2026-08-13

### Added
- `FieldUnicityBuilder` étendu de 6 à 12 règles : ajout de Racks, Châssis (Enclosure), PDU
  (mêmes raisons que les 6 types matériel initiaux, infrastructure physique sérialisée),
  Licences logicielles (le champ `serial` y est la clé de licence, un doublon signifie presque
  toujours une double saisie de la même licence), Certificats (numéro de série X.509) et Cartes SIM
  (ICCID). Confirmé via `information_schema` sur une instance réelle que chacun a bien sa propre
  colonne `serial` (`Cluster`, lui aussi éligible côté GLPI, n'en a pas, écarté).
- `RSSFeedBuilder` (nouveau) : ajoute le flux RSS des avis de sécurité CERT-FR (ANSSI,
  `https://www.cert.ssi.gouv.fr/feed/`, vérifié en direct, un vrai flux actif, pas une URL
  devinée), visible dans Outils > Flux RSS pour toute l'instance (`Entity_RSSFeed`, entité racine +
  récursif). Toggle dédié (`rss_feeds_enabled`), activé par défaut (même socle que le reste du
  wizard depuis v0.46.0). Le nom/la description du flux sont récupérés automatiquement par GLPI lui-
  même au moment de la création (fetch live du flux), pas besoin de les coder en dur.

## [0.46.0] - 2026-08-13

### Changed
- La quasi-totalité des cases "Activer" du wizard passent à cochées par défaut (opt-out plutôt
  qu'opt-in), même raisonnement que les icônes/l'assistant d'adresse, étendu à tout ce qui était
  déjà considéré "bonne pratique universelle" par les profils prédéfinis
  (`ConfigurationProfile::getSuggestedDefaults()`) mais pas encore par le point de départ brut
  (`Config::getDefaults()`, utilisé par le profil "Personnalisé"). Restent décochées par défaut,
  seule exception délibérée : la personnalisation graphique (couleur/logo/palette/e-mails), un
  changement visuel de toute l'instance sans donnée admin réelle (couleur/logo) à appliquer, déjà
  volontairement dépriorisée (étape 17/18, cf. v0.42.0).
- `FieldUnicityBuilder` (v0.43.0) fait désormais partie de ce socle par défaut également.

### Fixed
- `ManufacturerDictionaryBuilder` : ajout des variantes manquantes sur 3 fabricants déjà couverts
  (Acer, Cisco, Samsung) et couverture de 9 fabricants canoniques qui n'avaient encore aucune règle
  (Fortinet, Logitech, Oracle, Red Hat, HPE Aruba, Ubiquiti, Netgear, Canon, Brother, QNAP, Jabra,
  Poly, APC, Eaton), les 29 fabricants canoniques ont maintenant une règle de normalisation.
  Plusieurs variantes confirmées via un vrai export `Manufacturer` d'une instance GLPI réelle
  (glpi-agent), pas juste une recherche générique. Un second passage sur un fabricant déjà couvert
  ajoute désormais les variantes manquantes à la règle existante au lieu de l'ignorer entièrement ,
  un admin qui remet à jour le plugin après cette correction en bénéficie aussi, pas seulement une
  installation neuve.

## [0.45.0] - 2026-08-13

### Changed
- L'assistant d'adresse (suggestions de rue Nominatim pendant la saisie, étape 3) passe lui aussi
  de désactivé à activé par défaut, même raisonnement que les icônes (v0.44.0) : réversible,
  bénéfice systématique, coche toujours visible pour le désactiver si l'envoi de l'adresse en
  cours de saisie à un service externe (OpenStreetMap Nominatim) pose problème. Texte d'aide mis à
  jour en conséquence.

## [0.44.0] - 2026-08-13

### Changed
- Les 17 cases "Ajouter des icônes" du wizard (catégories, statuts, support N1-N3, fabricants,
  raisons d'attente, catégories d'utilisateur, gabarits de tickets/tâches/solutions/suivis/
  validations/changements-problèmes, gestion documentaire, évènements de planning, types de
  projet/tâche de projet) sont désormais **cochées par défaut**, retour utilisateur direct après
  usage réel du wizard. Auparavant décochées par défaut (opt-in), l'admin devait les activer une
  par une malgré leur coût nul et leur bénéfice systématique (repérage visuel immédiat dans les
  listes déroulantes). Reste désactivable individuellement à tout moment ; aucun changement pour
  les instances déjà configurées (seul le point de départ d'une instance neuve change).

## [0.43.0] - 2026-08-13

### Added
- `FieldUnicityBuilder` (nouveau) : interdit les numéros de série en double sur les six types
  d'actifs matériel sérialisables (Ordinateurs, Écrans, Matériel réseau, Périphériques, Téléphones,
  Imprimantes) via `FieldUnicity`, native GLPI, vide par défaut. Un numéro de série vide n'est
  jamais traité comme un doublon (confirmé dans `CommonDBTM::checkUnicity()`). Règle unique par
  type, entité racine + `is_recursive` (s'applique à toute l'instance, pas de variante par
  site/client pertinente ici). Toggle dédié (`field_unicity_enabled`), désactivé par défaut. Audit
  préalable confirmé faisable : `FieldUnicity::$can_be_translated` est `false` dans le cœur GLPI,
  donc pas de case à cocher icônes (les lignes `DropdownTranslation` ne seraient jamais lues).

## [0.42.0] - 2026-08-13

### Changed
- Réordonnancement complet des 18 étapes de l'assistant pour un parcours plus logique, suite à un
  retour utilisateur direct après usage réel (« on ne m'a pas demandé les lieux »). L'étape "Lieux"
  était noyée parmi huit interrupteurs de l'étape "Général & Outils" (position 15/17) ; elle devient
  une étape autonome (3/18), juste après "Entités" dont elle dépend directement. "Personnalisation
  graphique" (couleur/logo), jugée non prioritaire par l'utilisateur, passe de l'étape 9 à l'étape
  17 (juste avant le Récapitulatif). Les autres étapes réordonnées en conséquence : structure →
  temps/SLA → contenu métier ITIL → droits/réglages → bibliothèques transverses → esthétique →
  validation finale.
- Titres d'étape découplés du numéro (`Étape {{ N }} : {{ Sujet }}`) : le numéro est un entier Twig
  brut, le sujet une chaîne traduite stable et indépendante de sa position, un futur
  réordonnancement n'exigera plus de nouvelles traductions par étape déplacée.
- `docs/TUTORIAL.md` et ses 18 captures d'écran repris intégralement pour refléter le nouveau
  parcours.

## [0.41.0] - 2026-08-13

### Added
- `UserCategoryBuilder` (nouveau) : 6 catégories d'utilisateur génériques (Employé, Prestataire
  externe, Stagiaire, Alternant, Intérimaire, Consultant) dans `UserCategory`, vide par défaut sur
  GLPI. Confirmé un vrai usage avant de construire : champ importable depuis un attribut LDAP
  (`AuthLDAP::category_field`), utilisé en critère de ciblage de notification
  (`NotificationTargetCommonITILObject`) et en axe de statistiques (`Stat.php`), indépendant des
  profils/droits GLPI.

## [0.40.0] - 2026-08-13

### Added
- `EntityAddressBuilder` (nouveau) : complète aussi l'adresse native de chaque entité
  (`glpi_entities`, onglet "Adresse" natif, propre carte Leaflet), un mécanisme entièrement
  distinct de `Location`. Réutilise l'adresse déjà saisie dans le panneau "Lieux" de chaque entité
  (pas de double saisie) ; ajoute seulement téléphone/fax/site web/e-mail, des champs propres à la
  fiche entité sans équivalent sur `Location`. Toggle dédié (`entity_native_address_enabled`),
  désactivé par défaut.

## [0.39.0] - 2026-08-13

### Added
- Lieux enfants arbitraires : `glpi_locations` a son propre arbre indépendant de l'arborescence
  d'entités (`locations_id` auto-référencé), un même site peut avoir plusieurs niveaux imbriqués
  (Bâtiment > Étage > Salle) sans rapport avec la structure d'entités. Chaque panneau "Ajouter une
  adresse" (étape 15) propose désormais un éditeur récursif identique à celui de l'arborescence
  d'entités (étape 2) : ajout/retrait de lieux enfants à profondeur arbitraire, chacun avec son
  propre nom + adresse/code postal/ville/région/pays. `LocationBuilder` les crée toujours (contra-
  irement aux entités : ajouter un lieu enfant est déjà le geste explicite qui justifie sa création),
  rattachés à l'entité du panneau parent, imbriqués sous le lieu de cette entité si elle en a un, ou
  directement sous la racine sinon, même règle de compression déjà en place pour l'arbre d'entités.

## [0.38.0] - 2026-08-13

### Added
- `RequestTypeTranslationBuilder` (nouveau) : traduit les 6 « Sources des demandes » natives de
  GLPI (`RequestType`) dans les 5 langues du plugin. Confirmé un vrai manque en lisant l'installeur
  de GLPI lui-même (`install/empty_data.php`) : ces 6 valeurs (`Helpdesk`/`E-Mail`/`Phone`/`Direct`/
  `Written`/`Other`) sont des chaînes anglaises codées en dur, jamais passées par `__()`, identiques
  quelle que soit la langue choisie à l'installation, et sans ligne `DropdownTranslation`
  (confirmée absente), toute session non anglaise les voit telles quelles. Ne crée jamais ces 6
  lignes (déjà natives, confirmées suffisantes dans un audit précédent), traduit uniquement ce qui
  existe déjà, trouvé par recherche de nom.

## [0.37.0] - 2026-08-13

### Changed
- Manifeste (`configurationglpiauto.xml`) : `<state>` passe de `dev` à `stable`, décision
  utilisateur, dernier prérequis marketplace pour ce dépôt (36 versions livrées, suite qualité
  verte à chaque livraison, vérifié en réel sur GLPI 11.0.8 à chaque fonctionnalité).

### Documentation
- ROADMAP.md : idée « actifs personnalisés » (`Glpi\Asset\AssetDefinition`) confirmée et débloquée
  après vérification directe dans le code source de GLPI 11.0.8 réel, aucun changement de code.

## [0.36.0] - 2026-08-13

Refonte de l'étape Lieux suite à un retour utilisateur direct sur v0.33.0/v0.35.0 en usage réel
("tu met les entité dans les lieu, mais s'en ai pas, par contre faire en sorte que l'on puisse
saisir ou non une adresse pour chaque entité et sous entité" ; "pour les lieux on pourrais leur
proposer de mettre un alias" ; "faut que l'on puisse remplir tout les champs natif de glpi").

### Changed
- **`LocationBuilder` ne mirror plus systématiquement toute l'arborescence d'entités.** Avant : un
  `Location` était créé pour CHAQUE entité/sous-entité de l'arbre, avec adresse possible seulement
  sur les nœuds racine, même les départements internes sans adresse propre finissaient en Lieux.
  Maintenant : un `Location` n'est créé QUE là où l'admin a effectivement saisi quelque chose, à
  N'IMPORTE quel niveau de l'arbre (pas seulement les nœuds racine). Un nœud sans donnée n'a aucun
  Lieu, ses descendants, s'ils en ont, se rattachent au plus proche ancêtre qui a un Lieu (ou à la
  racine s'il n'y en a aucun), sans niveau vide intercalé.
- L'étape 15 (Lieux) affiche désormais l'arborescence complète (tous niveaux, pas seulement les
  entités racine), avec un bouton « + Ajouter une adresse » repliable par nœud plutôt que des
  panneaux fixes uniquement sur les clients/sites de premier niveau.

### Added
- Tous les champs natifs de `glpi_locations` sont désormais saisissables, pas seulement adresse/
  code postal/ville/pays : `code`, `alias`, `commentaire`, `état/région` (distinct du pays),
  `bâtiment`, `pièce`, et `altitude`. Nominatim peut suggérer adresse/code postal/ville/état/pays/
  latitude/longitude ; le reste (code, alias, commentaire, bâtiment, pièce, altitude, aucun
  service de géocodage ne fournit l'altitude) reste toujours en saisie manuelle, comme sur le
  formulaire natif de GLPI.

### Fixed
- Bug trouvé pendant cette refonte, avant mise en ligne : le validateur de coordonnées GPS
  (`sanitizeCoordinate()`) limitait le nombre de chiffres avant la virgule à 3, correct pour
  latitude/longitude, mais rejetait toute altitude à 4 chiffres (un site de montagne à 2000m,
  par exemple). Corrigé en ne bornant que par la plage (`$max`), pas par la forme de la chaîne.

## [0.35.0] - 2026-08-13

Suite de l'assistant d'adresse (v0.33.0) : coordonnées GPS + deux vrais bugs remontés par
l'utilisateur en testant la fonctionnalité en réel.

### Added
- Coordonnées GPS (`glpi_locations.latitude`/`longitude`, colonnes natives GLPI jamais utilisées
  jusqu'ici) : récupérées automatiquement depuis Nominatim (une suggestion de rue choisie les
  écrase toujours ; le centroïde d'un code postal ne les remplit que si rien n'est déjà saisi),
  champs restant éditables à la main sinon.

### Fixed
- **"si je tape une adresse il complete ou sugère... il me propose des chose qui ne sont pas a
  paris"**, la recherche de rue en texte libre ("avenue") n'était jamais restreinte à la
  ville/pays déjà saisis, remontant des résultats partout en France (même bug déjà corrigé pour le
  code postal seul en v0.33.0, pas encore appliqué ici). Corrigé en passant `town`/`country` à
  `ajax/geocode.php`, qui bascule alors sur le mode de recherche *structurée* de Nominatim
  (`street`+`city`+`country` séparés) plutôt qu'une recherche libre sur tout le pays.
- **"pas hyper lisible"**, la liste de suggestions utilisait `list-group`, sans fond opaque
  propre : le texte se superposait visuellement aux champs code postal/ville/pays et aux bascules
  en dessous (confirmé sur une vraie capture d'écran). Corrigé en réutilisant `dropdown-menu`
  (Bootstrap/Tabler, fond/bordure/ombre déjà corrects nativement) à la place.
- **Bug latent trouvé pendant cette même correction, avant toute mise en ligne** : `dropdown-menu`
  est masqué par sa propre règle CSS (`display: none`, normalement levée par le composant JS
  Bootstrap natif, non utilisé ici), `suggestions.style.display = ''` retombait donc sur cette
  règle et gardait la liste invisible même une fois remplie de vrais résultats. Corrigé en forçant
  `'block'` plutôt qu'une chaîne vide. Trouvé en vérifiant l'état réel du DOM après une recherche,
  pas juste en relisant le code.

## [0.34.0] - 2026-08-13

Modèles de projet pré-structurés, dernier chantier ouvert du sixième audit (v0.26.0) : GLPI
permet de sauver un projet comme "modèle" et d'en recréer un nouveau à partir de lui, mais le
plugin n'en fournissait aucun.

### Added
- `ProjectTemplateBuilder` (nouveau) : deux vrais `Project` marqués `is_template=1` avec leurs
  `ProjectTask` déjà rattachées, « Déploiement standard » (6 étapes, cadrage → clôture) et
  « Projet interne, cycle court » (3 étapes, réutilise les mêmes jalons que la bibliothèque
  `ProjectTaskTemplateBuilder`). Confirmé en lisant le code source de GLPI plutôt que supposé :
  `Project` utilise le mécanisme de gabarit générique `CommonDBTM`
  (`is_template`/`template_name`), et `Project::getCloneRelations()` inclut explicitement
  `ProjectTask::class`, le sélecteur de gabarit que `CommonDBTM` affiche déjà nativement sur
  "+ Nouveau" clone donc automatiquement les tâches liées, sans rien à construire côté UI.
- Pas de bascule "icônes" ici contrairement à la plupart des autres constructeurs de ce plugin :
  vérifié dans le code de GLPI que `Project` n'est pas un `CommonDropdown` et que
  `DropdownTranslation::getTranslatedValue()` n'est jamais appelé ni pour son nom ni pour son
  sélecteur de gabarit (qui affiche `template_name` directement), un appel à
  `Translations::applyIcon()` aurait écrit des lignes que rien ne lit jamais. L'icône est donc
  simplement intégrée au nom du modèle.

### Verified
- Vérifié en réel (Playwright, pas de mock) contre le vrai flux natif de GLPI : ouverture de
  `project.form.php?id=<modèle>&withtemplate=2`, formulaire pré-rempli depuis le modèle,
  enregistrement d'un nouveau projet réel, les 6 tâches du modèle « Déploiement standard » sont
  apparues automatiquement sur le nouveau projet, aucune action supplémentaire nécessaire.

## [0.33.0] - 2026-08-13

Assistant d'adresse interactif pour l'étape Lieux, demandé explicitement par l'utilisateur
("les adresse on a dit un truc interractif, comme pour les site internet ou tu commence a taper
ta rue il la sugère, idm tu met le code postal tu a la ville"), cadré dans la v0.32.0 (recherche
API dans ROADMAP.md), construit ici.

### Added
- `ajax/geocode.php` (nouveau) : proxy serveur vers un service compatible Nominatim (OpenStreetMap
  Nominatim public par défaut, endpoint admin-configurable pour une instance auto-hébergée ou
  LocationIQ/OpenCage). Proxifié plutôt qu'un appel direct depuis le navigateur pour deux raisons
  réelles : un `fetch()` navigateur ne peut pas fixer de `User-Agent` (exigé par la politique
  d'usage de Nominatim), et l'endpoint cible est lu exclusivement depuis la config stockée
  côté serveur (jamais depuis la requête du client) pour fermer tout SSRF. Utilise
  `Toolbox::getGuzzleClient()` (cœur GLPI) pour respecter le proxy sortant déjà configuré par
  l'admin GLPI.
- `Config::location_geocoding_enabled`/`location_geocoding_endpoint` (nouveaux réglages) : bascule
  d'activation (opt-in réel, rien n'est envoyé au service tiers tant qu'elle n'est pas cochée dans
  le navigateur de l'admin) et endpoint avancé, validé côté serveur (`https://` uniquement).
- `LocationBuilder::build()` accepte désormais des données d'adresse par entité de premier niveau
  (rue/code postal/ville/pays), écrites sur le `Location` racine de chaque site, jamais propagées
  aux lieux enfants, une adresse décrit un site, pas chaque service qui y est nichée.
- Étape 15 (Lieux) : panneau par site avec autocomplétion de rue (saisie → suggestions Nominatim,
  débouncée 400 ms) et remplissage automatique de la ville à partir du code postal (déclenché à la
  sortie du champ, jamais s'il y a déjà une ville saisie à la main).

### Fixed
- Deux problèmes réels trouvés lors de la vérification en direct (Playwright + vraie instance
  Nominatim), avant toute mise en ligne :
  - Le proxy refusait toute requête tant que `location_geocoding_enabled` n'était pas déjà
    enregistré en base, ce qui bloquait systématiquement le tout premier essai de l'assistant
    pendant l'assistant lui-même (rien n'est encore enregistré avant de cliquer sur "Terminer").
    L'opt-in réel est la case cochée dans le navigateur à l'instant T (seule condition qui
    déclenche réellement un appel côté JS) ; la persistance en base n'apportait aucune protection
    supplémentaire au-delà du droit déjà vérifié par `Session::checkRight()`.
  - Une recherche par code postal seul est ambiguë à l'échelle mondiale (« 69001 » correspond à la
    fois à Lyon et à un quartier de Zaporijjia, Ukraine, confirmé en réel) et ce résultat écrasait
    la ville sans relecture possible par l'admin. Corrigé en associant systématiquement un pays à
    la recherche : celui déjà saisi par l'admin, ou « France » par défaut (même logique que les
    jours fériés français déjà codés en dur ailleurs dans le plugin).

## [0.32.0] - 2026-08-13

Traduction complète du contenu des gabarits (demandé explicitement : "tout sans exception") et
dictionnaire de normalisation des fabricants.

### Added
- `Translations::applyContent()` (nouveau) : même mécanisme `DropdownTranslation` que
  `applyIcon()`, sur le champ `content` cette fois. Les 18 gabarits de suivi/tâche/solution
  (`FollowupLibraryBuilder`/`SolutionLibraryBuilder`/`TaskTemplateBuilder`) ont désormais leurs 4
  traductions, salutation Twig incluse ("Bonjour" → "Hello"/"Hallo"/"Buongiorno"/"Hola",
  itemtype-aware comme la v0.27.0). Vérifié en réel : une session anglaise reçoit "Hello glpi," et
  le corps traduit en appliquant un gabarit à un vrai ticket.
- `ManufacturerDictionaryBuilder` (nouveau) : 15 règles `RuleDictionnaryManufacturer` normalisant
  les variantes de nom des plus grands fabricants (« Hewlett-Packard », « HP Inc. » → « HP »...).
  Ne contredit pas le rejet précédent des dictionnaires logiciel/matériel (variantes propres à
  chaque organisation, indevinables) : les variantes des grands fabricants sont documentées et
  stables, écrites sans avoir besoin de l'inventaire réel d'une organisation. Vérifié avec l'outil
  natif de test de règle de GLPI (`front/rule.test.php`).

## [0.31.1] - 2026-08-13

### Fixed
- **Régression réelle introduite par la v0.31.0**, trouvée en relisant le code avec un œil
  critique juste après l'avoir livré (pas signalée par l'utilisateur cette fois) :
  `NotificationBrandingBuilder` n'écrivait qu'une ligne `language=''` par gabarit, GLPI résout
  pourtant le contenu par la langue du *destinataire*
  (`NotificationTemplate::getByLanguage()`, `WHERE language IN ($langue_destinataire, '')`), donc
  tous les destinataires auraient reçu les libellés en français codés en dur, quelle que soit leur
  langue GLPI, contredisait directement le travail de traduction 5 langues livré juste avant.
  Corrigé : une ligne par langue (fr_FR/en_GB/de_DE/it_IT/es_ES), `''` servant à la fois de repli
  universel et de contenu français (même convention que `locales/fr_FR.po`). Vérifié en base :
  les 4 gabarits ont chacun leurs 5 lignes avec un contenu réellement différent par langue.

## [0.31.0] - 2026-08-13

Habillage HTML des e-mails de notification, à partir d'un vrai jeu d'e-mails de production
audité (couleur/logo déjà calculés par `BrandingBuilder`, balises GLPI natives vérifiées une par
une dans le code source plutôt que devinées).

### Added
- `NotificationBrandingBuilder` (nouveau) : remplace le modèle de notification GLPI par défaut
  (partagé nativement par tous les évènements ticket, confirmé en base : `new`/`update`/`solved`/
  `add_followup` pointent tous vers le même template id) par un modèle HTML dédié et coloré pour
  chacun de ces 4 évènements, avec le logo de l'entité racine s'il existe. Idempotent via un
  marqueur HTML (pas le pattern habituel "la ligne existe déjà, ne rien faire" : ceci *modifie* une
  ligne native, donc un e-mail modifié à la main ensuite n'est plus jamais réécrit par une
  réexécution de l'assistant).
- Manifeste marketplace (`configurationglpiauto.xml`) : `<screenshots>` renseigné (6 captures),
  différé de la v0.29.0 pour ne pas casser la vérification CI officielle GLPI (les captures
  n'existaient pas encore sur `main` au moment de cette PR).

### Fixed
- `README.md` : bandeau et liste "Fonctionnalités" jamais mis à jour depuis la toute première
  version du projet (2026-08-10, avant le vrai travail), signalé par l'utilisateur, qui a
  remarqué l'absence d'une fonctionnalité ("assistant intelligent de création des lieux avec
  géocodage") jamais réellement construite (`LocationBuilder` fait un miroir simple de
  l'arborescence d'entités, par choix, jamais un assistant de géocodage). En creusant, deux
  autres items listés ("Mode Audit", "Blueprints") sont aussi de purs items `[ ]` non cochés du
  ROADMAP, jamais livrés. Liste réécrite pour refléter ce qui est réellement livré, ancre
  "Utilisation" du sommaire réparée (menait nulle part, la section n'avait jamais été écrite).
- `Installer.php` : la migration d'ajout de colonne pour `notification_branding_enabled` manquait
  sur le chemin de mise à jour (ajoutée seulement au `CREATE TABLE` d'une install neuve), trouvé
  en testant en réel (colonne absente après réinstallation), même classe de bug que celle déjà
  documentée pour d'autres colonnes plus tôt dans le projet.

Vérifié de bout en bout en conditions réelles : gabarits créés, évènements réassignés en base,
idempotence confirmée (resoumission → 0 modèle réécrit, hash de contenu identique), et un vrai
ticket créé pour confirmer que la notification en file d'attente contient bien le HTML habillé
avec les balises GLPI correctement substituées (titre, contenu, aucune balise `##ticket.xxx##`
laissée non résolue).

## [0.30.1] - 2026-08-12

### Fixed
- **Régression réelle introduite par la v0.30.0**, signalée par l'utilisateur (capture d'écran
  montrant un mélange de langue) : l'interface du wizard s'affichait en anglais pour les
  utilisateurs francophones. Cause : `Plugin::loadLang()` (core GLPI) ne se rabat pas sur le texte
  brut du `msgid` quand aucun `.mo` n'existe pour la langue de session, il descend jusqu'à
  `en_GB.mo` en dernier recours. Comme `locales/fr_FR.mo` n'existait pas (hypothèse de départ
  erronée : "le français est déjà le texte source, inutile de le compiler"), toute session en
  `fr_FR` recevait silencieusement la traduction anglaise. Corrigé en ajoutant
  `locales/fr_FR.{po,mo}` (mapping identité, `msgid` = `msgstr`, même pattern que remise-glpi).
  Revérifié en réel dans les 5 langues (fr_FR inclus) après correctif, plus de mélange.

## [0.30.0] - 2026-08-12

Traduction complète de l'interface du wizard (en_GB/de_DE/it_IT/es_ES), dernier prérequis avant
soumission à plugins.glpi-project.org.

### Added
- `locales/{en_GB,de_DE,it_IT,es_ES}.{po,mo}` (nouveau) : les 318 chaînes `__()`/`_n()` du domaine
  `configurationglpiauto` (templates, builders, `front/`, `setup.php`) traduites dans les 4 langues
  déjà utilisées pour les traductions de données. Aucun changement de code nécessaire, GLPI charge
  automatiquement un dossier `locales/` par convention (`Plugin.php`, confirmé en lisant le core).
- Manifeste : langues de_DE/it_IT/es_ES déclarées (ajoutées v0.26.0) désormais réellement honorées
  par l'interface, pas seulement les traductions de données.

Vérifié en conditions réelles sur l'instance de test : bascule de langue testée pour les 4 langues,
aucune régression, aucun caractère mal encodé. Limite connue, hors périmètre gettext : les noms et
descriptions des 4 profils prédéfinis (`ConfigurationProfile`) restent en français, ce sont des
données en base au moment de l'installation, pas des chaînes `__()`.

### Removed
- `.github/workflows/locales-sync.yml` : infrastructure vestige jamais fonctionnelle (dépend de
  Transifex, jamais configuré, pas de secret `TRANSIFEX_TOKEN`, et référence un `hook.php` qui
  n'existe pas dans ce dépôt). Filtrée sur `locales/**`, elle ne s'était jamais déclenchée avant
  que ce dossier existe ; désormais qu'il existe, elle échouait sur chaque PR touchant les
  traductions sans que ça n'ait de sens de la corriger, pas l'infrastructure réellement utilisée
  ici (`.po`/`.mo` gérés manuellement).

## [0.29.0] - 2026-08-12

Documentation utilisateur : tutoriel avec capture d'écran de chaque étape de l'assistant.

### Added
- `docs/TUTORIAL.md` (nouveau) : parcours des 17 étapes de l'assistant, une capture d'écran réelle
  par étape (profil "Plusieurs sites ou services"), lié depuis le README.

Le `<screenshots>` du manifeste marketplace sera renseigné dans un correctif séparé une fois ces
images réellement présentes sur `main`, la CI officielle GLPI (`plugin-ci-workflows`) vérifie que
chaque URL de capture résout, contrairement à `download_url` qu'elle tolère en 404 tant que la
release n'est pas encore publiée ; référencer des captures qui n'existent pas encore sur `main`
aurait fait échouer la CI de cette PR.

## [0.28.0] - 2026-08-12

Catalogue de services étoffé (suite du sixième audit).

### Added
- `ServiceCatalogBuilder` : 27 nouveaux services (23 → 50), tous ancrés sur des sous-catégories
  réelles de `CategoryBuilder` (aucun chemin inventé, vérifié en base après resoumission, 50
  services créés, aucun ignoré silencieusement pour cause de chemin introuvable). Couvre
  notamment les 4 branches qui n'avaient encore aucun service (Administratif/Juridique/Finance,
  Communication & Marketing, Qualité/QHSE/Conformité, Maintenance Industrielle & Technique) et
  étoffe les branches existantes trop réduites (Bâtiment, Flotte, RH, Achats, Sécurité, Services
  Généraux : 1 à 3 services chacune auparavant).

## [0.27.0] - 2026-08-12

Sixième audit (module Projets + points transverses) : préparation à la publication sur
plugins.glpi-project.org, et variables Twig dans les gabarits de suivi/solution. Voir
`ROADMAP.md` pour le détail complet de l'audit.

### Added
- `FollowupLibraryBuilder`/`SolutionLibraryBuilder` : les 15 gabarits utilisent désormais le
  moteur Twig sandboxé natif de GLPI (`Glpi\ContentTemplates\TemplateManager`, disponible depuis
  la 10.0 sur les gabarits de suivi/tâche/solution) pour une salutation personnalisée
  (`Bonjour <nom>,` via `{{ requesters|first.fullname }}`, avec repli sur "Bonjour," si aucun
  demandeur), compatible Ticket/Change/Problem (le nom de variable racine change selon le type,
  géré via `itemtype`). Vérifié en conditions réelles (ticket réel + Change réel créés pour
  l'occasion) que le rendu est correct dans les deux cas.
- Manifeste (`configurationglpiauto.xml`) : ajout de `<download_url>` par version (absent
  jusqu'ici, la marketplace n'avait rien à proposer en téléchargement), déclaration de 3 langues
  supplémentaires (de_DE/it_IT/es_ES) en plus de fr_FR/en_GB.

### Fixed
- `SolutionLibraryBuilder` : les 2 gabarits "Sécurité" référençaient déjà `{{ ticket.solvedate }}`
  en dur alors que leur `SolutionType` est aussi sélectionnable sur un Change
  (`is_change=1`), où `ticket` n'existe pas, et le filtre Twig `date` traite un input
  indéfini comme "maintenant", affichant silencieusement la date du jour au lieu de la vraie date
  de résolution. Rendu itemtype-aware comme le reste de ce changement.

## [0.26.0] - 2026-08-12

Règles de droits LDAP par fonction/département, en complément de la règle par site existante.
Cadrage confirmé avec l'utilisateur : intégré à l'étape 12 existante (« Droits LDAP »), pas une
nouvelle étape séparée.

### Added
- Étape 12 (Droits LDAP) : liste répétable optionnelle de règles fonction/département, un nom de
  groupe AD/LDAP et un profil natif, indépendant du site de l'utilisateur (ex. le groupe "Finance"
  reçoit toujours tel profil, quel que soit son site). Chaque paire devient une `RuleRight` GLPI
  distincte qui n'agit que sur le profil (aucune action `entities_id`), confirmée en base comme
  s'accumulant avec les règles par site déjà générées plutôt que les remplacer (GLPI ne s'arrête
  pas à la première règle qui matche).
- `RuleRightBuilder::buildFunctionRights()` (nouveau) et `Config::getLdapFunctionRights()`/
  `sanitizeLdapFunctionRights()` (validation : groupe non vide, profil parmi les profils natifs
  existants).
- Colonne `ldap_function_rights` (texte JSON) sur la table de config du plugin.

## [0.25.0] - 2026-08-12

Quatre dernières pistes basse priorité du ROADMAP : sélection des palettes natives GLPI,
évènements de planning, couleur par client, et mise à jour d'une note obsolète sur le
cloisonnement des droits MSP. Voir `ROADMAP.md` pour le détail complet.

### Added
- Sélection d'une des 18 palettes natives GLPI (`auror`, `dark`, `midnight`...) comme choix par
  défaut, alternative à la palette personnalisée (`PaletteBuilder`), liste lue dynamiquement
  depuis `Glpi\UI\ThemeManager::getCoreThemes()`, mutuellement exclusive avec la palette
  personnalisée dans l'UI.
- `PlanningEventBuilder` (nouveau) : Catégories d'évènements (`PlanningEventCategory`, avec
  couleur native, c'est elle qui s'affiche réellement dans la grille de planning, pas le
  mécanisme icône habituel) et Gabarits d'évènements externes (`PlanningExternalEventTemplate`,
  récurrence volontairement laissée à l'admin).
- `branding_per_client_enabled` : couleur indépendante par client/site (au lieu d'une seule
  couleur partagée pour toutes les entités créées), même schéma de panneau par entité que le
  logo par entité déjà existant. `BrandingBuilder::applyPerClientColors()` (nouveau).

### Changed
- `ROADMAP.md` : note obsolète sur le cloisonnement des droits MSP mise à jour, `RuleRightBuilder`
  (déjà livré) couvre déjà ce point pour les utilisateurs synchronisés LDAP (assignation à
  l'entité feuille précise, jamais récursive).

## [0.24.0] - 2026-08-12

Dernière piste du ROADMAP côté wizard : le mode "express". Voir `ROADMAP.md` pour le détail.

### Added
- Bouton "Terminer avec les réglages recommandés" à l'étape 1 (Profil), visible dès qu'un profil
  est sélectionné, soumet immédiatement le wizard avec les valeurs déjà préremplies par
  `applyProfileDefaults()`/`ConfigurationProfile::getSuggestedDefaults()`, sans passer en revue
  les 17 étapes. Purement une navigation raccourcie (même formulaire, même bouton `name="finish"`)
  : aucun nouveau champ de configuration, aucune nouvelle logique serveur.

## [0.23.0] - 2026-08-12

Trois pistes du ROADMAP : palette GLPI personnalisée, contrôle de prérequis, gestion documentaire.
Voir `ROADMAP.md` pour le détail complet.

### Added
- `PaletteBuilder` (nouveau) : génère une palette GLPI native (Configuration > Générale >
  Apparence, `files/_themes/`), sélectionnable par tout utilisateur dans ses préférences et
  définie par défaut pour l'instance (`\Config::setConfigurationValues('core', ['palette' => ...])`)
 , mécanisme distinct et complémentaire de `BrandingBuilder` (celui-ci force la couleur par
  entité, celui-là ajoute un choix par défaut que chacun peut changer). Réutilise la couleur déjà
  choisie à l'étape 9, nouvelle case "Créer une palette GLPI personnalisée".
- `DocumentManagementBuilder` (nouveau) : Rubriques des documents (`DocumentCategory`, échelle de
  classification ISO 27001, Public/Interne/Confidentiel/Diffusion restreinte) et Criticités
  (`BusinessCriticity`, impact métier des actifs, Critique/Élevée/Moyenne/Faible). `DocumentType`
  non touché : GLPI ships déjà 73 types natifs, suffisant.
- Bandeau informatif de vérification d'environnement en tout début de wizard (droits d'écriture
  sur `files/_themes`/`GLPI_CACHE_DIR`, extension GD/Imagick), jamais bloquant, visible seulement
  s'il y a un point d'attention réel.

### Fixed (upstream GLPI, worked around here)
- `Glpi\UI\ThemeManager`/`Theme::getPath()` suppose toujours l'extension `.scss` pour une palette
  personnalisée, même si `*.css` est accepté par la détection, un fichier `.css` fait planter
  *tout* le site (500 partout, y compris la page de login, `ThemeManager::getCustomThemesPaths()`
  tournant sur chaque requête). `PaletteBuilder` écrit toujours en `.scss`, contenu CSS classique.

## [0.22.1] - 2026-08-12

### Added
- `ROADMAP.md` : le diagnostic LDAP pas-à-pas (piste #2 des propositions du cinquième audit) est
  explicitement écarté, décision utilisateur, chaque annuaire d'entreprise a ses propres filtres/
  bind DN/schéma de groupes, un assistant générique se heurterait à du cas-par-cas contraire à la
  philosophie du plugin (des builders universels, pas des outils ad hoc par organisation). Aucun
  changement de comportement du plugin.

## [0.22.0] - 2026-08-12

Deux pistes du cinquième audit (recherche marché) : séparation stricte des droits par défaut, et
profils métier prêts à l'emploi. Voir `ROADMAP.md` pour le raisonnement complet et les limites
assumées de chacune.

### Changed
- `ldap_rights_profile` (réglage "Profil attribué" de `RuleRightBuilder`, étape 12 du wizard) passe
  de `Technician` à `Admin` par défaut. Confirmé en diffant `glpi_profilerights` sur un GLPI 11.0.8
  réel : Admin n'a déjà ni le droit `profile` en écriture, ni `rule_ldap`/`rule_import`, ni
  `config`, les vecteurs d'auto-élévation identifiés comme le point de friction GLPI le plus
  sévère en recherche, sans avoir à fabriquer un nouveau profil sur mesure. Toujours un simple
  menu déroulant, tout profil natif reste sélectionnable.

### Added
- Étape 5 (Catégories) : 4 boutons "Profil métier" (IT pur / RH & Support interne / Bâtiment &
  Moyens généraux / Multi-services) préremplissant en un clic les branches de catégories et le
  tableau SLA de l'étape 4, purement client (JavaScript), aucun nouveau champ serveur : réutilise
  les branches et le mécanisme SLA déjà existants plutôt que d'ajouter du contenu métier par
  verticale. RH et Bâtiment utilisent le rythme SLA IT existant multiplié par 4 et 2
  respectivement (assumé comme point de départ, pas une pratique métier sourcée comme l'est le SLA
  IT).

## [0.21.0] - 2026-08-12

`BrandingBuilder` réécrit pour couvrir exhaustivement les variables CSS de personnalisation
exposées par GLPI 11 (`css/includes/_base.scss`, confirmé directement dans le code source de
l'instance, pas seulement recherché) au lieu d'en deviner une par une à chaque nouvelle demande.
Voir `ROADMAP.md` pour le détail complet.

### Changed
- Logo : couvre maintenant les 6 variables réelles (`--glpi-logo-light`/`-light-reduced`/`-dark`/
  `-dark-reduced`/`-light-login`/`-dark-login`) au lieu de seulement l'alias `--glpi-logo`/
  `-reduced`, le logo d'un admin n'apparaissait jusqu'ici jamais sur l'écran de connexion
  (variables login jamais touchées) ni sur certaines règles CSS qui référencent directement la
  variante "dark" plutôt que l'alias.
- Couleur : la couleur principale du wizard s'applique désormais aussi à `--glpi-mainmenu-bg`
  (fond de la barre latérale), pas seulement `--tblr-primary` (boutons/liens), l'aperçu en direct
  du wizard simulait déjà la barre latérale prenant cette couleur, l'implémentation ne le faisait
  pas. Couleur de texte (`--tblr-primary-fg`/`--glpi-mainmenu-fg`) recalculée par contraste
  (luminance perceptuelle) plutôt que laissée aux valeurs par défaut de GLPI, pour rester lisible
  quelle que soit la couleur choisie.
- L'écran de connexion (page non authentifiée) reçoit maintenant la couleur choisie en mode
  mono-entité et multi-entité "même entreprise", confirmé dans le code source de GLPI que la page
  de connexion utilise le CSS personnalisé de l'entité racine en repli
  (`FrontEndAssetsExtension::customCss()`), jamais exploité jusqu'ici. Toujours exclu en mode MSP :
  une page de connexion non authentifiée ne doit pas laisser fuiter la couleur d'un client en
  particulier.

Vérifié de bout en bout sur l'instance réelle : styles calculés du navigateur (pas seulement le
contenu de la base) confirmant que la barre latérale, le texte et le logo affichent bien les
valeurs choisies après une vraie soumission du wizard et un vrai changement d'entité active.

## [0.20.3] - 2026-08-12

Cinquième passage d'audit, navigation réelle dans l'admin GLPI (Playwright), pas seulement base de
données/code cette fois. Voir `ROADMAP.md` pour le détail.

### Fixed
- `GeneralSettingsBuilder` : les tâches automatiques `cartridge`/`consumable`/`software` (alertes
  cartouches, consommables, expiration de licences) ships désactivées par défaut, alors que leurs
  notifications correspondantes sont déjà actives, la notification semblait configurée mais ne se
  déclenchait jamais. Activées par le même toggle "Notifications" que le reste (`notifications_enabled`).

## [0.20.2] - 2026-08-12

Quatrième audit de complétude (comparaison SQL du nombre total de lignes vs lignes réellement
traduites, par itemtype), trois trous réels trouvés et corrigés. Voir `ROADMAP.md` pour le détail
complet, la recherche marché associée (douleurs de configuration GLPI, benchmark ITSM concurrent),
et les 7 propositions soumises à l'utilisateur.

### Fixed
- `WaitReasonBuilder` : les gabarits de suivi/solution auto-créés par une raison d'attente
  (`ITILFollowupTemplate`/`SolutionTemplate`) ne recevaient jamais d'icône ni de traduction, y
  compris en réexécutant le wizard sur une instance déjà configurée (bug dans la branche
  "déjà existant" du correctif lui-même, corrigé dans la même passe).
- `CategoryBuilder` : 37 sous-catégories de niveau 3 sur 103 n'étaient jamais traduites alors que
  les 5 langues existaient déjà dans `Translations.php`, `Translations::applyIcon()` n'était
  appelée que si le nœud avait une icône, jamais pour les feuilles (qui n'en ont volontairement
  aucune). `applyIcon()` accepte maintenant une icône vide.

### Added
- `ProjectTaskTemplateBuilder` : nouveau réglage "Ajouter des icônes"
  (`project_task_template_icons_enabled`), angle mort du même type que celui corrigé en v0.20.0
  pour les gabarits de ticket/changement/problème, jamais construit à l'époque.

## [0.20.1] - 2026-08-12

### Added
- `ROADMAP.md` : nouvelle section "Quatrième audit" cadrant le travail à reprendre en priorité ,
  audit de complétude par navigation Playwright réelle (pas une relecture de code, leçon tirée de
  la correction v0.20.0), inventaire des réglages GLPI encore non couverts, pistes d'automatisation
  (plugin + moteur de règles natif GLPI), passage de l'aperçu CSS/branding de la déduction au
  systématique, et recherche marché (douleurs de configuration GLPI courantes + benchmark des
  wizards d'onboarding des principaux concurrents ITSM). Aucun changement de comportement du
  plugin.

## [0.20.0] - 2026-08-12

Icônes + traductions EN/DE/IT/ES sur les gabarits ("Gabarits de ticket/changement/problème/
solution/tâche/suivi/validation"), jusqu'ici seuls les statuts, catégories, types etc.
en bénéficiaient. Correction d'une erreur de conception du sprint précédent : `TicketTemplate`/
`ChangeTemplate`/`ProblemTemplate` (`ITILTemplate extends CommonDropdown`) n'avaient jamais reçu
d'icônes du tout (angle mort, jamais construit), et `SolutionTemplate`/`TaskTemplate`/
`ITILFollowupTemplate`/`ITILValidationTemplate` (`AbstractITILChildTemplate`) avaient été
explicitement écartés sur la base d'une lecture de code incorrecte, vérifié empiriquement que
GLPI accepte bien une traduction sur le champ `name` de ces gabarits via leur propre onglet
« Traductions ». Aucune rupture de compatibilité.

### Added
- 6 nouveaux réglages « Ajouter des icônes » (un par famille de gabarit) : gabarits de ticket,
  de changement/problème, de tâche, de suivi, de validation, de solution, chacun indépendant du
  réglage existant qui crée déjà les gabarits eux-mêmes.
- `TicketTemplateBuilder`/`ChangeProblemTemplateBuilder`/`TaskTemplateBuilder`/
  `FollowupLibraryBuilder`/`ValidationTemplateBuilder`/`SolutionLibraryBuilder` : appellent
  désormais `Translations::applyIcon()` sur chaque gabarit créé, avec les mêmes 5 langues
  (fr_FR/en_GB/de_DE/it_IT/es_ES) que le reste du plugin.
- ~30 nouveaux termes ajoutés à la table de correspondance de `src/Translations.php`.

### Fixed
- `TicketTemplate`/`ChangeTemplate`/`ProblemTemplate` : n'avaient jamais eu d'icônes, angle mort
  du balayage d'icônes initial (`ITILTemplate` n'avait pas été identifié comme une des classes
  concernées).

Vérifié en conditions réelles, pas seulement en base : traduction `en_GB` visible avec sa session
active dans le sélecteur natif "Modèle de ticket par défaut" (Profils > Assistance), et dans
l'onglet « Traductions » des gabarits de solution/validation. La liste d'administration des
intitulés (Configuration > Intitulés) n'affiche jamais l'icône, par conception de GLPI, seul
l'endroit où la valeur est effectivement utilisée (sélecteur, ticket...) la montre.

## [0.19.0] - 2026-08-12

### Added

- CI : job `semgrep` (SAST), absent jusqu'ici, alors que le plugin jumeau
  [remise-glpi](https://github.com/parime/remise-glpi) l'a depuis le début. Pas de
  `continue-on-error` (leçon tirée directement de remise-glpi le même jour : y avoir mis ça a
  rendu son statut CI "vert" quoi que semgrep trouve, pendant un temps).
- CI (Trivy) : scan étendu à `secret,misconfig` en plus de `vuln`, ce dépôt ne détectait aucun
  secret commité ni mauvaise configuration jusqu'ici, seulement des vulnérabilités connues de
  dépendances (déjà couvertes par ailleurs via `composer audit`).
- `.github/dependabot.yml` : cooldown de 7 jours avant de proposer une version tout juste publiée
  (composer + github-actions), aligné sur remise-glpi.

### Fixed

- CI : toutes les références d'actions GitHub non épinglées (`actions/checkout@v7`,
  `shivammathur/setup-php@v2`, `codecov/codecov-action@v7`, `aquasecurity/trivy-action@master`)
  épinglées au SHA complet, un tag ou une branche peuvent être redirigés silencieusement par le
  propriétaire de l'action (supply-chain), `@master` en particulier pour trivy-action est
  remplacé par un tag de version réel (`v0.36.0`) plutôt qu'une branche mouvante.

Rapprochement CI/CD avec le plugin jumeau remise-glpi, dans l'autre sens cette fois : ce dépôt
avait plus de couverture que remise-glpi sur certains points (matrice multi-versions GLPI,
coverage PHPUnit/Codecov, validation JSON/YAML/XML) mais moins sur la sécurité (pas de scan de
secrets, pas de SAST, actions non épinglées). Aucun changement de comportement du plugin
lui-même.

## [0.18.0] - 2026-08-12

Traductions anglais/allemand/italien/espagnol pour tous les intitulés générés qui supportent déjà
des icônes, jusqu'ici, le mécanisme n'ajoutait qu'une icône, toujours en français, jamais une
vraie traduction. Pas de rupture de compatibilité.

### Added
- `src/Translations.php` (nouveau) : table de correspondance centralisée (~154 termes français →
  en_GB/de_DE/it_IT/es_ES) + une méthode statique unique `applyIcon()` qui remplace les 9 méthodes
  privées quasi-identiques auparavant dupliquées dans `StateBuilder`, `CategoryBuilder`,
  `TaskCategoryBuilder`, `KnowbaseCategoryBuilder`, `ManufacturerBuilder`, `WaitReasonBuilder`,
  `ProjectTaxonomyBuilder`, `SolutionLibraryBuilder`, `SupportTierBuilder`. Chaque toggle « Ajouter
  des icônes » existant crée désormais les 5 langues d'un coup au lieu du seul français, aucune
  nouvelle case à cocher.
- Les noms de fabricants (`ManufacturerBuilder`) n'ont pas d'entrée dans la table de correspondance
  (noms de marque, identiques dans toutes les langues) : `applyIcon()` réutilise le texte français
  pour les 4 autres langues afin que l'icône reste visible quelle que soit la session.
- **Portée volontairement limitée aux données générées** (noms de statuts, catégories...), la
  traduction de l'interface propre de l'assistant (labels, aide, boutons) resterait un chantier
  distinct : confirmé qu'aucun fichier `.po`/`.mo` n'existe dans ce dépôt pour l'assistant
  lui-même, `en_GB` déclaré dans le manifeste n'a en réalité jamais été honoré.

### Fixed
- Refactor en passant : élimine la duplication de code (9 méthodes `addIcon()`/logique inline
  quasi-identiques) au profit d'un point d'entrée unique.

## [0.17.1] - 2026-08-12

Complément au Sprint 34 : icônes sur les groupes de support N1/N2/N3, angle mort du sweep icônes
(`SupportTierBuilder` a été construit après ce lot, jamais repris). Pas de rupture de compatibilité.

### Added
- `SupportTierBuilder` : icônes optionnelles (`support_tier_icons_enabled`) sur "Support N1/N2/N3"
  via `DropdownTranslation`, même mécanisme que les autres intitulés, `Group extends
  CommonTreeDropdown` confirmé éligible. Progression 🟢/🟡/🔴 (aucune légende nécessaire pour
  repérer le niveau de sévérité d'un coup d'œil dans une liste d'affectation).

## [0.17.0] - 2026-08-12

Sprint 34 : correctif CSRF/ergonomie du wizard, icônes sur les intitulés, escalade N1→N2→N3 entre
niveaux de support, et un bug critique trouvé et corrigé en cours de route (soumission du wizard
cassée par le tout premier correctif de ce même sprint). Pas de rupture de compatibilité.

### Sprint 34 (partie 3/3) : escalade N1→N2→N3 + correctif critique du bouton Terminer (2026-08-12)

#### Fixed : [CRITIQUE] régression introduite par le correctif CSRF de la partie 1/3

Le correctif anti-double-clic du Sprint 34 (1/3) désactivait `#cga-wizard-finish` **de façon
synchrone à l'intérieur du handler `submit`**. Conséquence, propre au fonctionnement des
formulaires HTML : un bouton désactivé n'est jamais inclus dans les données envoyées, y compris
quand la désactivation survient pendant l'événement `submit` lui-même, avant l'envoi réseau, le
couple `name="finish"`/valeur du bouton disparaissait donc de la requête POST. Côté serveur,
`isset($_POST['finish'])` devenait faux à **chaque** soumission, silencieusement : la page se
ré-affichait normalement (aucune erreur visible, aucun message), sans qu'aucun des ~25 builders ne
s'exécute. **Toute soumission de l'assistant était cassée depuis le merge de la PR #33**, pas
seulement l'escalade en cours de test.

Trouvé en testant l'escalade N1-N3 : `escalation_enabled` restait obstinément à 0 en base malgré
une case cochée confirmée jusqu'au clic sur Terminer. Diagnostic confirmé étape par étape (jeton
CSRF, corps de requête multipart, réponse brute du serveur) jusqu'à isoler la cause exacte.
**Corrigé** en repoussant uniquement la désactivation de `finishBtn` d'un tick
(`setTimeout(fn, 0)`), après que le navigateur a déjà capturé les données du formulaire pour cette
soumission, `prevBtn`/`nextBtn` (de simples `type="button"`, jamais soumis) restent désactivés
immédiatement. Revalidé de bout en bout sur une base vierge : soumission réelle, tous les builders
s'exécutent, DB vérifiée.

#### Added : Escalade entre niveaux de support (N1 → N2 → N3)

Recherche web (2026-08-12, InvGate/Giva/TOPdesk/Buchanan...) : 3 niveaux (N1/N2/N3) est la
convention ITSM la plus répandue ; N0 (Tier 0) est une couche additionnelle de libre-service sans
équipe humaine, déjà couverte par le catalogue de services/formulaire d'accueil de ce plugin.

- `SupportTierBuilder` (nouveau) : crée 3 groupes techniciens globaux ("Support N1/N2/N3",
  `is_assign=1`) si `escalation_enabled`.
- `SlaBuilder` étendu : réutilise le mécanisme d'escalade SlaLevel/OlaLevel du Sprint 28 (confirmé
  dans le code source GLPI que `SlaLevel`/`OlaLevel` héritent de `RuleTicket` et supportent donc
  l'action `_groups_id_assign`, pas seulement `priority`). Tout ticket créé démarre au groupe N1 ;
  N1→N2 se déclenche au même seuil que l'escalade de priorité existante (`escalation_auto_n1_n2`) ;
  N2→N3 se déclenche à l'échéance elle-même si le ticket n'est toujours pas résolu
  (`escalation_auto_n2_n3`). Chaque hop est un toggle indépendant, y compris de la priorité
  (`sla_escalation_enabled`, Sprint 28).
- Réglable par client/site (étape 4, même panneau que le SLA par client) : un client peut
  désactiver l'escalade ou choisir d'autres hops automatiques sans affecter les autres.
- Case « Inclure le niveau N0 » : purement informative (N0 = libre-service déjà configuré ailleurs
  dans l'assistant), aucun groupe N0 n'est créé, pas d'équipe humaine derrière ce niveau.

### Sprint 34 (partie 2/3) : icônes sur les intitulés (2026-08-12)

Objectif : que le technicien retrouve rapidement ce qu'il cherche, même principe que les icônes
déjà en place sur les statuts et catégories ITIL, étendu partout où GLPI le permet techniquement.

#### Changed
- `ManufacturerBuilder`, `WaitReasonBuilder`, `ProjectTaxonomyBuilder`, `SolutionLibraryBuilder` :
  icônes optionnelles (`DropdownTranslation`, fr_FR) sur `Manufacturer`, `PendingReason`,
  `ProjectType`/`ProjectTaskType`, `SolutionType`, 4 nouveaux toggles indépendants
  (`manufacturer_icons_enabled`, `wait_reason_icons_enabled`, `project_taxonomy_icons_enabled`,
  `solution_type_icons_enabled`).
- Fabricants : icônes groupées par catégorie de produit (💻 informatique, 🌐 réseau, 🖨️
  impression...) plutôt qu'une icône par marque, pas de convention émoji par marque établie,
  l'inventer aurait été arbitraire.
- **Non couvert, pour une raison technique vérifiée dans le code source GLPI** :
  `SolutionTemplate`/`TaskTemplate`/`ITILFollowupTemplate`/`ITILValidationTemplate` étendent
  `AbstractITILChildTemplate`, pas `CommonDropdown`, le mécanisme d'icône par traduction ne s'y
  applique pas. L'icône va sur `SolutionType` (le regroupement choisi en premier par le
  technicien) à la place.

#### Fixed
- Bug introduit puis corrigé dans la même session, avant merge : le changement de forme des
  données de `ManufacturerBuilder::getManufacturersPreview()` (chaînes → tableaux `{name, icon}`)
  avait cassé le rendu Twig de l'étape 15 (`|join(', ')` sur des tableaux → avertissements PHP
  « Array to string conversion » répétés, signalés par capture d'écran). Corrigé en adaptant la
  boucle Twig ; revérifié en navigant les 17 étapes sans aucune erreur PHP.

### Sprint 34 (partie 1/3) : correctif CSRF, ergonomie du wizard (2026-08-11)

Premier lot de Sprint 34 (le reste, icônes sur les intitulés, escalade N1→N2→N3, suit dans un
commit séparé). Déclenché par un vrai bug signalé par l'utilisateur en cours de test.

#### Fixed
- **CSRF `AccessDeniedHttpException` intermittent sur `front/wizard.php`** : le bouton « Terminer »
  n'avait aucune protection contre un double clic. Le traitement serveur (~25 builders séquentiels)
  prend plusieurs secondes ; un second clic pendant ce délai repart avec le même jeton CSRF, déjà
  consommé par GLPI (`Session::validateCSRF()` le retire de la session dès sa première validation
  réussie) → rejet par le pare-feu du noyau avant même que ce plugin ne s'exécute. Corrigé en
  désactivant le bouton (et en affichant « Création en cours... ») dès le premier `submit` réel.
  Confirmé par une entrée réelle dans `files/_log/access-errors.log` au moment du signalement.
- **Logo d'entité qui déborde de l'en-tête GLPI** : la règle CSS native `.page .glpi-logo` (boîte
  fixe 100×55px) n'a pas de `background-size`, contrairement à la variante réduite (sidebar
  repliée) qui l'a déjà, un logo uploadé de dimensions arbitraires débordait donc visuellement
  dans le menu au lieu de s'adapter. `BrandingBuilder::buildLogoCss()` force désormais
  `background-size: contain !important` sur cette règle. Texte d'aide ajouté sur le ratio
  recommandé (~100×55px) à l'étape Personnalisation.

#### Changed
- Étape Statuts (7) : ajout d'une phrase d'intro sur le rôle des statuts + le commentaire de
  chaque statut affiché en sous-texte sous son nom (donnée déjà disponible côté serveur, seul
  l'affichage manquait), pour que l'admin choisisse en connaissance de cause.
- Étape Personnalisation (9) : le bouton « Aperçu » (simple pastille de couleur) est remplacé par
  un mini bloc simulant l'en-tête GLPI (couleur + logo), mis à jour en direct en JS pendant la
  saisie/le choix de fichier, sans soumettre le formulaire.

## [0.16.0] - 2026-08-11

Sprint 33: individually selectable element states, plus a real encoding bug fix found while
validating it. No breaking changes.

### Sprint 33 : selectable element states + remise-glpi interoperability (2026-08-11)

User request: `StateBuilder`'s 14 states (Sprint 16) were all-or-nothing, add checkboxes so an
admin can pick which ones to create, and flag a recommended minimum for interoperability with the
user's other plugin, `remise-glpi` (https://github.com/parime/remise-glpi).

#### Changed
- `StateBuilder::build()` now creates only the states selected in `Config.state_names` (new field,
  same whitelist-intersect pattern as `category_branches`) instead of all 14 unconditionally.
- Five states, "En stock", "Attribué", "Donné", "Vendu", "Attente restitution", are flagged
  "recommandé" in the wizard UI: confirmed in `remise-glpi`'s own `ARCHITECTURE.md` that its
  `handleStateBasedTrigger()` auto-launches a handover/donation/sale/return workflow off a `State`
  change, matched by *state ID* configured in its own settings (not a hardcoded name), so
  unchecking these doesn't break anything, but keeps the two plugins usable together out of the
  box for an admin running both.
- All 14 remain selected by default (matches the previous all-or-nothing behavior exactly), the
  admin opts out per-state, not in.

#### Fixed
- **A real encoding bug**, found while validating the migration on the freshly-reset test
  instance: several state names carry accents ("Attribué", "Obsolète", "Donné"...), and
  `json_encode()`'s default `\uXXXX`-escaped output lost its backslash when embedded in the SQL
  `DEFAULT` clause `Installer.php`'s migration writes for upgrading installs, corrupting
  "Attribué" into "Attribuu00e9" in the database. Fixed everywhere this field is encoded
  (`Config::getDefaults()`, `Config::prepareInput()`, the migration itself) by using
  `JSON_UNESCAPED_UNICODE`, storing the raw UTF-8 character instead of a backslash-escape sequence
  that had nowhere safe to survive.

Validated against the real GLPI 11.0.8 test instance: confirmed the migration seeds all 14 states
correctly (both a fresh-install and an upgrading-install path re-tested after the encoding fix,
byte-for-byte correct accented names in the DB and in the resulting `glpi_states` rows), the wizard
step renders all 14 with the 5 recommended ones badged, and unchecking 3 states results in exactly
11 `State` rows created, not the unchecked ones. Local suite green (phpunit 10/10, phpstan clean,
php-cs-fixer clean).

## [0.15.0] - 2026-08-11

Sprint 32: per-entity logo upload, a client/site-specific logo alongside `BrandingBuilder`'s
existing plugin-wide primary color. No breaking changes.

### Sprint 32 : per-entity logo upload (2026-08-11)

User request: each client/site entity should be able to have its own logo, uploadable through the
wizard. Confirmed in GLPI source that `Entity` has no dedicated logo field, the closest native
mechanisms are `custom_css_code` (already used by `BrandingBuilder` for the primary color) and the
`custom_helpdesk_home_scene_left/right` illustration fields (decorative Helpdesk-home artwork, not
a client-identity logo). Scope confirmed with the user via `AskUserQuestion` before building: real
file upload + CSS injection, over upload-only or skipping the feature.

#### Added
- `BrandingBuilder::applyLogos()`: each uploaded logo is embedded as a `data:` URI and written into
  the target entity's `custom_css_code`, overriding `--glpi-logo`/`--glpi-logo-reduced`, confirmed
  in GLPI's own `_base.scss`/`_global-menu.scss` that the header/sidebar logo (`.glpi-logo`) is
  entirely CSS-custom-property-driven, so this is the same "override a themeable variable, not an
  arbitrary DOM selector" approach already used for the primary color, not a new class of risk.
  Both writers now delimit their own CSS with a comment marker (`mergeCssBlock()`) so color and
  logo, or any future CSS-writing feature, or an admin's own manual additions, coexist safely
  across reruns instead of overwriting the whole field.
- New file input per top-level entity (client/site) on the existing Branding wizard step, only
  shown once `entity_logos_enabled` is on, the wizard form now submits as
  `multipart/form-data`. Server-side validation (`front/wizard.php`): `getimagesize()` confirms the
  upload is a genuine image rather than trusting the browser-supplied MIME type, 1&nbsp;MB size cap
  (the file ends up base64-encoded, ~33% larger, inside a plain-text DB column), and SVG is
  deliberately excluded from the allow-list (PNG/JPEG/WebP/GIF only) to avoid any embedded-script
  question entirely rather than relying on background-image context not executing it.
- Deliberately *not* added to `ConfigurationProfile`'s suggested defaults, same reasoning as
  `ldap_rights_enabled`: there's no default file to suggest, so a pre-checked toggle with nothing
  uploaded would do nothing, opt-in only, matching the reality that only the admin has the logo.

Validated against the real GLPI 11.0.8 test instance: built a 2-client entity tree, uploaded a
distinct 1×1 PNG to each via Playwright's real file-input handling, confirmed in DB that each
entity's `custom_css_code` contains the exact byte-for-byte base64 of the file uploaded *for that
entity* (not swapped or mixed between the two), correctly delimited and with `enable_custom_css`
set. Local suite green (phpunit 10/10, phpstan clean, php-cs-fixer clean).

## [0.14.0] - 2026-08-11

Sprint 30: Projets intitulés (types de projet, types de tâche de projet, gabarits de tâches de
projets), the last sprint from the third audit. No breaking changes.

### Sprint 30 : Projets intitulés (2026-08-11)

Closes the third audit (see ROADMAP.md). This sprint covers the Projets block: `ProjectType`,
`ProjectTaskType`, and `ProjectTaskTemplate`, none of which GLPI ships by default.

#### Added
- `ProjectTaxonomyBuilder`: 5 `ProjectType` rows (Interne, Client/Prestation, Infrastructure,
  Déploiement/Migration, R&D/Innovation) + 8 `ProjectTaskType` rows (Analyse & Cadrage,
  Conception, Développement, Tests & Recette, Déploiement, Documentation, Réunion & Pilotage,
  Formation). Unlike most other builders in this plugin, the audited production export had no
  customization to draw from here (its own project-related export only had GLPI's 3 native
  `ProjectState` rows, unmodified), generalized from standard PM practice instead, cross-checked
  against GLPI's own project-management documentation.
- `ProjectTaskTemplateBuilder`: 3 reusable `ProjectTaskTemplate` rows (cadrage initial, point
  d'avancement, revue de clôture), each resolving its `ProjectTaskType` by name against whatever
  `ProjectTaxonomyBuilder` created, same independent-resolution pattern used throughout this
  plugin (`TaskTemplateBuilder` against `TaskCategoryBuilder`, etc.).
- New wizard step 16 ("Projets"), two independently-gated toggles.

#### Verified, not built
- `ProjectState`: GLPI ships 3 native rows (New/Processing/Closed), confirmed unmodified in the
  audited production export too, no universal good-practice case found for adding more.
  `GeneralSettingsBuilder` continues to only *map* these 3 to the unstarted/in-progress/completed
  buckets used for progress tracking.

Validated against the real GLPI 11.0.8 test instance: confirmed in DB the exact 5 project types,
8 task types, and 3 templates with correct `projecttasktypes_id` linkage. Local suite green
(phpunit 10/10, phpstan clean, php-cs-fixer clean).

## [0.13.0] - 2026-08-11

Sprint 31: Général/Outils intitulés (Lieux, Fabricants, Catégories de la base de connaissances)
from the third audit, plus a real fix to a long-standing bug in `category_branches`' default
value handling, caught only after resetting the test environment to a clean slate. No breaking
changes.

### Sprint 31 : Général/Outils intitulés (2026-08-11)

Continues the third audit (see ROADMAP.md). This sprint covers the Général/Outils block: physical
locations, hardware manufacturers, and knowledge-base categories.

#### Added
- `LocationBuilder`: mirrors the entity tree built in step 2 into a matching `Location` tree, one
  location per entity node, same name, same nesting, scoped to that entity's real ID (not
  root+recursive like most of this plugin's builders, since a `Location` is real per-site/client
  data an MSP client shouldn't see another client's). Unlike `TaskCategoryBuilder`, there's no
  invented generic list, connects the dots on data the admin already entered once, rather than
  asking for the same site names a second time. No-op on an empty entity tree (mono-entité).
- `ManufacturerBuilder`: ~29 common IT/office manufacturers (Dell, HP, Cisco, Microsoft...), a
  starting point, not every organization's real supplier list.
- `KnowbaseCategoryBuilder`: reuses `CategoryBuilder`'s 11 top-level branch names/icons instead of
  a second invented taxonomy, filtered to the branches actually selected in step 5, a requester
  browsing the knowledge base sees the same themes as when filing a ticket.
- New wizard step 15 ("Général & Outils"), three independently-gated toggles.

#### Fixed
- **A real, long-standing bug** in `Config::prepareInput()`'s `category_branches` handling: it cast
  the incoming value with `(array)`, which only works for a real PHP array (submitted from the
  wizard's checkboxes), `Config::getDefaults()` provides the same field as a JSON-encoded
  *string*, and `(array) $jsonString` wraps the whole string as one bogus element instead of
  decoding it, so `array_intersect()` against the 11 valid branch keys always came back empty. Net
  effect: every genuinely fresh install of this plugin silently started step 5 with zero category
  branches selected instead of the 11 documented in `getDefaults()`'s own comment and in
  `ConfigurationProfile`'s suggested defaults. Invisible on the long-lived test instance (a real
  form submission always overwrites the string with a proper array, masking it after the first
  save), only surfaced after resetting the docker test stack to a clean slate this session, which
  is exactly why that reset was worth doing. Fixed by explicitly `json_decode`-ing when the
  incoming value is a string.

Validated against the real GLPI 11.0.8 test instance, freshly reset for this session: built a small
multi-entity tree (2 clients, one with a child site) via the wizard, confirmed in DB the resulting
`Location` rows exactly mirror it (correct names, nesting, and `entities_id` scoping), 29
manufacturers created, and 11 KB categories matching the 11 selected category branches. Also
specifically re-verified the `category_branches` fix by deleting the config row and confirming a
freshly-recreated one now correctly seeds all 11 branches. Local suite green (phpunit 10/10,
phpstan clean, php-cs-fixer clean).

## [0.12.0] - 2026-08-11

Sprint 29: closes most of a third, more systematic audit (every dropdown type under Configuration
> Intitulés, not just the two prior real-export-driven audits), the ticket/task/change/problem
lifecycle intitulés GLPI ships with none of by default. New wizard steps, no breaking changes.

### Sprint 29 : ticket/task/change/problem lifecycle intitulés (2026-08-11)

Third audit pass (see ROADMAP.md's new "Troisième audit" section for the full inventory this was
extracted from, every category on GLPI's own Configuration > Intitulés page, not guessed). User
scope decision: tackle the whole Assistance + relevant Général/Outils block, split into sprints for
size. This sprint covers the ticket/task/change/problem lifecycle group specifically, the two
gaps the user pointed at directly (task categories, solution templates) plus everything else in
that cluster.

#### Added
- `TaskCategoryBuilder`: 14 flat `TaskCategory` rows (what *kind* of technician work, diagnostic,
  install, escalation..., independent of what the *ticket* is about). Same icon mechanism as
  `CategoryBuilder`/`StateBuilder` (`DropdownTranslation`, never HTML in `name`).
- `SolutionLibraryBuilder`: 5 `SolutionType` rows with per-ITIL-type visibility flags
  (`is_incident`/`is_request`/`is_problem`/`is_change`) + 2 `SolutionTemplate` each (10 total), a
  standard ITSM closure-code taxonomy (resolution vs. workaround vs. informational vs. security vs.
  access management), modeled on a real production GLPI export's own 5-type scheme, generalized and
  cross-checked against standard ITIL/ServiceNow closure-code practice.
- `FollowupLibraryBuilder`: 5 general-purpose `ITILFollowupTemplate` rows (deliberately different
  names from `WaitReasonBuilder`'s own reason-specific ones, so the two libraries never collide).
- `ValidationTemplateBuilder`: 5 `ITILValidationTemplate` rows, one linked to the "Validation
  comité (2/3)" `ValidationStep` if it exists (Sprint 25/26), by name lookup, never guessed.
- `TaskTemplateBuilder`: 3 reusable checklist `TaskTemplate` rows (onboarding, offboarding,
  preventive maintenance), each resolving its `TaskCategory` by name against whatever
  `TaskCategoryBuilder` created, same independent-resolution pattern `ServiceCatalogBuilder` uses
  against `CategoryBuilder`.
- `ChangeProblemTemplateBuilder`: one default `ChangeTemplate` (`content` + `impact` mandatory ,
  risk assessment before approval is Change Management's defining ITIL practice) and one default
  `ProblemTemplate` (`content` mandatory), assigned to every profile via
  `glpi_profiles.changetemplates_id`/`problemtemplates_id`. Unlike `TicketTemplateBuilder`'s
  simplified/complete split, only one template each, confirmed in `glpi_profilerights` that
  GLPI's own Self-Service profile has zero rights on Change/Problem by default, so the "base user
  vs. staff" split doesn't apply.
- Two new wizard steps ("Tâches & solutions", "Suivis, validations & modèles") with live previews,
  each toggle independently controllable, no bundling into a shared switch (Sprint 26's lesson).

#### Verified, not built
- Sources des demandes (`RequestType`): GLPI ships 6 sensible defaults out of the box
  (Helpdesk/E-Mail/Phone/Direct/Written/Other), confirmed on a fresh install, nothing to add.

#### Studied, deliberately not built
- Règles métier tickets/changements/problèmes (`RuleTicket`/`RuleChange`/`RuleProblem`) and
  `RuleSoftwareCategory`: routing/prioritization logic is inherently organization-specific;
  inventing arbitrary rules would be worse than not building them (same reasoning as the "level 2"
  reassignment left out of Sprints 27/28).
- Dictionnaires (`RuleDictionary*`): confirmed by listing the real page that they cover exclusively
  asset/inventory normalization (software, manufacturers, models/types, OS), nothing Assistance-
  related. Nothing to normalize on a fresh GLPI with no inventory yet, and no real messy data to
  calibrate starter regex rules against, would be guessing. Replacement-field syntax confirmed in
  `RuleAction.php` (`#0`, `#1`... for capture groups) if the topic returns with real examples.

Validated against the real GLPI 11.0.8 test instance: confirmed in DB the exact counts (14 task
categories, 3 task templates correctly linked to their categories, 5 solution types with the exact
designed visibility flags, 10+1 solution templates, the +1 being `WaitReasonBuilder`'s pre-existing
one, no collision, 5+2 followup templates same reasoning, 5 validation templates, 1 Change + 1
Problem template each alongside GLPI's own native "Default" row, all 8 profiles correctly pointing
at the new templates rather than the native one). Local suite green (phpunit 10/10, phpstan clean,
php-cs-fixer clean).

## [0.11.0] - 2026-08-11

Sprint 28: SLA/OLA escalation levels, a configurable-threshold priority escalation before a
TTO/TTR deadline is breached, closing ROADMAP item 4 (partially, see scope note below). No
breaking changes.

### Sprint 28 : SLA/OLA escalation levels before breach (2026-08-11)

Closes ROADMAP item 4 (partially, see scope note), the escalation-level engine `SlaBuilder.php`'s
own docblock flagged from the start as "a distinct, considerably heavier feature to build later if
actually needed." Confirmed via GLPI source this sprint that it's real ITIL standard practice, not
a luxury: warn/escalate before a TTO/TTR deadline is breached, not just record that it happened.

#### Added
- `SlaBuilder` now creates one `SlaLevel` per priority tier's resolution (TTR) SLA, and, if OLA is
  enabled, one matching `OlaLevel` on the OLA TTR, firing a configurable percentage of the delay
  before the deadline (`sla_escalation_threshold_percent`, default 75%) and raising the ticket's
  priority one step. The already-highest priority tier gets no escalation level (nothing higher to
  escalate to). Confirmed in GLPI source: `Ticket.php` automatically queues the first level
  (`SlaLevel::getFirstSlaLevel()` / `(new SLA)->addLevelToDo()`) whenever an SLA/OLA is assigned to
  a ticket, and the native `slaticket`/`olaticket` CronTasks that process due levels are active by
  default, no extra wiring needed, same "just works once created" pattern as this class's own
  `RuleTicket` rows.
- New "Escalade automatique avant échéance" control on the existing SLA wizard step (step 4) ,
  deliberately placed outside both the shared-SLA and per-client-SLA sections so it stays visible
  and applies either way, rather than only in one of the two modes.
- Deliberately out of scope, same reasoning as Sprint 27's `RuleRightBuilder`: reassigning the
  ticket to a "level 2" support group, this wizard has no way to know an org's real support-tier
  group names, and inventing fictional ones would be worse than not building it. Only the priority
  is escalated.

Validated against the real GLPI 11.0.8 test instance with an existing 3-SLM setup (1 shared + 2
per-client, from earlier sprints' test data): confirmed in DB 15 `SlaLevel` + 15 `OlaLevel` rows
(5 priority tiers × 3 SLMs, skipping the highest tier each time), each with the exact
`execution_time` expected from its own TTR/OLA-TTR hours at the chosen threshold, and each
`SlaLevelAction`/`OlaLevelAction` correctly assigning the next priority up. Confirmed the new
control renders and stays functional in both shared and per-client SLA modes. Local suite green
(phpunit 10/10, phpstan clean, php-cs-fixer clean).

## [0.10.0] - 2026-08-11

Sprint 27: scaffolds LDAP/AD-driven entity+profile assignment (`RuleRight`) per site, closing the
last unaddressed item from the real-GLPI-export audit (ROADMAP item 6, partially, see scope note
in the entry below). New wizard step, no breaking changes.

### Sprint 27 : LDAP/AD rights scaffolding per entity (2026-08-11)

Closes ROADMAP item 6 (partially, see scope note below), the last unaddressed item from the
real-GLPI-export audit. Confirmed in the export: 37 `RuleRight` rows, GLPI's native mechanism for
auto-assigning a user's entity + profile from their AD/LDAP group membership at import/sync time
(`RuleRightCollection`, fires automatically on every LDAP import/update, no extra wiring needed
once the rows exist, same "just works once created" behavior as `SlaBuilder`'s `RuleTicket` rows).
Two patterns were present in the export: (1) one rule per physical site (leaf entity) assigning a
fixed profile, and (2) an org-wide function-based profile (e.g. "Finance"/"DSI" AD groups → a
global profile regardless of site). Scoped to pattern (1) only, per explicit user confirmation ,
the AD group names are never reused from the export, only the *shape* of the rule.

#### Added
- `RuleRightBuilder`: creates one `RuleRight` per leaf entity in the tree (not every node at every
  depth, matches the real pattern of one rule per physical site, the leaves of a Client > Site
  tree). Criteria match both `_groups_id` and `memberof` (`OR`-ed, `PATTERN_CONTAIN`) against an
  admin-supplied naming template containing the literal placeholder `{ENTITY}` (default
  `GLPI_{ENTITY}`), same belt-and-braces matching as the audited export, so the rule still fires
  on a user's very first LDAP sync before GLPI's own group sync has caught up. The assigned
  profile is a single admin-picked choice (`ldap_rights_profile`, validated against GLPI 11's 8
  native profile names) applied to every generated rule.
- New wizard step 12 ("Droits LDAP"): master toggle, group-name template input, profile dropdown,
  and a live preview (JS, walking the same `window.cgaTree` state the entity-tree editor in step 2
  already mutates) listing every leaf entity next to its resulting AD group name, updates as the
  admin edits the template or the tree.
- No-op entirely without a multi-site entity tree (mono-entité), nothing to scaffold without at
  least one site. Deliberately *not* added to `ConfigurationProfile`'s suggested-defaults baseline
  (unlike every other Sprint 14-25 toggle): LDAP usage isn't a universal good practice independent
  of org size, it depends on infrastructure the wizard has no way to know about.

Validated against the real GLPI 11.0.8 test instance against an existing 2-client/4-site entity
tree: wizard preview correctly listed all 4 leaf sites (not the 2 intermediate client nodes) with
the live-edited template substituted; confirmed in DB 4 `RuleRight` rows with the correct
`entities_id`/`profiles_id` actions and `_groups_id`/`memberof` `OR`-matched criteria against the
custom group names. Local suite green (phpunit 10/10, added `RuleRightBuilderTest` covering the
pure `preview()` helper, phpstan clean, php-cs-fixer clean).

## [0.9.0] - 2026-08-11

Sprint 26: splits the "Réglages généraux" step's single all-or-nothing toggle into 6 independently
configurable groups, following direct user feedback that the bundled design didn't actually let the
admin choose what to enable. No new features, a configurability/UX fix on top of Sprint 18-25's
existing settings. Includes a DB migration (existing installs keep their prior on/off state).

### Sprint 26 : split "Réglages généraux" into 6 independently-configurable groups (2026-08-11)

User feedback after seeing the actual wizard UI for step 10: Sprint 18 through Sprint 25 had all
been folded into a *single* `general_settings_enabled` toggle, so an admin who wanted the
satisfaction survey but not the committee validation step (or any other such combination) had no
way to say so, accept the whole bundle or reject the whole bundle. Confirmed by screenshot: one
checkbox controlling 10 unrelated settings, with a flat bullet list underneath and no way to opt
out of any single item.

#### Changed
- `general_settings_enabled` replaced by 6 independently-gated groups, each its own checkbox in
  step 10 with its own description list: **Interface & ergonomie** (button layout, search
  form/pagination position, homepage tickets widget), **Notifications** (master activation +
  the 5 ticket-lifecycle events from Sprint 25, including the `auto_reminder` fix),
  **Informations financières** (`auto_create_infocoms`), **Statuts des tâches de projet**
  (`ProjectState` mapping), **Enquête de satisfaction**, **Validation comité**. A "Tout
  sélectionner" convenience checkbox (indeterminate when only some groups are checked) replaces
  the old single master toggle without bringing back the all-or-nothing behavior.
- `GeneralSettingsBuilder::apply()` now applies each group only if its own `Config` field is on,
  instead of one `general_settings_enabled` gate around everything.
- `ConfigurationProfile::getSuggestedDefaults()` suggests all 6 groups on for every non-minimal
  profile (same "universal good practice" reasoning as before), the admin can still uncheck
  individual ones in step 10.

#### Migration
- Existing installs: the 6 new `glpi_plugin_configurationglpiauto_configs` columns are backfilled
  from the old `general_settings_enabled` value (read before the column is dropped) so an instance
  that had it on keeps every group on rather than silently losing them.

Validated against the real GLPI 11.0.8 test instance: reinstalled to run the migration, confirmed
in DB the old column's value (1) backfilled onto all 6 new columns, then confirmed the old column
was actually dropped. Playwright: step 10 renders all 6 groups checked with "Tout sélectionner"
checked; unchecking two groups makes it indeterminate; the recap step's summary line reflects the
partial count. End-to-end: reset `auto_create_infocoms`/`use_notifications`/`show_search_form` to
0 and deleted the "Validation comité" row, ran the wizard with only Informations financières and
Validation comité unchecked, confirmed those two stayed off/absent in DB while the other 4 groups'
settings were (re)applied, proving the groups are genuinely independent, not just relabeled. Local
suite green (phpunit 5/5, phpstan clean, php-cs-fixer clean).

## [0.8.0] - 2026-08-11

Sprint 25: notification, satisfaction survey, and validation good-practice defaults, including a
real fix to Sprint 24's automatic follow-ups, which were silently never emailed to the requester.
Closes the real-GLPI-export audit's full priority list. No breaking changes.

### Sprint 25 : notifications, satisfaction survey, committee validation (2026-08-11)

Last item out of the real-GLPI-export audit priority order, bundling the ROADMAP's three remaining
items (7: notification templates, 8: validation workflow, 10: satisfaction survey). All three
turned out to be small "flip GLPI's own good-practice defaults" fixes, like Sprint 18's general
settings, rather than needing new object trees, so folded into `GeneralSettingsBuilder` under the
existing `general_settings_enabled` toggle instead of adding new wizard steps for genuinely minor
settings.

#### Fixed
- **A real bug in Sprint 24's own automation**: `glpi_notifications` (`Ticket`, `auto_reminder`)
  ships `is_active = 0`, confirmed in source that this is the *exact* notification
  `PendingReasonCron` fires for `WaitReasonBuilder`'s automatic follow-ups
  (`NotificationEvent::raiseEvent('auto_reminder', ...)`). Without it, those follow-ups were being
  added to the ticket internally but the requester was never actually emailed, silently defeating
  half the point of the feature. Also enables `Ticket`/`update`, `Ticket`/`add_document`,
  `Change`/`add_document`, `Problem`/`add_document` (all `is_active = 0` by default) ,
  `KnowbaseItem` new/update/delete notifications deliberately left alone (a content-management
  concern, not core ticket-lifecycle communication).

#### Changed
- Native satisfaction survey (`Entity.inquest_config`/`inquest_rate`) enabled at the root entity for
  both Ticket and Change: confirmed `inquest_rate = 0` by default makes GLPI treat it as fully
  disabled regardless of `inquest_config`'s value. Only the built-in single-question survey (1-5
  stars + optional comment) is turned on, a richer multi-question survey (like the one in the
  audited production export) needs an external tool via `inquest_config = TYPE_EXTERNAL` +
  `inquest_URL`, which depends on which third-party tool the org uses, so left out of scope.
- New "Validation comité (2/3)" `ValidationStep` (67% required) alongside the single "Validation"
  (100%) row GLPI ships by default, for multi-approver committee decisions, a real pattern
  confirmed in the audited production export.

Validated against the real GLPI 11.0.8 test instance: ran the wizard, confirmed in DB all 5 target
notifications flipped to `is_active = 1`, the root entity's satisfaction survey fields, and both
validation steps present with the correct percentages. Local suite green (phpunit 5/5, phpstan
clean, php-cs-fixer clean).

## [0.7.0] - 2026-08-11

Sprint 24: wait reasons with automatic follow-up and resolution (`PendingReason`), closing the
third item out of the real-GLPI-export audit. No breaking changes.

### Sprint 24 : wait reasons with auto-followup and auto-resolve (2026-08-11)

Third item out of the real-GLPI-export audit priority order (after French holidays and the Service
Catalog): `glpi_pendingreasons` ships empty on a fresh install, so tickets put "on hold" never get
an automatic reminder or auto-close, they can sit forever waiting on a user who never replies.

#### Changed
- New `WaitReasonBuilder`: creates 4 `PendingReason` rows. Only "Attente de retour utilisateur"
  gets full automation, a follow-up every 2 weeks (`ITILFollowupTemplate`), auto-resolved after 3
  unanswered ones (`SolutionTemplate`). The other 3 ("Attente livraison fournisseur", "Intervention
  planifiée", "Validation interne en attente") stay reminder-only or fully manual, confirmed
  against a real production reference that auto-closing while waiting on a supplier or an internal
  approval would be inappropriate (the org doesn't control that timeline), only the requester-wait
  case is safe to auto-resolve.
- Confirmed GLPI's automation engine (`PendingReasonCron`, crontask
  `pendingreason_autobump_autosolve`) ships **active by default** (`state = 1`, every 30 minutes) ,
  nothing else needed to enable it, this sprint only had to create the reasons themselves.
- `followup_frequency` built from GLPI's own `WEEK_TIMESTAMP` global constant (2/1 weeks), matching
  the fixed day/week enum `PendingReason`'s own admin UI restricts this field to
  (`PendingReason::getFollowupFrequencyValues()`), not an arbitrary seconds value.
- New `wait_reasons_enabled` toggle, new wizard step 8 (right after Statuts), `STEP_COUNT` 11→12,
  all later steps renumbered.

Validated against the real GLPI 11.0.8 test instance: ran the wizard, confirmed in DB all 4
`PendingReason` rows with the correct `followup_frequency`/`followups_before_resolution`/template
links (and the reverse link from the follow-up template back to its `PendingReason`), and visually
on Configuration > Intitulés > Raisons d'attente. Local suite green (phpunit 5/5, phpstan clean,
php-cs-fixer clean).

## [0.6.0] - 2026-08-11

Sprints 21-23: Urgency/Observers/Location hidden on GLPI's native self-service forms, French
public holidays seeded on the calendar, and a 23-form Service Catalog on GLPI 11's native Form
system (ROADMAP item 5, closing a long-standing gap), plus a plugin logo and a vendor-neutral
naming/icon follow-up on the catalog. No breaking changes.

### Fixed : Service Catalog: vendor-neutral naming and real icons (2026-08-11)

Direct follow-up to Sprint 23, from user feedback on the real catalog screenshot: one service name
and one category-tree branch name referenced Microsoft (Teams/SharePoint/Microsoft 365), not every
organization is on Microsoft 365. Separately, every rubric shared the same generic default icon.

#### Changed
- "Microsoft 365 / Workspace" (an `ITILCategory` branch, part of the tree since Sprint 17) renamed
  to "Messagerie & Collaboration"; "Demande d'accès à un espace Teams / SharePoint" (Service
  Catalog) renamed to "Demande d'accès à un espace collaboratif d'équipe". Both are plugin-created
  objects matched by exact name elsewhere in the code, so an already-created row has to be renamed
  in the DB too (`Installer.php` migration), not just in the source constants, or the next wizard
  run would create a duplicate instead of reusing it. Also fixes up the `DropdownTranslation` rows
  for this category, both `name` (only set once at creation) and `completename` (GLPI
  auto-derives this second breadcrumb-path translation from `name`, so it needed its own explicit
  `DropdownTranslation::regenerateAllCompletenameTranslationsFor()` call, not just an UPDATE).
- Each of the 11 Service Catalog rubrics, and every service form within it, now gets a real
  identifying icon (computer for IT & SI, car for Flotte, building for Bâtiment, shield for
  Sécurité, people for RH...) instead of GLPI's generic default. Uses GLPI's own bundled
  illustration catalog (`Glpi\UI\IllustrationManager`, `public/lib/glpi-project/illustrations/
  icons.json`), no custom SVG import needed. Backfilled via migration for rubrics/forms created
  before this fix, guarded to skip anything already customized by hand.

Validated against the real GLPI 11.0.8 test instance with the real `post-only` (Self-Service)
account: `/ServiceCatalog` screenshot confirms distinct, recognizable icons per rubric and the
vendor-neutral names; DB confirms the renamed `ITILCategory`'s `name` and `completename`
translations both read correctly. Local suite green (phpunit 5/5, phpstan clean, php-cs-fixer
clean).

### Sprint 23 : Service Catalog (ROADMAP item 5) (2026-08-11)

Second item out of the real-GLPI-export audit and the biggest remaining ROADMAP gap: a self-service
catalog, "never done" since the original roadmap. GLPI 11 has an entirely native, dedicated system
for this (`Glpi\Form\Form`/`Question`/`Category`, `/Form/Render/N`, same subsystem
`HelpdeskFormBuilder`, Sprint 21, works with, not the classic `ITILTemplate`).

#### Changed
- New `ServiceCatalogBuilder`: for each selected `category_branches` branch, creates/reuses a
  `Glpi\Form\Category` catalog rubric (same icon/name as `CategoryBuilder`'s branch), then 23
  service forms across 7 branches (IT & SI, Bâtiment, Flotte, RH, Achats, Sécurité, Services
  Généraux), adapted from the production export, generalized rather than copied verbatim (dropped
  company-specific ones like "télétravail depuis l'étranger").
- Each service form has only Title + Description (`Question`, same minimal philosophy as
  `HelpdeskFormBuilder`), **no category field shown to the user**. The resulting ticket's category
  is fixed per service via `FormDestinationTicket`'s `ITILCategoryFieldConfig` with the
  `SPECIFIC_VALUE` strategy, pointing at the matching `ITILCategory` `CategoryBuilder` already
  built (resolved by name at build time, not hardcoded IDs, a service whose target category can't
  be resolved, e.g. its branch was deselected, is skipped rather than created without one).
  Confirmed via source (`Glpi\Form\Destination\CommonITILField\ITILCategoryFieldStrategy`) that the
  alternative `LAST_VALID_ANSWER` strategy would instead read from a "Category"-type question ,
  deliberately not used, since picking a specific *service* already implies the category.
- `AbstractConfigField::getKey()` (`Toolbox::slugify(static::class)`) used to build the destination
  `config` JSON key at runtime instead of hardcoding the string, matches exactly what GLPI's own
  admin UI produces.
- `Form::add()` already creates a first `Section` and a default `FormDestination` on its own
  (confirmed in `Form::post_addItem()`), reused instead of hand-building them.
- New `service_catalog_enabled` toggle, a new wizard step 6 (right after Catégories, since it
  depends on that tree already existing), `STEP_COUNT` 10→11, all later steps renumbered.

Validated against the real GLPI 11.0.8 test instance: ran the wizard, confirmed in DB 23
`glpi_forms_forms` rows across 11 `glpi_forms_categories` rubrics, and each
`glpi_forms_destinations_formdestinations.config` pointing at the correct `specific_itilcategory_id`
(spot-checked 4). **End-to-end test with the real `post-only` (Self-Service) account**: opened
`/Form/Render/7` ("Réinitialisation de mot de passe"), confirmed only Title + Description are shown
(screenshot), submitted it, and confirmed in DB the resulting `Ticket` row landed with
`itilcategories_id` correctly set to "Mot de passe & Réinitialisation" (id 136), automatically,
with no category ever shown to the user. Local suite green (phpunit 5/5, phpstan clean,
php-cs-fixer clean).

### Sprint 22 : French public holidays on the calendar (2026-08-11)

First item out of the real-GLPI-export audit: `glpi_holidays` ships empty on a fresh install
(confirmed), so SLA/OLA due dates keep counting through a public holiday until an admin adds them
by hand. Seeds the 8 fixed-date French public holidays.

#### Changed
- `CalendarBuilder` now optionally attaches 8 `Holiday` rows (Jour de l'An, Fête du Travail,
  Victoire 1945, Fête nationale, Assomption, Toussaint, Armistice 1918, Noël) to whichever calendar
  it builds, the shared one and any per-client MSP override, via the native `Calendar_Holiday`
  relation. `Holiday.is_perpetual = 1` makes `Calendar::isHoliday()` compare month/day only, so the
  reference year in `begin_date`/`end_date` is arbitrary.
- Deliberately excludes the 3 movable holidays tied to Easter (Lundi de Pâques, Ascension, Lundi de
  Pentecôte), GLPI's `Holiday` model has no "recompute from Easter" mechanism, only fixed
  month/day recurrence, so a movable date seeded once would silently go stale every year. Documented
  in the wizard rather than seeded and forgotten.
- New `calendar_holidays_enabled` toggle, a sub-option under the existing Calendar step (step 3),
  not a new step. Suggested `true` for every non-minimal profile.

Validated against the real GLPI 11.0.8 test instance: ran the wizard with the toggle on, confirmed
in DB all 8 holidays created with correct `begin_date`/`end_date`/`is_perpetual = 1`, and linked via
`glpi_calendars_holidays` to all 3 calendars present (the shared one plus 2 per-client MSP
overrides), confirming the per-client path also received holidays. Local suite green (phpunit
5/5, phpstan clean, php-cs-fixer clean).

### Fixed : plugin-list logo (2026-08-11)

The Marketplace plugin-list badge ("CG" initials) isn't driven by `configurationglpiauto.xml`'s
`<logo>` at all, confirmed in `Glpi\Marketplace\View::getPluginIcon()`: GLPI looks for a literal
`logo.png` at the plugin's own root directory and serves it via `/Plugin/{key}/Logo`, regardless of
the manifest. Restored `logo.png` at the plugin root (`misc/logos/logo.png`, added in Sprint 21,
only satisfies the manifest's marketing URL), both now present. Verified visually on the real test
instance: the real logo now replaces the "CG" badge.

### Sprint 21 : hide Urgency/Observers/Location on GLPI's native self-service forms (2026-08-11)

Real-world testing (a genuine `post-only` Self-Service login, not the Super-Admin preview tab)
caught a gap Sprint 19/20 missed entirely: GLPI 11's actual "Report an issue"/"Request a service"
self-service portal pages don't go through `TicketTemplate` at all, they're built on a separate,
newer form engine (`Glpi\Form\Form`/`Question`, `/Helpdesk`, `/Form/Render/N`). Every
`TicketTemplateHiddenField` configured in Sprint 19/20 had zero effect there, however it was set.

#### Changed
- New `HelpdeskFormBuilder`, a distinct class from `TicketTemplateBuilder` for this distinct GLPI
  subsystem: hides Urgency, Observers, and Location on both native forms (ids matched by name ,
  "Report an issue"/"Request a service", not hardcoded, same defensive convention used
  throughout). ITIL rationale for Urgency specifically: a base user has no visibility into real
  business impact and reliably rates their own issue as urgent, a documented ITSM anti-pattern;
  better decided by the service desk during triage (or derived from category) than self-reported.
  Location and Observers are staff/triage concerns, not something a base user needs to pick.
- `Glpi\Form\Question` has no "always hidden" visibility strategy, only `ALWAYS_VISIBLE`/
  `VISIBLE_IF`/`HIDDEN_IF` (`Glpi\Form\Condition\VisibilityStrategy`). Confirmed in
  `Engine::computeConditions()` that an empty condition list evaluates to `false`; paired with
  `VISIBLE_IF` (which returns that result as-is), an empty condition list is therefore permanently
  hidden, no dummy/always-false condition needed.
- New `helpdesk_form_hide_fields` toggle, a sub-option under step 9 (Modèles de tickets) rather than
  a new step, same screen, since it serves the same "simplify what a base user sees" goal, just
  through a different GLPI mechanism. Suggested `true` for every non-minimal profile.

Also fixed in passing: `configurationglpiauto.xml`'s `<logo>`/`<screenshots>` pointed at
`misc/logos/`/`misc/screenshots/` files that were never added to the repo, 404 since the manifest
was first written, caught by the official `glpi-project/plugin-ci-workflows` manifest validation
(pull_request-only, which is why it never showed up on a plain `dev` push). Removed the broken
screenshot entries; added a real logo (resized 1254×1254 → 512×512, 1.5MB → 297KB) at
`misc/logos/logo.png` and restored the `<logo>` entry.

Validated against the real GLPI 11.0.8 test instance: confirmed via a genuine `post-only`
(Self-Service profile) Playwright login, not the admin preview tab, which doesn't reflect real
self-service rendering, that Urgency/Observers/Location are gone from both
`/Form/Render/1` and `/Form/Render/2`, leaving only Category, User devices, Title, Description,
Attachments. DB confirmed all 6 expected question rows (3 fields × 2 forms) switched to
`visible_if` with empty conditions. Local suite green (phpunit 5/5, phpstan clean, php-cs-fixer
clean).

## [0.5.0] - 2026-08-10

Sprints 5 through 20: arbitrary per-node entity tree, calendar, SLA/OLA (flat and per-priority),
per-client/site overrides, graphic branding, a real topical ticket-category tree (11 selectable
top-level branches, up to 3 levels), element states, GLPI core general settings, and ticket
templates split by profile (minimal for base users, full qualification for staff). No breaking
changes, every addition is an opt-in toggle in the wizard, defaulting off except where a
configuration profile suggests it on.

### Sprint 20 : simplified template refinements: parent-only categories, real SLA/OLA hiding (2026-08-10)

Direct follow-up to Sprint 19, based on user testing of the real hidden-fields admin tab: the
simplified template should keep category access (just restricted to the 11 top-level branches, not
the ~92 leaf categories meant for staff triage) instead of hiding it outright, and "niveaux de
service" (SLA/OLA due dates) needed to actually be hidden, which an earlier version of
`TicketTemplateBuilder` silently failed to do.

#### Fixed
- `TicketTemplateBuilder` previously hand-resolved SearchOption IDs via `Ticket::
  getSearchOptionIDByField()`, and concluded SLA/OLA fields (`slas_id_tto`/`_ttr`, `olas_id_tto`/
  `_ttr`, `time_to_own`, `internal_time_to_own`/`_resolve`) weren't hideable, wrong: they're
  defined in `TicketTemplate::getExtraAllowedFields()` (a different method, on the template class,
  not the ticket class), which a real screenshot of GLPI's own "Champs masqués" tab caught. Rewrote
  to resolve every field through `TicketTemplate::getAllowedFields(true)` instead, the exact same
  authoritative map GLPI's own admin tab is built from, rather than re-deriving lookups by hand.

#### Changed
- Simplified template no longer hides `itilcategories_id`, category stays visible, but
  `CategoryBuilder` now sets `is_helpdeskvisible` only on the 11 top-level branches (`0` on every
  child), which is what GLPI's own ticket-creation category search option filters on for the
  Self-Service interface specifically (`CommonITILObject::rawSearchOptions()`, condition added only
  when `Session::getCurrentInterface() == 'helpdesk'`). A base user now picks a broad theme, not one
  of the ~90 leaf categories.
  - Existing installs: an explicit `ensureNotHidden()` cleanup call removes the now-stale
    `itilcategories_id` hidden-field row a Sprint 19 run would have already created.
- Simplified template now genuinely hides the "Niveaux de service" panel, all 7 SLA/OLA fields ,
  in addition to the fields already hidden in Sprint 19.

Also investigated and explained rather than built: restricting which entity a Self-Service user can
select at ticket creation isn't controllable via the ticket-template mechanism, `entities_id` isn't
part of `ITILTemplate`'s hideable-field set at all (confirmed reading `fields_panel.html.twig`: the
entity dropdown is gated only by `is_multi_entities_mode()`, and lists every entity the user's
account has access to). That's an account/entity-assignment concern, ROADMAP item 6
("Droits/profils GLPI par entité"), not yet built.

Validated against the real GLPI 11.0.8 test instance via Playwright: wiped the previously-created
category tree and re-ran the wizard fresh, confirmed in DB all 11 top-level branches have
`is_helpdeskvisible = 1` and all 92 children have `0`; confirmed the simplified template (id 2) has
exactly 20 hidden-field rows (all previously-missing SLA/OLA/duration fields now present, resolved
to the correct SearchOption `num`s) and no `itilcategories_id` entry; profile assignment unchanged
(Self-Service/Read-Only → simplified, all others → complete). Local suite green (phpunit 5/5,
phpstan clean, php-cs-fixer clean).

### Sprint 19 : ticket templates split by profile, project task state mapping (2026-08-10)

Two follow-up items requested right after Sprint 18. First: GLPI ships exactly 3 native
`ProjectState` rows ("New"/"Processing"/"Closed") but leaves the "Statuts des tâches"
unstarted/in-progress/completed bucket mapping unset, so project task progress tracking silently
does nothing, folded into `GeneralSettingsBuilder` as requested ("à ajouter avec les réglages
automatique déjà existant"), not a new step. Second: the ROADMAP's "Templates de tickets" gap,
now unblocked by Sprint 17's categories, user's explicit split: base users (Self-Service,
Read-Only) enter the least possible (title + description), every other profile gets the full
qualification interface (category, urgency, impact, priority, status...).

#### Changed
- `GeneralSettingsBuilder::projectTaskStateMapping()`: matches GLPI's 3 native `ProjectState` rows
  by exact name (not hardcoded IDs, an admin could have reordered/recreated them) and sets
  `projecttask_unstarted_states_id`/`_inprogress_states_id`/`_completed_states_id`. Skipped
  entirely if any of the 3 native names isn't found, rather than writing a guessed ID.
- New `TicketTemplateBuilder`: creates two `TicketTemplate` rows and wires them to GLPI's native
  per-profile override (`glpi_profiles.tickettemplates_id`, confirmed in `Profile.php`), a
  mechanism independent from, and requested instead of, per-category templates (industry practice
  research: per-category templates are usually a service-catalog concern, not a raw-category one;
  recommended sticking to one template per audience instead, which the user confirmed).
  - "Ticket simplifié (libre-service)": only `content` (Description) mandatory; `itilcategories_id`,
    `urgency`, `impact`, `priority`, `status`, `locations_id`, the 3 date/duration fields, and all
    assignment/observer actor fields are hidden. Assigned to `Self-Service` and `Read-Only`.
  - "Ticket complet (support)": `content`, `itilcategories_id`, `urgency` mandatory; nothing
    hidden. Assigned to every other existing profile (Observer, Admin, Super-Admin, Hotliner,
    Technician, Supervisor by default, but driven by "every profile not in the simplified list",
    not a hardcoded whitelist, a custom/renamed profile still gets the complete template).
  - Field `num`s are GLPI SearchOption IDs, resolved via `getSearchOptionIDByField()` (the same
    method `ITILTemplate::getAllowedFields()` itself uses) rather than hardcoded, except for the
    handful of actor pseudo-fields GLPI's own core hardcodes the same way (`_users_id_assign` etc.).
- New `ticket_template_enabled` toggle, step 9 of the wizard (`STEP_COUNT` 9→10).

Also resolved in passing: a user report of missing icons on a real "État" dropdown turned out not
to be a bug, `$_SESSION['glpi_dropdowntranslations']` is cached at login, so a session started
before the wizard created the translations doesn't see them until the next login. Confirmed via a
fresh Playwright session against the real Computer creation form (`states_id` select2 dropdown):
icons render correctly once the session is fresh.

Validated against the real GLPI 11.0.8 test instance via Playwright: reset the 3
`projecttask_*_states_id` keys to 0, reran the wizard, confirmed they resolve to the correct
native `ProjectState` IDs. Ticket templates: confirmed in DB the exact expected SearchOption `num`s
on both templates (14 hidden fields on the simplified one, 3 mandatory on each), profile
assignment (`Self-Service`→2, `Read-Only`→2, all others→3), and, on the real central ticket
creation form as Super-Admin, Description/Catégorie/Urgence show as mandatory (red asterisk) with
nothing hidden, matching the "complete" template. Local suite green (phpunit 5/5, phpstan clean,
php-cs-fixer clean).

### Sprint 18 : GLPI core general settings (2026-08-10)

User feedback with screenshots on GLPI's own general-settings pages: several core defaults are
unhelpful out of the box (notifications off entirely, merged action buttons, search/pagination
below results instead of above, no financial info by default, no new-ticket homepage widget). All
6 screenshot-shown settings implemented (2 mentioned explicitly in text plus 4 others visible in
the screenshots, notifications counts as 3 distinct `glpi_configs` keys, for 8 total).

#### Changed
- New `GeneralSettingsBuilder`: writes straight through GLPI core's own
  `\Config::setConfigurationValues('core', [...])` (not raw SQL) so the write goes through GLPI's
  normal cache/session invalidation. Referenced with a leading `\` throughout, this plugin has its
  own `Config` class in the same namespace, so a bare `Config::` call here would resolve to the
  wrong class.
- 8 `glpi_configs` (context `core`) keys set: `use_notifications`, `notifications_mailing`,
  `notifications_ajax` (the 3 notification sub-toggles), `timeline_action_btn_layout` →
  `Config::TIMELINE_ACTION_BTN_SPLITTED` (split Répondre/Observation/Solution buttons instead of
  merged), `show_search_form`, `search_pagination_on_top`, `show_jobs_at_login`,
  `auto_create_infocoms`. Keys and their matching French labels confirmed by grepping GLPI's own
  Twig setup templates (`setup_notifications.html.twig`, `preferences_setup.html.twig`,
  `assets_setup.html.twig`), not guessed.
- New `general_settings_enabled` toggle (`Config`), instance-wide, not per-entity/per-client ,
  unlike calendar/SLA these settings don't vary by org size, same reasoning already applied to
  categories/states, so it's suggested `true` for every non-minimal profile.
- Step 8 (Réglages généraux) added to the wizard: single master toggle plus a read-only list of
  what gets changed (all-or-nothing, since `GeneralSettingsBuilder::apply()` itself is
  all-or-nothing, no granular sub-toggles for 8 keys that all point the same direction).
  `STEP_COUNT` 8→9, Récapitulatif renumbered 8→9 with a new "Réglages généraux" recap line.

Validated against the real GLPI 11.0.8 test instance via Playwright: confirmed all 8 keys read `0`
before running the wizard, ran the wizard with the new step's toggle checked, confirmed all 8 keys
read `1` afterward via direct DB query, including `timeline_action_btn_layout = 1`, matching
`Config::TIMELINE_ACTION_BTN_SPLITTED`. Flash message includes "Réglages généraux GLPI appliqués."
Local suite green (phpunit 5/5, phpstan clean, php-cs-fixer clean).

### Sprint 17 : real topical category tree, replacing the ITIL-type one (2026-08-10)

Sprint 16's "one category per ITIL type" (Incidents/Demandes/Problèmes/Changements) turned out to
be pointless: `Ticket` already has a native `type` field for Incident/Demande, and Problem/Change
are already their own GLPI object types, not ticket sub-types, a category per type duplicated a
distinction GLPI already makes elsewhere. Replaced with what the user actually needed: a real
topical category tree (IT & SI, Bâtiment & Moyens Généraux, Flotte Automobile, RH, Achats,
Sécurité, Services Généraux, Administratif, Communication, Qualité, Maintenance Industrielle), up
to 3 levels deep, ~92-115 categories depending on which of the 11 top-level branches are selected.

#### Changed
- `CategoryBuilder` rewritten: recursive tree builder (`itilcategories_id` already supports
  arbitrary parent/child nesting, same mechanism as `Entity`, reused `EntityBuilder`'s recursion
  pattern) instead of 4 flat rows. Every category gets all 4 `is_incident`/`is_request`/
  `is_problem`/`is_change` flags, the category doesn't decide which ticket type it's usable for,
  that's the orthogonal, native concern the old version wrongly conflated with categorization.
- `category_branches` (JSON, new `Config` field): each of the 11 top-level branches is
  independently selectable, an organization without a vehicle fleet or industrial maintenance
  doesn't have to end up with those branches. All 11 selected by default on a fresh install/
  profile suggestion (trim what doesn't apply, easier than re-checking from nothing).
- Icons (`category_icons_enabled`, same mechanism as `State` from Sprint 16, a
  `DropdownTranslation` on `fr_FR`/`name`, since GLPI renders that value as escaped plain text,
  never HTML) only on the two levels the user actually gave an emoji for; leaf bullet items never
  had one in the original list.
- Confirmed with the user: parenthetical text in the original list (e.g. "Accessoires (Dock USB-C,
  Webcam, Casque, Clavier, Souris, Batterie)") is example/guidance text for the admin, not a 4th
  tree level, becomes each node's `comment` field instead, keeping the tree at the stated 3
  levels (N1/N2/N3).
- Step 5 (Catégories) gets one checkbox per top-level branch plus an icon toggle, both feeding a
  read-only recursive preview (new Twig macro, `_self.category_tree()`), same "point of entry,
  not final" philosophy as every other step in this wizard.
- Migration hides (`is_helpdeskvisible = 0`, not deleted, `ITILCategory` has no soft-disable
  flag, and these are real objects that could already have tickets attached) the 4 old root
  categories from Sprint 16 on upgrade, restricted to exact-name matches at the root so nothing an
  admin created themselves gets touched.

Validated against the real GLPI 11.0.8 test instance via Playwright: 11 branch checkboxes render,
unchecking a branch hides its preview subtree live, icon toggle shows/hides preview icons; on
submit with 2 of 11 branches unchecked, exactly 92 categories were created (none from the excluded
branches) with the correct 3-level `itilcategories_id` hierarchy, "Accessoires" confirmed at
level 3 with its parenthetical content correctly landing in `comment`, not a level-4 category.
Screenshot of Configuration > Intitulés > Catégories ITIL compared directly against the requested
structure. Local suite green (phpunit 5/5, phpstan clean, php-cs-fixer clean).

### Sprint 16 : ticket categories (ITIL types) and element states (2026-08-10)

Two more items from the completeness audit, requested explicitly with a precise reference list for
the second one: ITIL-typed ticket categories, and the 14 asset/element states GLPI ships with
*none* of by default (confirmed: `glpi_states` is empty on a fresh 11.0.8 install, a genuine gap,
not a cosmetic one). Neither is a per-entity/per-client concept like calendar/SLA, a category
tree or a status list means the same thing across the whole instance, so both are instance-wide
(`entities_id => 0`, `is_recursive => 1`), with no per-client wizard panel needed.

#### Added
- `CategoryBuilder`: 4 starting `ITILCategory` rows (Incidents/Demandes/Problèmes/Changements),
  one per GLPI's native `is_incident`/`is_request`/`is_problem`/`is_change` flags, a defensible
  universal starting point (unlike the entity tree, ITIL's 4 base types aren't business-specific),
  admin renames/extends natively in GLPI afterward.
- `StateBuilder`: the 14 states, each with the exact name/comment provided, plus:
  - **Visibility** (`DropdownVisibility` rows), confirmed by reading `State::post_getFromDB()`
    that a visibility field defaults to *not visible* unless an explicit row says otherwise (the
    all-visible default only applies to GLPI's own blank "add new state" form), so only the ~9
    itemtypes that should show "Oui" (Computer, Phone, SoftwareLicense, Line, Contract, Unmanaged,
    Monitor, Peripheral, Printer) need a row, not the full ~30-itemtype list with "Non".
  - **Icons**, gated behind a "state_icons_enabled" checkbox, stored as a `DropdownTranslation`
    (fr_FR, field `name`), never on the `name` field itself, per instruction. Caught during
    validation: the translation `value` renders as *escaped plain text* in GLPI's UI, not HTML ,
    an `<i class="ti ...">` tag showed up literally instead of rendering, so the icon had to
    become a plain Unicode emoji prepended to the name instead, not markup. Fixed before this
    reached the user.
- Wizard grows two steps (5 "Catégories", 6 "Statuts des éléments"; Personnalisation/Récapitulatif
  shift to 7/8), each with a read-only preview (categories: name + ITIL type; states: name, with
  the icon shown/hidden live as the icon checkbox is toggled) before anything is created.
- `ConfigurationProfile::getSuggestedDefaults()`: both features suggested on for every non-minimal
  profile, unlike calendar/SLA they don't vary by org size or business model.

Validated against the real GLPI 11.0.8 test instance via Playwright: both preview lists render
correctly (4/14 rows), finish flash message confirms creation, and in the database: 4
`glpi_itilcategories` with the right flags, 14 `glpi_states` with the exact names/comments, 126
`glpi_dropdownvisibilities` rows (9 × 14, matching the intended "Oui" grid) and 28
`glpi_dropdowntranslations` rows (GLPI auto-mirrors `name` into `completename`). Screenshot of
Configuration > Intitulés > Statuts des éléments compared directly against the reference, emoji
icons render correctly next to plain-text names, matching what was asked. Local suite green
(phpunit 5/5, phpstan clean, php-cs-fixer clean).

### Sprint 15 : OLA, the internal commitment behind the SLA (2026-08-10)

Following a completeness audit against ITIL/ISO27001/GLPI best practices (requested by the user ,
see ROADMAP.md "Audit de complétude"): OLA (Operational Level Agreement) is the internal
commitment between the helpdesk and support teams that has to be met *before* the external SLA
deadline for the SLA to actually be kept (e.g. SLA "resolve within 4h" to the customer ⇒ internal
OLA "tier 1 triage within 30min, tier 2 diagnosis within 2h"). Confirmed in GLPI core: `OLA`
extends the same `LevelAgreement` base class as `SLA`, `glpi_olas` has the identical schema to
`glpi_slas`, and, the key finding, OLA attaches to the *same* `SLM` container as SLA (same
`slms_id`), so one "Niveau de service" naturally carries both. `RuleTicket` already had
`olas_id_tto`/`olas_id_ttr` as valid actions alongside `slas_id_tto`/`slas_id_ttr`.

#### Added
- `Config` gains `ola_enabled`/`ola_tiers` (same 6-priority-level shape as `sla_tiers`), plus a
  tighter `DEFAULT_OLA_TIERS` starting point (OLA has to land before its paired SLA). Per-client
  override (`settings.sla`, Sprint 13/14) gains `ola_enabled`/`ola_tiers` as sibling keys rather
  than a separate `settings.ola` object, an OLA only ever exists attached to its client's SLA/SLM,
  so nesting it separately would just be two objects that always have to agree on which client
  they belong to.
- Step 4's shared section gets an "Ajouter des engagements internes (OLA)" toggle under the SLA
  table, revealing a second 6-row table (only shown/meaningful when SLA itself is enabled, OLA
  doesn't stand alone in this plugin's model). The per-client SLA panel gets the same, inside its
  "custom" block.
- `SlaBuilder::buildSlm()` now creates OLA rows in the *same* SLM as SLA when enabled, no second
  container class needed. `getOrCreateSla()` generalized to `getOrCreateLevelAgreement(string
  $class, ...)`, serving both `SLA::class` and `OLA::class` (identical schema, only the class
  differs). `assignOne()` adds `olas_id_tto`/`olas_id_ttr` `RuleAction`s onto the *same* rule that
  already assigns the SLA for that priority/entity, still 6 rules per entity, not 12.

Validated end-to-end against the real GLPI 11.0.8 test instance via Playwright: enabled shared
SLA+OLA with distinct values, confirmed the 6-row OLA table renders and the finish flash message
mentions both; in the database, the same `slms_id` carries both SLA and OLA rows, and each of the
6 rules for the test entity carries all 4 actions (`slas_id_tto`, `slas_id_ttr`, `olas_id_tto`,
`olas_id_ttr`). Created a real ticket with priority=Majeure via the entity's helpdesk form and
confirmed it received both the correct SLA ids *and* the correct OLA ids, the first sprint to
verify SLA and OLA together against an actual ticket, not just the database rows the wizard
produces. Local suite green (phpunit 5/5, phpstan clean, php-cs-fixer clean).

### Sprint 14 : SLA per priority level, not one flat delay for everything (2026-08-10)

Confirmed by research and the user (Sprint 13): real ITSM practice defines SLAs per ticket
priority, not one flat "prise en charge/résolution" pair for every ticket regardless of severity.
GLPI itself has 6 native priority levels (`CommonITILObject::getPriorityName()`, Très basse=1
through Majeure=6, computed from an instance-wide urgency×impact matrix) and documents assigning
SLAs via a `RuleTicket` matching on `priority`, the same mechanism `SlaBuilder` already used to
match on `entities_id`.

#### Changed
- `sla_tto_hours`/`sla_ttr_hours` (flat ints) replaced by `sla_tiers` (JSON, one
  `{tto_hours, ttr_hours}` pair per GLPI priority level 1-6). Migration reads the old singleton's
  flat value first and seeds all 6 levels with it, so upgrading doesn't silently lose the existing
  setting.
- Step 4's shared section is now a 6-row table (one per priority, labelled via GLPI's own
  `getPriorityName()` so it respects the instance's language) instead of two number fields.
- Per-client SLA panel (Sprint 13) gains a "Utiliser le SLA par défaut" checkbox, checked by
  default: checked → this client follows the shared table, nothing stored for it (same
  no-override-means-shared principle as Sprint 13). Unchecked → its own 6-row table, pre-filled
  from the shared table's current values as a starting point rather than blank fields.
- `SlaBuilder` now builds 12 `glpi_slas` rows per SLM (6 levels × TTO/TTR) and one `RuleTicket`
  per (entity × priority level) instead of one flat pair and one rule per entity ,
  `getOrCreateSla()`'s uniqueness key gained `name` since 6 TTO rows now share the same
  `slms_id`+`type`.

#### Fixed
- **SLA assignment rules never actually fired on a real ticket, since this plugin started
  creating them (Sprint 6/7), not something introduced this sprint.** `SlaBuilder::assignOne()`
  created each `RuleTicket` without `is_recursive => 1`; GLPI's `RuleCollection` only evaluates a
  rule for its own `entities_id` (root, 0 by default) unless it's marked recursive, so it was
  silently skipped for every ticket created in any sub-entity, the only kind of entity this
  plugin ever assigns an SLA to. Every previous sprint's validation checked that the
  `RuleTicket`/`RuleCriteria`/`RuleAction` rows existed in the database with the right values, but
  never actually created a real ticket to confirm GLPI's rule engine assigned anything, this
  sprint's end-to-end Playwright check (create a ticket with a known priority, read back
  `slas_id_tto`/`slas_id_ttr`) is what caught it. Existing rule rows from earlier sprints are
  fixed by a migration (`$DB->update` on `is_recursive`), new ones are created correctly.

Validated against the real GLPI 11.0.8 test instance via Playwright: shared table renders 6 rows
with correct priority labels; a client with "Utiliser le SLA par défaut" unchecked correctly
pre-fills from the shared table and its own override for one level (Majeure, set to 99h/199h)
lands in the database exactly as entered (12 distinct `glpi_slas` rows, 6 `RuleTicket` rows with
`entities_id` + `priority` criteria); a ticket created directly via the entity's helpdesk form
with priority=Majeure correctly received `slas_id_tto`/`slas_id_ttr` matching that override, the
first time this plugin's SLA assignment has been verified against a real ticket rather than just
the database rows the wizard produces. Local suite green (phpunit 5/5, phpstan clean, php-cs-fixer
clean).

### Sprint 13 : calendar and SLA can differ per site/client (2026-08-10)

Documented as a known gap in ROADMAP.md since Sprint 11: multi-entity mode built exactly one
shared calendar and one shared SLA for the whole tree, whether the admin picked "plusieurs sites
d'une même entreprise" or "plusieurs entreprises clientes", in reality every client/site tends to
have its own opening hours and its own service commitment.

#### Added
- Steps 3 (Calendrier) and 4 (SLA) each get a "différent par site ou client" toggle, shown for
  any multi-entity mode (not just MSP, widened from the original plan after user feedback: a
  same-company multi-site org can just as reasonably want per-site hours). OFF (default): exactly
  today's shared behavior, untouched. ON: one panel per top-level tree node (client/site), each
  with its own enabled/days/hours (calendar) or enabled/TTO/TTR/astreinte (SLA), a site with no
  override falls back to the shared calendar/SLA, unchanged from before this sprint.
- No new database column: the override lives inside the existing `entity_tree` JSON column, as an
  optional `settings.calendar`/`settings.sla` object on top-level nodes only (see
  `Config::sanitizeTree()`), reuses the tree's existing single-hidden-field sync mechanism
  instead of a second data channel that would need to stay aligned with the tree by index.
  `_entity_structure_fields.html.twig` exposes `window.cgaTree` (live reference) and a
  `cga:tree-changed` DOM event so steps 3/4 can react when a client is added/renamed/removed in
  step 2 without a tighter coupling between the two scripts.
- `CalendarBuilder`/`SlaBuilder` gain `buildFromOverride()` (same logic as `build()`, from a
  per-client settings array instead of `$config->fields`, named after the client) and `assignMap()`
  (a different calendar/SLA per entity instead of one for all of them), the existing `build()`/
  `assignToEntities()` are untouched, still the shared-path default.
- `front/wizard.php`'s finish handler now pairs each `EntityBuilder::build()` result with its
  matching top-level tree node (same index) to pick override vs. shared per client, the shared
  calendar/SLA is still built eagerly up front (not lazily), so which pairing every non-overridden
  client falls back to no longer depends on iteration order.

Validated against the real GLPI 11.0.8 test instance via Playwright (ephemeral
`mcr.microsoft.com/playwright` container on the `docker-compose.test.yml` network, no browser
installed on the host): built a 2-client MSP tree, gave each client its own calendar hours and SLA
hours, left a third client on the shared settings, submitted, and confirmed in the database that
each overridden client got its own `glpi_calendars`/`glpi_slms` row with the right hours and the
right entity → calendar linkage, while the non-overridden client correctly pointed at the shared
"Horaires standard" calendar.

Also researched (web search, sources in ROADMAP.md) and confirmed with the user: real ITSM
practice defines SLAs per ticket priority (P1-P4), not one flat delay for everything, and GLPI's
own documented mechanism for this, a `RuleTicket` matching on `priority`, is the same primitive
`SlaBuilder` already uses to match on `entities_id`. Deliberately not built in this sprint (would
mean redesigning the SLA data model mid-sprint); captured as the next one in ROADMAP.md instead,
along with a "SLA par défaut vs personnalisé par client" design sketch from the user.

### Sprint 12 : plain-language profiles, no acronyms (2026-08-10)

Testing Sprint 11 surfaced two more issues, both fixed here:

1. Step 1 still listed PME/ETI/MSP as unexplained acronyms, not usable by someone who doesn't
   already know GLPI/business jargon, and the plugin's whole point is to make GLPI configuration
   approachable for novices, not just professionals.
2. Once framework-vs-size was untangled in Sprint 11, PME/ETI/Grande entreprise started returning
   *byte-for-byte identical* suggested defaults, three acronym-labeled options that silently did
   the same thing is worse than clutter, it's actively misleading.

#### Changed
- `ConfigurationProfile::getTypes()` down to 4 plain-French options, no acronyms: "Installation
  simple", "Plusieurs sites ou services (une seule entreprise)", "Plusieurs entreprises clientes
  (infogérance)", "Personnalisé". Each now has a short `description` shown under its label in the
  wizard (e.g. "Un seul site, pas de sous-structure").
- Install/upgrade migration deactivates the old `sme`/`eti`/`enterprise` rows (same
  deactivate-don't-delete approach as Sprint 11's `iso27001`/`itil` cleanup) and renames/inserts
  rows for the surviving 4 types.
- Removed `front/config.php` + `templates/config_form.html.twig`: a second, older single-page
  settings screen (entity mode + tree only, no calendar/SLA/branding/profile) that predates the
  wizard and was still wired to the "configure" wrench icon on Configuration > Plugins, landing
  there instead of the wizard is what "je n'ai qu'un truc dans le paramétrage du plugin" was about.
  `Hooks::CONFIG_PAGE` in `setup.php` now points at `front/wizard.php`, same as the main menu
  entry, a single coherent entry point regardless of how the admin gets there.

#### Fixed
- **`ConfigurationProfile::getSuggestedDefaults('msp')` never actually applied its own SLA
  override.** `['entity_mode' => ...] + $goodPracticeBaseline + ['sla_tto_hours' => 1, ...]`, PHP's
  `+` operator keeps the *left* array's value on a key collision (unlike `array_merge()`), so once
  `$goodPracticeBaseline` had already set `sla_tto_hours` to 4, the trailing `+ [...]` override was
  silently discarded. MSP was suggesting the generic 4h/48h SLA with astreinte off instead of its
  intended 1h/8h with astreinte on. Caught by the Playwright validation added this sprint (see
  below), switched to `array_merge()`.

Validated with a Playwright script run via an ephemeral `mcr.microsoft.com/playwright` container
joined to the `docker-compose.test.yml` network (no browser installed on the host) against the
real GLPI 11.0.8 test instance: logged in, confirmed the plugin's main menu entry and the
"configure" wrench icon on Configuration > Plugins both open the wizard directly, confirmed the 4
profile labels/descriptions render as expected, confirmed picking "Plusieurs entreprises clientes"
sets `entity_mode=multi_msp` + astreinte checked + SLA 1h/8h, and picking "Plusieurs sites ou
services" sets `entity_mode=multi_same_company` + astreinte unchecked + SLA 4h/48h. Local suite
green (phpunit 5/5, phpstan clean, php-cs-fixer 0 files).

### Sprint 11 : profiles are a size choice, not a framework choice (2026-08-10)

Sprint 10 (below) made profile choice pre-fill later steps, but conflated two different
questions: `getSuggestedDefaults()` treated ITIL and ISO 27001 as if they were org sizes on the
same footing as PME/ETI/Grande entreprise/MSP. Proof it never made sense: `'itil'` and
`'enterprise'` returned *exactly* the same values (same entity mode, same calendar, same SLA
2h/24h), a coincidence that only happens when a distinction was never really implemented. ITIL
and ISO 27001 are practice frameworks any organization can follow regardless of size, not a size
category, a small company can be ISO 27001 certified, a large one might follow no formal
framework at all.

#### Changed
- `ConfigurationProfile::getTypes()` drops `'iso27001'`/`'itil'`, back to 6 profiles (minimal,
  sme, eti, enterprise, msp, custom). A calendar-scoped SLA *is* the ITIL/ISO27001 baseline, so
  every non-minimal profile now suggests one by default instead of only the "advanced" ones.
- Install/upgrade migration deactivates (`is_active = 0`, not deleted) any existing `iso27001`/
  `itil` profile rows so they stop appearing in the wizard without losing data.
- `ConfigurationProfile::getSearchURL()` now points the plugin's main admin menu entry straight
  at the wizard instead of the generic profile CRUD list (`front/profile.php`), that list wasn't
  useful as a landing page, the wizard is the actual point of entry.

#### Added
- New `sla_astreinte` setting (wizard step 4): on-call/standby coverage outside opening hours.
  GLPI treats `SLM.calendars_id = 0` as "no calendar" = 24/7 countdown (confirmed in core
  `SLM.php`), the same mechanism the codebase already used by accident when no calendar existed;
  `SlaBuilder` now uses it deliberately when astreinte is enabled, instead of the built business
  calendar. MSP profile suggests astreinte on by default (round-the-clock contractual coverage is
  characteristic of that business model, not of being "bigger"), every other profile suggests it
  off.
- `ROADMAP.md`: documented two follow-up gaps found while testing this, calendar hours are a
  single begin/end pair applied to every checked day (no per-day hours, no lunch-break split), and
  "multi-entité même entreprise" vs "MSP" have zero behavioral difference today (verified nothing
  in `EntityBuilder`/`CalendarBuilder`/`SlaBuilder`/`BrandingBuilder` reads `entity_mode` besides
  which wizard radio pre-checks), a real MSP distinction needs per-client calendar/SLA/branding
  and entity rights isolation.

Validated: local suite green (phpunit 5/5, phpstan clean, php-cs-fixer 0 files, `php -l` clean).
Migration verified against the real GLPI 11.0.8 test instance, `iso27001`/`itil` rows correctly
deactivated, `sla_astreinte` column present, plugin reactivates with no errors in
`files/_log/php-errors.log`. Full click-through validated via Playwright in Sprint 12 below (which
is also where that pass caught the MSP astreinte bug this sprint had actually shipped).

### Sprint 10 : Profile choice actually does something (2026-08-10)

Step 1 of the wizard ("Quel profil correspond le mieux à votre organisation ?") has always said
picking a profile would "pré-remplir les prochaines étapes", until now that was aspirational
text, the choice was only stored, nothing downstream read it.

#### Added
- `ConfigurationProfile::getSuggestedDefaults(string $type): array`, per profile type, a
  starting point for entity mode + calendar + SLA (e.g. "Installation minimale" suggests
  mono-entité and nothing else; "MSP" suggests multi-entité MSP with a tight 1h/8h SLA;
  "ISO 27001" suggests the same org shape as ETI/Enterprise but a much tighter 1h/4h SLA, since
  fast incident acknowledgement is the point of that profile). Deliberately never touches
  `entity_tree` itself, no realistic way to guess real client/site names, only the mode, so
  the admin still builds their own tree in step 2. "Personnalisé" returns no suggestions.
- Picking a profile radio in the wizard now live-applies its suggestions to steps 2-5's fields
  (entity mode, calendar toggle/days/hours, SLA toggle/hours), a starting point, not a lock-in;
  every field stays a normal input the admin can still change in later steps.

Validated with Playwright against a real GLPI 11.0.8 instance: picking "MSP" set entity_mode to
multi_msp, enabled the calendar, and set SLA to 1h/8h as expected; switching to "Installation
minimale" afterward correctly switched entity_mode back to mono.

## [0.4.0] - 2026-08-10

The arbitrary entity tree editor, plus repo hygiene: branch protection on `main`, and the CI
pipeline actually passing green for the first time (see Sprint 8's entry below for the fixes) ,
including reconciling with three Dependabot dependency-update PRs opened once
`.github/dependabot.yml` started working (`actions/checkout` v4→v7, `codecov/codecov-action`
v3→v7, `phpstan/phpstan` ^1.10→^2.2, `squizlabs/php_codesniffer` ^3.7→^4.0), all verified
locally before merging rather than accepted blind.

### Sprint 9 : Arbitrary entity tree, not just uniform levels (2026-08-10)

The entity-structure step's data model changed from "N levels, same shape repeated under every
top-level name" to a genuinely arbitrary tree: any node can have any number of children, at any
depth, independent of its siblings, e.g. "Client A" has 6 children and one of those has 3
children of its own while another has 2, and "Client B" has none.

#### Added
- `Config::getEntityTree()`/`entity_tree` column (JSON, replaces `entity_levels`/`level_labels`/
  `top_level_names`): an array of `{name, children}` nodes, recursively. `prepareInput()`
  sanitizes the whole tree server-side (trims names, drops empty-named nodes, caps depth at
  `MAX_LEVELS`) regardless of what the client sends.
- `_entity_structure_fields.html.twig` rewritten as a real recursive tree editor: each node is a
  row (name input, "+" add-child button, "×" remove button) with its own children indented
  beneath; a top-level "+" adds another root node. The whole tree is serialized to one hidden
  `entity_tree_json` field on every change (rather than kept in sync via indexed input names,
  which would need renumbering siblings on every add/remove at an arbitrary depth). The live
  preview now renders the *exact* tree directly, no more "A"/"B" illustrative approximation,
  since the real shape is always fully known now.
- `EntityBuilder::build()` rewritten to walk the tree recursively; `describe()`/`topEntityIds()`
  updated to the new per-top-level-node result shape (`{name, entities_id, count}`).

Validated by building the exact asymmetric structure from the feature request, one client with
two sub-entities, only one of which has further sub-sub-entities, confirmed correct in
`glpi_entities` (`Entité racine > client 1 > sous test 1-1 > {sous sous test 1-1-1, sous sous
test 1-1-2}`, sibling `sous teste 1-2` with none, siblings `client 2`/`client 3` with none).

### Sprint 8 : SLA step, and CI was never actually green (2026-08-10)

#### Added
- New wizard step "Niveaux de service (SLA)" (now 6 steps, between Calendrier and
  Personnalisation): optional toggle + time-to-own/time-to-resolve delays (hours), creating a
  real GLPI SLM ("SLA standard") with two SLA entries under it.
- `SlaBuilder` (`src/SlaBuilder.php`). Unlike Calendar (a direct `Entity::calendars_id` field),
  GLPI has no per-entity "default SLA" field, confirmed by reading `Entity.php`: the
  `slas_id_tto`/`slas_id_ttr` fields live on `glpi_tickets`, only ever set by the business-rules
  engine. So `assignToEntities()` creates a real `RuleTicket` per entity ("entity is X" →
  "assign these SLAs on ticket creation") instead of an (impossible) Entity update, an initial
  version wrongly assumed a direct Entity field, caught before shipping by actually reading the
  core source rather than guessing from the Calendar precedent.
- Validated as strongly as this plugin's features get: not just a DB read of the created
  `RuleTicket`/`RuleCriteria`/`RuleAction` rows, but creating a **real `Ticket`** in the target
  entity and confirming GLPI's own rules engine auto-populated `slas_id_tto`/`slas_id_ttr` with
  the exact SLA IDs `SlaBuilder` created.

#### Fixed : CI trigger, and the licence-header check's own reference file
- `continuous-integration.yml`/`locales-sync.yml` watched a branch named `develop` in their
  `push`/`pull_request` filters; this repo's actual working branch (established Sprint 1) is
  `dev`, CI had never triggered on a single `dev` push before this, only caught by pushing and
  finding no run at all in `gh run list`, rather than a failed one.
- `tools/HEADER` (used by the reusable GLPI CI workflow's licence-header check, not a check of
  my own) was a fully-formatted PHP `/** ... */` comment block, but the tool that reads it
  (`glpi-project/tools`' `licence-headers-check`) treats the file as **plain text** and wraps it
  itself per file type (`/** */` for PHP, `{# #}` for Twig, `#` for YAML), matching a stripped
  line-by-line comparison against each file's actual header. A fully-formatted reference file
  made every single file compare as "outdated" against itself, and `--fix` (before this was
  understood) wrapped the existing header inside a *second* one, corrupting several files with
  an unterminated comment (caught by `php -l` before it was committed, reverted, redone
  correctly). Root cause confirmed by reading the tool's own comparison source, not guessed.

#### Fixed : the CI pipeline had never actually run successfully, on any commit
Every push (including every release tag so far) failed CI; nothing had surfaced this because
this plugin's actual releases are validated by the separate, real `release.yml` workflow, not
by `continuous-integration.yml`. Root causes, all inherited from the original fictional
scaffold and never exercised before now:
- `composer.json`'s dev-only `vimeo/psalm`/`rector/rector`/`phpmd/phpmd` were never actually
  used by anything (only `phpstan`/`php-cs-fixer` are real, working checks), worse,
  `vimeo/psalm` pulls in `amphp/amp` as a transitive dependency, which **fatally conflicts**
  with GLPI core's own `amphp/amp` copy the moment both get autoloaded in the same PHP process
  (`Cannot redeclare Amp\delay()`), breaking the reusable `glpi-project/plugin-ci-workflows`
  job outright, every other job in the workflow depends on it, so nothing downstream ever ran.
  Removed all three; `.github/workflows/continuous-integration.yml`'s `psalm`/`rector` jobs
  removed to match.
- `phpstan.neon` had `paths: []` (from an earlier fix that scoped out all GLPI-dependent code
  without leaving anything in), PHPStan itself errors on an empty `paths` list rather than
  analysing nothing. Added `tests/Unit` (see below) as a real, non-empty, analysable path.
- `.php-cs-fixer.php`'s large hand-written rule list referenced half a dozen renamed/nonexistent
  PHP-CS-Fixer option and rule names (e.g. `trailing_comma_in_singleline`,
  `native_type_declaration_spacing`, `braces.position_after_functions`,
  `cast_spaces.spacing`, `function_declaration.closure_fn_spacer`), every one a hard error, not
  a style violation. Also had `array_syntax`/`list_syntax` set to `'long'`, which would have
  silently rewritten this entire codebase's `[]` arrays to `array()` the first time anyone ran
  `--fix` instead of `--dry-run`. Replaced with a much smaller, verified-correct rule set.
- The `validation` job's "Check for duplicates" step ran `composer dups`, not a real Composer
  command (removed); its `dependabot` job ran `composer audit` with no prior `composer install`
  step, which needs a lockfile/installed packages to audit against (added the missing install
  step); its YAML validation used yamllint's strict defaults (80-char lines, mandatory `---`,
  no `on:` truthy keys) against real GitHub Actions files that violate all three by convention
 , added `.yamllint.yml` relaxing exactly those three, which is standard practice for
  repos with Actions workflows, not a weakening of real checks. `.github/dependabot.yml` had a
  fictional `npm` ecosystem entry (no `package.json`/JS anywhere in this repo) and two invalid
  keys (`pr-priority`, `milestone: 0`), removed.
- `tests/Unit/EntityBuilderTest.php` + `phpunit.xml.dist`: the `phpunit` CI job had nothing to
  run against (zero GLPI-independent code existed). Added real tests for `EntityBuilder`'s two
  pure static helpers (`describe()`, `topEntityIds()`), confirmed these genuinely run without
  a GLPI bootstrap, unlike everything else in this plugin.

## [0.3.0] - 2026-08-10

The wizard's branding step (real primary-color customization).

### Sprint 7 : Branding step (2026-08-10)

#### Added
- New wizard step "Personnalisation graphique" (now 5 steps, between Calendrier and
  Récapitulatif): optional toggle + color picker to apply a primary color to the created
  entities' interface, using GLPI's own built-in `Entity::enable_custom_css`/`custom_css_code`
  mechanism, no file writes, no touching GLPI's static assets.
- `BrandingBuilder` (`src/BrandingBuilder.php`): generates a `:root { --tblr-primary: ...;
  --tblr-primary-rgb: ...; }` override and sets it as the target entities' custom CSS.
- `Config` gained `branding_enabled`/`branding_primary_color`, migrated in for existing
  installs.

Validated against a real GLPI 11.0.8 instance, including a visual check (not just a DB read):
after applying a red (`#ff0000`) primary color via the wizard, `.btn-primary`'s actual computed
`background-color` was confirmed `rgb(255, 0, 0)`, and a screenshot shows the "Ajouter" button,
active-menu highlight, and user avatar all rendering in red.

## [0.2.0] - 2026-08-10

Real entity creation, the setup wizard, and the calendar step, see below for the sprint-by-sprint
detail.

### Sprint 6 : Calendar step (2026-08-10)

#### Added
- New wizard step "Calendrier" (now 4 steps: Profil → Entités → Calendrier → Récapitulatif):
  optional toggle to create a real GLPI `Calendar` with one `CalendarSegment` per selected
  weekday (Lun-Ven 08:00-18:00 by default), assigned to every top-level entity the wizard
  created (or to the root entity in mono-entité mode).
- `CalendarBuilder` (`src/CalendarBuilder.php`): idempotent (reuses a calendar of the same
  name, skips a segment that already exists at that day/time).
- `EntityBuilder::build()` return shape changed from a flat name list per branch to
  `['names' => [...], 'entities_id' => int]` so the wizard can hang the calendar off the right
  entity; `EntityBuilder::topEntityIds()` added for that lookup, `describe()` updated to match.
- `Config` gained `calendar_enabled`/`calendar_name`/`calendar_days`/`calendar_begin`/
  `calendar_end`, migrated in for existing installs.

Validated against a real GLPI 11.0.8 instance: enabling the calendar step with Lun/Mar/Mer
09:00-17:00 produced a real `Calendar` row named "Horaires Bureau" with exactly those three
`CalendarSegment` rows, and the mono-entité root entity's `calendars_id` pointing at it (GLPI
normalizes `calendars_strategy` to `0`, "see calendars_id", for any non-inherited, non-24/7
value; confirmed by reading `Entity::getSpecificValueToDisplay()`'s own resolution logic).

### Sprint 5 : Real, named entity branches (2026-08-10)

#### Added
- Optional "real names" field on the entity-structure step (wizard and standalone settings
  screen): a dynamic add/remove list, client names in MSP mode, first-level entity names in
  same-company mode (e.g. real site names). `EntityBuilder` now creates one full branch per
  name instead of a single generic-labelled template branch; still idempotent (re-applying
  after adding a name only creates what's missing). Leaving the list empty keeps the previous
  behaviour (one generic template branch) unchanged.
- The live preview now renders the *exact* real tree (one line per real name) once names are
  given, instead of the illustrative "A"/"B" two-example approximation, which is now only
  shown while no real names have been entered yet.
- `Config.top_level_names`, migrated in for existing installs.

Validated against a real GLPI 11.0.8 instance: entering three client names in the wizard
(Entreprise Dupont/Martin/Petit) produced exactly three full branches in `glpi_entities`; leaving
the field empty still produces the single generic-template branch as before.

### Sprint 4 : Setup wizard (2026-08-10)

#### Added
- `front/wizard.php` + `templates/wizard.html.twig`: the actual "assistant graphique" from the
  plugin's vision, a 3-step JS-driven wizard (progress bar, Précédent/Suivant, no page reload
  between steps), Profil (pick a `ConfigurationProfile`) → Entités (the mode/levels/labels
  live-preview screen, reused as-is) → Récapitulatif (summary of both, "Terminer" creates the
  entities for real). Reachable from a new "Lancer l'assistant" button on the profiles list.
- `templates/_entity_structure_fields.html.twig`: the entity-structure fields + live preview
  extracted out of `config_form.html.twig` into a shared partial so the wizard and the
  standalone settings screen (kept for quick later adjustments, per explicit request, the
  wizard isn't the only way in) render and behave identically with one copy of the logic.
- `Config.configurationprofiles_id`: records which profile the wizard's step 1 selected,
  migrated in for existing installs via `Migration::addField()`.
- Validated end-to-end with Playwright against a real GLPI 11.0.8 instance: full 3-step
  navigation, profile pick, MSP mode with 2 custom level labels, summary correctly reflecting
  every choice, and "Terminer" producing exactly `Client > Site > Departement` in
  `glpi_entities` with `configurationprofiles_id` saved.

#### Fixed
- `ConfigurationProfile::find()` in `front/wizard.php` was called with `['sort_order' => 'ASC']`
  as the order argument, `CommonDBTM::find()` passes `$order` straight through as GLPI query
  builder `ORDERBY` criteria, which expects a list of `"field ASC"` strings, not an associative
  array. The associative form silently ordered by the literal column name `ASC` (which doesn't
  exist), 500ing with `Unknown column 'ASC' in 'ORDER BY'`. Fixed to `['sort_order ASC']`.
- GLPI caches compiled Twig templates under `files/_cache`, edits to `.html.twig` files are not
  picked up automatically on the test image, which briefly made it look like the extracted
  `_entity_structure_fields.html.twig` partial wasn't being included. Documented in
  `docker-compose.test.yml`: clear `files/_cache` after any template change.

### Sprint 3 : Apply the entity structure for real (2026-08-10)

#### Added
- `EntityBuilder` (`src/EntityBuilder.php`): turns a saved `Config` into real GLPI `Entity`
  records, matching the settings screen's live preview shape exactly, mono-entité creates
  nothing (the GLPI root entity already is the single entity), multi-entité (same company)
  creates one template chain (one entity per configured level), multi-entité (MSP) nests that
  same chain under a "Client" placeholder entity. Idempotent: re-applying after tweaking a
  level's label reuses existing entities instead of duplicating them.
- "Enregistrer et créer les entités" button on the settings screen (`front/config.php`), next
  to the existing "Enregistrer" (save-only), with a confirmation prompt since it creates real
  data. Validated against a real GLPI 11.0.8 instance: applying `multi_same_company` with
  levels `Site`/`Service` created exactly `Entité racine > Site > Service` in
  `glpi_entities`, confirmed a second identical apply created zero duplicates.

## [0.1.0] - 2026-08-10

First real release. Nothing before this tag ever installed, see the historical note below.

### Sprint 2 : Entity structure settings (2026-08-10)

#### Added
- `Config` (`src/Config.php`): plugin-wide settings screen (Configuration > Plugins > wrench
  icon), a single settings row. First setting: the entity structure the future entity-creation
  wizard will build, mono-entité, multi-entité (same company), or multi-entité (MSP managing
  several client companies), with a configurable number of sub-entity levels (up to 5) and a
  label per level. Does not create any `Entity` yet; only records the shape for the wizard.
- `front/config.php` + `templates/config_form.html.twig`: settings form (Bootstrap
  card/form-check style, same visual language as remise-glpi/glpi-vulnerability-manager) with a
  live, client-side tree preview that re-renders on every change (mode switch, level count,
  level labels) with no page reload or server round-trip, validated interactively with
  Playwright against a real GLPI 11.0.8 instance.
- `Profile::RIGHT_CONFIG` (`plugin_configurationglpiauto_config`): dedicated right for this
  settings screen, granted to Super-Admin by default, same registration pattern as
  `RIGHT_PROFILE`.

### Note on the [1.0.0] entry below

The `[1.0.0] - 2026-08-07` entry that used to be here described a fully-featured release. It did
not correspond to the actual state of the repository: on 2026-08-10 the codebase consisted almost
entirely of documentation and CI scaffolding, `composer.json` referenced non-existent packages,
`phpstan.neon` pointed at files that didn't exist, and every class referenced by `setup.php` /
`hook.php` beyond a handful was never written, making the plugin impossible to install. Sprint 1
(below) rebuilds real, validated foundations from that point. The entry is kept below, relabeled,
for history rather than deleted outright.

### Sprint 1 : Infra & first real entity (2026-08-10)

#### Added
- Real plugin bootstrap (`setup.php`/`hook.php`) following the modern GLPI 11 plugin functions
  convention (`plugin_init_*`, `plugin_version_*`, `plugin_*_install/uninstall`,
  `plugin_*_check_prerequisites/check_config`), validated against a real GLPI 11.0.8 instance.
- `ConfigurationProfile` (`src/ConfigurationProfile.php`): the first real, working entity, a
  catalog of predefined configuration profiles (Installation minimale, PME, ETI, Grande
  entreprise, MSP, ISO 27001, ITIL, Personnalisé), with full CRUD (list, add, edit, delete) via
  `front/profile.php` / `front/profile.form.php`.
- `Installer` (`src/Install/Installer.php`): creates the plugin's schema and seeds the eight
  default profiles on install; drops it cleanly on uninstall.
- `Profile` (`src/Profile.php`): registers a dedicated `plugin_configurationglpiauto_profile`
  right in GLPI's standard profile matrix, granted to Super-Admin by default.
- `docker-compose.test.yml`: local GLPI + MariaDB stack for manual/CI-independent validation.

#### Fixed
- `composer.json` referenced `glpi-project/glpi` (not a real Packagist package, GLPI core is
  provided by the host instance, not a Composer dependency) and mis-named/irrelevant dev tooling
  (`rectorphp/rector`, `php-compatibility/php-compatibility`, `nunomaduro/larastan`, a Laravel
  tool with no relevance to a GLPI plugin). Fixed to only require what actually resolves.
- `phpstan.neon` included a non-existent stub file and a non-existent
  `vendor/glpi-project/tools/phpstan/glpi.php`. Rescoped to GLPI-independent code only (none
  exists yet, same constraint documented on the sibling glpi-vulnerability-manager plugin), and
  the CI workflow's PHPStan step updated to match.
- Namespacing the profile entity under `...\Entity\ConfigurationProfile` triggered GLPI's
  automatic table-name derivation to treat the `Entity` segment as GLPI's own core `Entity`
  class, producing a bogus many-to-many relation table name
  (`glpi_plugin_configurationglpiauto_entities_configurationprofiles`) instead of
  `..._profiles`, and fatally breaking install. Fixed by flattening the namespace and overriding
  `getTable()` explicitly, same lesson already documented on glpi-vulnerability-manager.
- Reusing GLPI's core `config` right for the profile CRUD screens 403'd on "Ajouter" for the
  built-in super-admin: `config` only ever grants READ/UPDATE (it models a per-entity singleton),
  never CREATE/PURGE. Fixed by introducing a dedicated plugin right (see `Profile` above).
- The `itemlink` search-option datatype on the profile's `name` column resolves its target
  itemtype via a reverse table-name lookup (`getItemTypeForTable()`), which fails for any class
  with a manually-overridden `getTable()` (see above), surfaced as a 500
  (`Class name must be a valid object or a string` in `SQLProvider::giveItem()`). Fixed by
  declaring `itemtype` explicitly in the search option instead of relying on the reverse lookup.

---

## [1.0.0] - 2026-08-07 (historical : description did not match the actual code, see note above)

### Added
- First stable release of Configuration GLPI Auto plugin
- All core features as described in the original README
- Complete wizard interface
- All deployment profiles (PME, ETI, Enterprise, MSP, ISO 27001, ITIL)
- All modules (Configuration, Calendars, SLA, Entities, Service Catalog, Templates, etc.)
- Audit mode for existing instances
- Blueprint export/import functionality
- Intelligent locations assistant with geocoding
- Comprehensive security features (dry run, backup, rollback)
- Detailed reporting system

### Technical Features
- Full PSR-12 compliance
- SOLID architecture principles
- Service-oriented design
- Repository pattern for data access
- DTO pattern for data transfer
- Dependency injection
- Centralized configuration
- Complete test coverage
- Internationalization support (French, English)

---

## Template Sections for Future Releases

---

### [Added]
- New features
- New modules
- New profiles
- New integrations

### [Changed]
- Breaking changes
- Behavior changes
- API changes
- Performance improvements

### [Fixed]
- Bug fixes
- Security fixes
- Performance fixes

### [Removed]
- Deprecated features
- Removed functionality
- Breaking changes

### [Security]
- Security vulnerabilities fixed
- Security improvements

### [Deprecated]
- Features that will be removed in future versions

---

## Notes

- **Breaking Changes** are marked with `BREAKING CHANGE:` prefix in commit messages
- **Security Fixes** are marked with `SECURITY:` prefix in commit messages
- **Deprecations** are marked with `DEPRECATED:` prefix in commit messages

---

[Unreleased]: https://github.com/parime/Configuration-glpi-auto/compare/v0.19.0...HEAD
[0.19.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.19.0
[0.18.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.18.0
[0.17.1]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.17.1
[0.17.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.17.0
[0.16.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.16.0
[0.15.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.15.0
[0.14.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.14.0
[0.13.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.13.0
[0.12.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.12.0
[0.11.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.11.0
[0.10.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.10.0
[0.9.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.9.0
[0.8.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.8.0
[0.7.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.7.0
[0.6.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.6.0
[0.5.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.5.0
[0.4.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.4.0
[0.3.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.3.0
[0.2.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.2.0
[0.1.0]: https://github.com/parime/Configuration-glpi-auto/releases/tag/v0.1.0
