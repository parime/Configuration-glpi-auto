[🇫🇷 Français](#-français) · [🇬🇧 English](#-english)

## 🇫🇷 Français

**Tutoriel : Utilisation de l'assistant**

Configurer une instance GLPI neuve à la main (entités, calendrier, SLA, catégories, statuts,
modèles, droits, personnalisation) prend habituellement plusieurs jours à un administrateur qui
découvre l'outil, avec le risque d'oublier un réglage important en cours de route. Cet assistant
condense ce travail en 19 étapes guidées : vous répondez à des questions sur votre organisation,
il construit la configuration correspondante, et vous voyez le résultat avant qu'il ne soit
appliqué. Ce tutoriel parcourt chacune de ces 19 étapes, avec une capture d'écran de chacune, pour
que vous sachiez exactement à quoi vous attendre, même avant d'avoir installé le plugin.

Les captures ci-dessous montrent le profil **« Plusieurs sites ou services »** : les
autres profils (Installation simple, Plusieurs entreprises clientes/MSP, Personnalisé)
pré-remplissent les mêmes étapes différemment, mais la structure du parcours est identique.

À tout moment, vous pouvez revenir en arrière avec **Précédent** sans perdre vos réponses : rien
n'est enregistré dans GLPI avant le Récapitulatif (étape 20, ou 21 avec l'étape « Inventaire
Docker »), à une exception près : les connexions de l'étape « Inventaire Docker » s'enregistrent
dès que vous cliquez sur « Enregistrer la connexion ». Vous pouvez donc parcourir tout
l'assistant pour voir ce qu'il propose, sans risque, avant de décider de valider quoi que ce soit.

### Étape 1 : Profil

Le point de départ : quatre profils prédéfinis (PME/ETI mono-site, plusieurs sites ou services,
plusieurs entreprises clientes/MSP, ou personnalisé). Le choix pré-remplit la structure d'entités,
le calendrier et les SLA des étapes suivantes avec des valeurs adaptées ; tout reste ajustable
ensuite, aucun choix n'est définitif. Un bouton **mode express** permet aussi de valider directement
avec les valeurs par défaut du profil choisi, sans parcourir les étapes suivantes : il convient à une
organisation sur un seul site. Vous n'avez qu'un réglage à revoir ? « Aller au récapitulatif », puis
« Modifier » sur la ligne concernée, vous y mène sans passer par toutes les étapes.

![Étape 1 : Choix du profil](screenshots/01-profil.png)

### Étape 2 : Entités

Construit l'arborescence d'entités : mono-entité, multi-site (une entreprise, plusieurs
sites/équipes), ou MSP (plusieurs entreprises clientes distinctes). Un nœud par site, profondeur
libre ; l'aperçu à droite se met à jour en direct à chaque ajout, sans rien enregistrer tant que
vous n'avez pas validé le récapitulatif final. C'est cette structure qui, plus tard, permettra de
différencier calendrier, SLA, logo ou droits par site ou par client, sans avoir à gérer plusieurs
instances GLPI séparées.

![Étape 2 : Structure des entités](screenshots/02-entites.png)

### Étape 3 : Lieux

Optionnel : associez une adresse (rue, ville, coordonnées GPS, alias, téléphone...) à n'importe
quelle entité de l'arborescence construite à l'étape précédente, à n'importe quelle profondeur.
Aucune adresse saisie, aucun lieu créé, comme sur une installation GLPI neuve. Un assistant
d'adresse optionnel (Nominatim/OpenStreetMap) propose des suggestions de rue pendant la saisie une
fois la ville et le pays renseignés, pour éviter les fautes de frappe qui rendraient une adresse
inexploitable sur une carte. Chaque entité peut aussi avoir des lieux enfants (bâtiment,
étage, salle...), et sa propre fiche adresse native GLPI (Entités > Adresse) peut être complétée en
même temps avec les mêmes coordonnées, plus téléphone/fax/site web/e-mail.

![Étape 3 : Lieux](screenshots/03-lieux.png)

### Étape 4 : Calendrier

Horaires d'ouverture et jours fériés français, utilisés ensuite par les SLA pour calculer les
délais réels (hors horaires non ouvrés) : sans ce réglage, un SLA "résolution sous 4h" décompterait
aussi les nuits et les week-ends, ce qui n'aurait aucun sens opérationnel.

![Étape 4 : Calendrier](screenshots/04-calendrier.png)

### Étape 5 : SLA

Seuils de résolution par priorité (SLA côté demandeur) et engagements internes (OLA), avec
escalade automatique N1 → N2 → N3 configurable : un ticket qui traîne remonte tout seul au niveau
de support supérieur avant que le délai ne soit dépassé, plutôt que de compter sur un technicien
qui surveille le tableau de bord en permanence.

![Étape 5 : SLA](screenshots/05-sla.png)

### Étape 6 : Catégories

Arborescence de catégories de tickets sur 3 niveaux, organisée par thème métier (IT, Bâtiment,
RH...). Chaque branche de premier niveau est sélectionnable indépendamment : une organisation sans
flotte automobile ou maintenance industrielle n'a pas à les garder, plutôt que de devoir supprimer
à la main des dizaines de catégories inutiles après coup.

![Étape 6 : Catégories](screenshots/06-categories.png)

### Étape 7 : Catalogue de services

Génère un catalogue en libre-service (formulaires GLPI natifs) à partir des catégories
sélectionnées à l'étape précédente : chaque service route automatiquement vers la bonne catégorie,
sans que l'utilisateur final ait à la choisir lui-même : il décrit son besoin en langage courant
("mon écran ne s'allume plus"), pas en jargon de classification ITIL.

Les formulaires ne posent que les questions utiles : dans « Arrivée d'un nouveau collaborateur »,
le modèle de portable n'est demandé que si l'ordinateur portable est coché ; dans « Signaler un
e-mail suspect ou un incident de sécurité », les questions sur l'e-mail n'apparaissent que pour un
e-mail suspect, et une urgence haute demande qui est touché. Le ticket reprend les réponses :
urgence, lieu, appareil concerné, responsable en observateur, approbation du responsable désigné,
et même la catégorie quand elle dépend de ce qui est signalé.

Il en va de même hors informatique : une fuite d'eau demande si l'arrivée d'eau est coupée, un départ
ne demande pas de contrat, une demande de paiement exige la facture et rappelle de vérifier un
changement de coordonnées bancaires, un accident du travail demande les faits et jamais de détail
médical.

Relancer l'assistant met à jour ces formulaires quand une nouvelle version du plugin les
améliore, sans créer de doublon. Un formulaire que vous avez modifié dans GLPI (question
renommée, destination ajustée, traduction ajoutée...) n'est plus jamais modifié par l'assistant.

![Étape 7 : Catalogue de services](screenshots/07-catalogue-services.png)

### Étape 8 : Statuts

Statuts d'éléments du parc (En stock, Affecté, En panne...), avec sélection individuelle de ceux à
créer : la base d'un inventaire exploitable, où chaque matériel a un état clair plutôt qu'une
colonne vide.

![Étape 8 : Statuts](screenshots/08-statuts.png)

### Étape 9 : Raisons d'attente

Raisons de mise en attente d'un ticket, chacune pouvant déclencher automatiquement un modèle de
suivi et une fréquence de relance : un ticket "en attente de pièce" relance le demandeur tout seul
au bon rythme, sans qu'un technicien n'ait à s'en souvenir.

![Étape 9 : Raisons d'attente](screenshots/09-raisons-attente.png)

### Étape 10 : Modèles de tickets

Deux modèles de ticket assignés automatiquement selon le profil GLPI de l'utilisateur : un
simplifié (titre + description) pour les profils de base, un complet (catégorie et urgence
obligatoires) pour le personnel technique ; chacun voit un formulaire adapté à son niveau, sans
configuration supplémentaire.

![Étape 10 : Modèles de tickets](screenshots/10-modeles-tickets.png)

### Étape 11 : Tâches & solutions

Bibliothèque de gabarits de tâches et de solutions réutilisables, classés par type (assistance,
résolution technique, sécurité, gestion des accès...), avec une salutation personnalisée générée
dynamiquement à partir du demandeur réel du ticket : un technicien insère un gabarit et obtient
un texte déjà personnalisé, pas un texte générique à retoucher à la main à chaque fois.

![Étape 11 : Tâches & solutions](screenshots/11-taches-solutions.png)

### Étape 12 : Suivis, validations & modèles

Gabarits de suivis (messages de relance/notification réutilisables), étapes de validation
(hiérarchique, technique, comité...), et modèles de changement/problème : de quoi couvrir les
processus ITIL Change/Problem Management dès le premier jour, sans les construire de zéro.

![Étape 12 : Suivis, validations & modèles](screenshots/12-suivis-validations.png)

### Étape 13 : Droits LDAP par entité

Optionnel : règles d'affectation automatique entité + profil par site lors d'une synchronisation
LDAP/AD, plus des règles par fonction/département indépendantes du site (ex. le groupe AD
« Finance » reçoit toujours tel profil, quel que soit le site de l'utilisateur) : un nouvel
utilisateur synchronisé depuis l'annuaire arrive déjà au bon endroit avec les bons droits, sans
intervention manuelle d'un administrateur GLPI.

![Étape 13 : Droits LDAP par entité](screenshots/13-droits-ldap.png)

### Étape 14 : Réglages généraux GLPI

Bascule des paramètres GLPI natifs recommandés : notifications, tâches automatiques, champs
masqués sur les formulaires en libre-service... des réglages que la documentation officielle de
GLPI recommande, mais qu'il faut connaître et retrouver un par un dans un menu par ailleurs très
dense.

**Double authentification** (GLPI 11 et plus) : le bloc « Double authentification » propose de
cocher la case native « Forcer 2FA » (onglet « Sécurité » du profil) sur les profils de l'interface
standard. Super-Admin, Admin et Technicien sont pré-cochés, mais la case principale reste
décochée : rien ne change tant que vous ne l'activez pas. Chaque profil indique si l'obligation est
déjà en place et combien de ses comptes n'ont pas d'application d'authentification. Chaque personne
configure son application à sa prochaine connexion ; décocher un profil ne retire jamais une
obligation existante (onglet « Sécurité » du profil). L'audit de configuration
liste les comptes à privilèges sans double authentification.

**Revue des comptes à privilèges** : l'audit de configuration signale aussi plus de 3 comptes
Super-Admin, les comptes de l'interface standard sans connexion depuis plus de 90 jours, ceux qui
ne se sont jamais connectés (créés depuis plus de 30 jours) et, quand un annuaire LDAP est actif,
plus d'un compte local à privilèges (un compte local de secours reste normal). Chaque compte est
un lien vers sa fiche ; rien n'est désactivé automatiquement.

**Sessions et ré-authentification (GLPI 12)** : la page d'audit vérifie les réglages de GLPI 12 qui
protègent les connexions ouvertes : ré-authentification avant les actions sensibles, nettoyage
automatique des sessions expirées, durée de « Se souvenir de moi » (7 jours au plus conseillés) et
conservation de l'historique des connexions. Elle signale les comptes à privilèges connectés
depuis plus de 24 heures et les autres comptes dont une session a plus de 7 jours, avec un lien
vers l'onglet « Sessions » de leur fiche. Aucune session n'est fermée automatiquement. Sous
GLPI 11, la section indique « Sans objet sous GLPI 11 » et le contrôle ne compte pas dans la note.

**Fin de support des systèmes et du matériel** (facultatif) : dans les réglages du plugin
(Configuration > Plugins, icône « Configurer », onglet « Fin de support »), cochez « Activer le
contrôle de fin de support », puis cliquez sur « Proposer les correspondances » : chaque système
d'exploitation reconnu du parc reçoit une ligne « Nom dans GLPI = produit » (par exemple
`Debian GNU/Linux = debian`). Vérifiez ces lignes, ajoutez vos modèles de matériel
(`iPhone 12 = iphone 12`) et enregistrez. Puis, dans Audit de configuration, carte « Fin de
support des systèmes et du matériel », cliquez sur « Télécharger les dates » : seul le site endoflife.date est contacté, et seulement à ce
moment-là. Les dates restent en base ; l'audit signale ensuite le matériel en service hors
support ou qui le sera dans le délai choisi (180 jours par défaut). Sans accès à Internet, cochez
le mode hors ligne et importez, dans le même onglet des réglages, le fichier JSON d'un produit
récupéré sur un autre poste.
« Créer les tickets » ouvre un ticket lié au matériel concerné ; rien n'est modifié sur le
matériel.

**Versions de GLPI et des plugins** : l'audit compare la version de GLPI installée à celle qu'a
trouvée la vérification native de GLPI (action automatique « checkupdate », désactivée par défaut
dans GLPI) et signale cette action quand elle est désactivée, n'a jamais tourné, ne tourne plus ou
a échoué. Pour les plugins, il lit la dernière version connue de la place de marché de GLPI, quand
une clé GLPI Network est enregistrée, et signale aussi les plugins installés mais désactivés, ceux
dont la mise à jour n'est pas terminée et ceux qui déclarent ne pas fonctionner avec la version de
GLPI en place. Le plugin ne fait aucun appel réseau propre et ne lance aucune mise à jour : chaque
constat renvoie vers la page des plugins ou la documentation de mise à jour de GLPI, avec le
rappel de sauvegarder la base avant. Le retard devient critique à partir de 3 versions publiées
(réglage « GLPI ou un plugin en retard d'au moins », onglet « Audit » des réglages du plugin ;
0 désactive le contrôle).

**Essais de connexion échoués et protection des connexions** : l'audit lit le journal des
événements de GLPI sur 7 jours et signale les comptes et les adresses IP qui cumulent les échecs de
connexion, les attaques réparties (un compte essayé depuis de nombreuses adresses) et un niveau de
journalisation trop bas (GLPI ne note les connexions qu'à partir du niveau 3, Configuration >
Générale, onglet « Système »). L'onglet « Connexions » des réglages du plugin propose en plus une
protection facultative, désactivée par défaut : après quelques échecs, le compte ou l'adresse est
bloqué quelques minutes, puis plus longtemps si les essais reprennent ; les demandes de
réinitialisation du mot de passe suivent la même règle. Pour l'activer, indiquez d'abord au moins un
compte d'administration de secours, jamais bloqué (mot de passe long et double authentification), et
le réseau interne parmi les adresses de confiance. Derrière un proxy inverse, déclarez son adresse :
sans cela, l'en-tête X-Forwarded-For est ignoré, car n'importe qui peut l'envoyer. Le même onglet
liste les blocages en cours, avec un bouton « Débloquer ». Si plus aucun administrateur ne peut se
connecter : compte de secours, adresse de confiance, fin du blocage, ou sur le serveur
`php bin/console plugins:configurationglpiauto:loginguard --unblock-all --disable` ; en dernier
recours, `define('PLUGIN_CONFIGURATIONGLPIAUTO_LOGINGUARD_OFF', true);` dans
`config/local_define.php` coupe la protection.

**Environnement de l'instance (recette, préproduction)** : l'onglet « Environnement » des réglages
du plugin indique ce qu'est ce GLPI : production (par défaut, rien ne change), préproduction,
recette, développement ou un libellé libre. Hors production, un bandeau de couleur s'affiche en haut
de chaque page, interface simplifiée comprise, et le titre de l'onglet du navigateur commence par le
nom de l'environnement ; une case l'affiche aussi sur la page de connexion. Le texte du bandeau
accepte les variables `{environnement}`, `{adresse}` et `{entite}`. Ce réglage reste propre au
serveur : un Blueprint ne le transporte pas, une restauration ne le change pas. Hors production,
l'audit signale ce qui agit encore à l'extérieur : notifications par courriel, collecteurs de
courriels, actions automatiques qui envoient des messages, des webhooks ou des statistiques, et une
adresse de l'application identique à l'adresse de production indiquée dans l'onglet.
**Analyse antivirus des documents (ClamAV)** : GLPI contrôle l'extension et la taille des fichiers
déposés, pas leur contenu. L'onglet « Antivirus » des réglages du plugin fait vérifier chaque
document par l'antivirus libre et gratuit ClamAV avant son enregistrement : pièces jointes des
tickets et des suivis, documents ajoutés à la main, pièces jointes reçues par le collecteur de
courriels. Désactivée par défaut ; aucun fichier n'est envoyé à un service en ligne. Installez
d'abord le démon clamd sur le serveur (paquet `clamav-daemon`, ou conteneur Docker
`clamav/clamav`), indiquez son adresse (`tcp://127.0.0.1:3310`, ou la socket Unix
`unix:///run/clamav/clamd.ctl`), cliquez sur « Tester la connexion » (le démon doit reconnaître le
fichier de test EICAR, sans danger), puis activez l'analyse. Un fichier infecté est toujours refusé,
avec un message qui en donne la raison. Si clamd ne répond pas, le document est accepté et
l'incident noté, sauf si vous choisissez de refuser tout document non analysé. Chaque refus figure
dans le journal antivirus (fichier, signature, compte, élément visé ; lien depuis l'onglet et
depuis l'audit) et, sur option, est envoyé par
e-mail à l'administrateur GLPI. Le contrôle d'audit « Analyse antivirus des documents » indique si
l'analyse est activée, si le démon répond et si sa base de signatures a moins de 7 jours.

**Exposition de l'instance** : la page d'audit montre ce qu'un visiteur sans compte pourrait voir ou
intercepter : adresse de GLPI en HTTP, cookie de session mal protégé, mode débogage, erreurs PHP
affichées, fichiers oubliés dans le dossier `public/` (copie de la base, archive, `phpinfo.php`),
dossiers `files/` et `config/` accessibles depuis un navigateur, en-têtes de sécurité absents. Pour
ces dossiers, GLPI envoie quelques requêtes à sa propre adresse, et à aucune autre : un fichier témoin
sans donnée est déposé puis supprimé, et aucun fichier de `config/` n'est lu. « Non vérifiable »
signifie que l'audit n'a pas pu conclure, par exemple parce qu'un conteneur ne joint pas sa propre
adresse : ouvrez alors l'adresse indiquée depuis un autre poste, sans être connecté ; elle doit
répondre « interdit » ou « introuvable ». Sous GLPI 12, une adresse interne est refusée par défaut :
la page d'audit indique la ligne à ajouter dans `config/local_define.php`. L'onglet « Audit » des
réglages du plugin permet d'arrêter ces requêtes et d'écrire une exception justifiée pour un écart
voulu (un GLPI de test en HTTP, par exemple). L'audit ne corrige rien : les réglages se font sur le
serveur.

**Accès par API** : la page d'audit montre les programmes qui peuvent lire ou modifier GLPI sans passer
par ses pages : clients d'API ouverts à toutes les adresses ou sans jeton d'application, connexion par
mot de passe, comptes d'administration ou désactivés qui ont un jeton, clients OAuth aux portées
étendues. Un jeton n'est jamais lu ni affiché, seulement le nom du compte ou du client. GLPI ne note
pas la dernière utilisation d'un client d'API : pour la connaître, réglez « Enregistrer les connexions »
sur « Historique » dans sa fiche ; sinon l'audit indique « Non vérifiable ». Si l'historique prouve
qu'un client n'a jamais servi, un bouton permet de le désactiver, après confirmation. Le délai (90 jours
par défaut) se change dans l'onglet « Audit » des réglages du plugin.

**Actions automatiques et notifications** : la page d'audit vérifie que GLPI fait bien ce qu'il doit
faire tout seul. Actions jugées indispensables (envoi et collecte des courriels, escalades, clôture,
purge) désactivées, jamais lancées, en retard ou lancées en mode « GLPI » (donc seulement quand
quelqu'un navigue) ; action bloquée « en cours » ; échecs des 7 derniers jours ; notifications en
attente trop nombreuses, trop anciennes ou abandonnées. La file est seulement comptée et datée : aucun
destinataire ni message n'est lu. Une action indispensable désactivée peut être réactivée après
confirmation. La liste des actions indispensables, les seuils et les exceptions justifiées se règlent
dans l'onglet « Audit » des réglages du plugin.

**Base de données** : la page d'audit regarde aussi la base de GLPI, sans rien y changer. Elle dit si le
serveur MariaDB ou MySQL est accepté par GLPI et encore maintenu, si des migrations de GLPI restent à
faire après une mise à jour (la commande exacte est affichée : sauvegardez la base, puis faites-la lancer
sur le serveur), et si des tables n'ont pas de clé primaire ou approchent de leur limite. Elle vérifie
ensuite les journaux : une durée de purge trop courte efface des traces utiles à une enquête, une purge
arrêtée fait grossir la base. Les plus grosses tables et l'évolution de la taille entre deux audits sont
affichées. Si le compte SQL de GLPI n'a pas le droit de lire une information, l'audit indique « Non
vérifiable ». Les durées conseillées (12 mois au moins pour les traces de sécurité), les seuils et les
exceptions justifiées se règlent dans l'onglet « Audit » des réglages du plugin.

**Configuration inutilisée** : la page d'audit montre ce qui ne sert plus depuis 12 mois (durée réglable) :
catégories de tickets, groupes, modèles et gabarits, profils, SLA et OLA, calendriers, entités, règles
désactivées. Chaque élément mène à sa fiche, avec la raison et le dernier usage daté. « Inutilisé » veut
dire que l'audit a cherché partout sans rien trouver : tickets, changements, problèmes, règles, modèles,
formulaires, entités, plugins. « À vérifier » veut dire que GLPI ne permet pas de le prouver ; par
exemple, il n'enregistre pas quel gabarit de solution a été choisi. Un élément récent, ou dont un
sous-élément sert encore, n'est pas signalé. L'audit ne regarde ni les recherches enregistrées, ni les
scripts externes : ouvrez la fiche avant de décider. Il ne change rien de lui-même et ne supprime jamais
un élément. Filtrez la liste par type, par état ou par nom ; « Exporter en CSV » la donne en entier. Pour
une catégorie ou un groupe « Inutilisé », cochez-le puis cliquez sur « Masquer les éléments cochés » : il
n'est plus proposé dans les listes de choix, sa fiche et les anciens tickets ne changent pas. L'audit
revérifie chaque élément avant de le masquer. Pour revenir en arrière, ouvrez l'entrée « Éléments masqués »
dans l'historique du plugin et cliquez sur « Rétablir les éléments masqués ». GLPI ne permet pas de masquer
les autres types : décidez depuis leur fiche. Si
vous ne voyez pas toutes les entités, il indique « Non vérifiable ». Avec GLPI 12, confirmez d'abord votre
mot de passe pour voir les groupes et les profils : un lien y mène. La période et les exceptions
justifiées se règlent dans l'onglet « Audit » des réglages du plugin.

**Vos propres contrôles** : dans l'onglet « Audit » des réglages du plugin, « Ajouter un contrôle »
surveille une règle de votre organisation. Exemple : dans GLPI, cherchez les ordinateurs sans lieu,
enregistrez cette recherche et rendez-la publique ; choisissez-la ensuite dans le contrôle et indiquez
« au plus 0 ». Vous pouvez aussi surveiller une valeur de configuration, comme la longueur minimale des
mots de passe. Les nombres affichés dépendent de vos droits. Le rapport par e-mail dit seulement si la
règle est respectée, sans nombre ni liste. Si la recherche est supprimée, redevient privée ou n'est pas
lisible, l'audit indique « Non vérifiable ». Une recherche qui contient « moi-même » ou « mes groupes »
n'a pas de sens dans une tâche automatique.

**Référentiels de sécurité** : l'audit affiche, à côté des constats, les numéros des mesures liées dans
ISO/IEC 27001:2022 (annexe A), CIS Controls v8.1 et le guide d'hygiène informatique de l'ANSSI. Filtrez
par référentiel, puis exportez le tableau en CSV ou en JSON pour préparer une revue. Ces correspondances
sont indicatives : elles ne prouvent pas une conformité, et « Aucun constat » veut seulement dire que
l'audit n'a rien trouvé à signaler dans GLPI. Le texte officiel de chaque mesure se lit dans le document
d'origine. Si le modèle d'e-mail de l'audit existait déjà avant la mise à jour, ajoutez-y la balise
`##problem.references##` pour y voir les mesures.

**Groupes des responsables (avec GRC Manager 2.132.0 ou plus)** : GRC Manager prévient des groupes de
responsables (RSSI, DPO, qualité, environnement...) selon les normes que vous suivez. L'étape 14 montre
ceux qui n'ont pas encore de groupe.

1. Laissez cochés les rôles voulus. Un rôle dont un autre groupe répond déjà est facultatif : il n'est
   pas coché.
2. Changez le nom d'un groupe si besoin. Si un groupe du même nom existe, l'étape le dit et l'utilise,
   sans en créer un second.
3. Cliquez sur « Créer les groupes cochés ». Les groupes sont créés tout de suite ; « Terminer » ne les
   crée pas. Avec GLPI 12, votre mot de passe peut être demandé.
4. Cliquez sur « Ajouter les membres » en face de chaque groupe : un groupe vide ne prévient personne.

Il faut le droit de créer des groupes dans GLPI et celui de modifier les réglages de GRC Manager. Un groupe
déjà choisi dans GRC Manager n'est jamais remplacé. Le déploiement direct d'un Blueprint ne crée que le
groupe RSSI, et seulement si son récapitulatif l'annonce.

![Étape 14 : Réglages généraux GLPI](screenshots/14-reglages-generaux.png)

### Étape 15 : Général & Outils

Intitulés transverses : fabricants, sources de demande, catégories d'utilisateurs, catégories de
la base de connaissances, rubriques documentaires (classification ISO 27001), évènements de
planning : le socle d'intitulés dont dépendent presque tous les autres modules de GLPI.

![Étape 15 : Général & Outils](screenshots/15-general-outils.png)

### Étape 16 : Projets

Types de projet et de tâche de projet, gabarits de tâches de projet, modèles de projet, catégories
et gabarits d'évènements de planning : pour piloter des projets internes (déploiement, migration...)
depuis GLPI plutôt que dans un tableur séparé.

![Étape 16 : Projets](screenshots/16-projets.png)

### Étape 17 : Personnalisation graphique

Couleur principale et logo, appliqués à l'interface GLPI : partagés pour toute l'instance ou
différenciés par client/site en mode multi-entité, pour qu'un client MSP reconnaisse ses propres
couleurs plutôt que celles d'un concurrent hébergé sur la même instance. Aperçu en direct de l'en-tête
GLPI pendant le réglage. Placée en dernier dans le parcours : c'est la partie la moins importante,
purement esthétique, qui ne doit pas retarder les réglages fonctionnels qui précèdent.

![Étape 17 : Personnalisation graphique](screenshots/17-personnalisation.png)

### Étape 18 : Configuration SMTP

Optionnel : révise directement les réglages d'envoi d'e-mail natifs de GLPI (serveur, port,
adresse d'expédition, identifiants, vérification du certificat TLS) : jamais une copie propre à ce
plugin, ces réglages sont écrits directement dans la configuration GLPI native. Le mot de passe
n'est jamais pré-rempli ni renvoyé au navigateur, même s'il y en a déjà un enregistré. Le test de
connexion se fait après avoir terminé l'assistant, depuis l'écran natif GLPI (Configuration >
Notifications) : GLPI n'y teste que la configuration réellement enregistrée, jamais un formulaire
en cours de saisie.

*(Capture d'écran à venir.)*

### Étape 19 : Réception des tickets par e-mail

Optionnel : GLPI relève une ou plusieurs boîtes aux lettres (par exemple support@ et
facturation@) et transforme chaque nouveau message en ticket ; une réponse à un ticket existant
devient un suivi de ce ticket. Pour chaque boîte : adresse, serveur, protocole (IMAP ou POP3),
sécurité et port, identifiant, mot de passe (facultatif, transmis à GLPI qui le chiffre, jamais
conservé par l'assistant ni exporté avec un profil), dossiers de rangement des messages traités et
refusés (IMAP), taille maximale des pièces jointes, et où ranger les tickets : entité, catégorie,
groupe en charge.

- Chaque boîte devient un collecteur GLPI (Configuration > Collecteurs) **créé désactivé** tant que
  « Activer la relève dès maintenant » n'est pas cochée ; relancer l'assistant met à jour la boîte
  de même adresse, sans doublon, et ne désactive jamais un collecteur déjà actif.
- L'entité se règle par une règle de collecteur (Administration > Règles > Règles d'affectation
  d'un ticket ouvert via un collecteur de courriels), la catégorie et le groupe par une règle
  métier des tickets : toutes restent visibles et modifiables dans GLPI.
- « Refuser les réponses automatiques » (recommandé) active les règles natives de GLPI
  (notifications de GLPI, en-tête Auto-Submitted) et ajoute le refus des messages d'absence et des
  erreurs de distribution (mailer-daemon, postmaster), sans réponse, pour éviter les boucles. En
  option : l'en-tête X-Auto-Response-Suppress, et le refus des expéditeurs hors des domaines
  autorisés.
- Les collecteurs déjà enregistrés s'affichent avec un bouton **Tester la connexion** : GLPI se
  connecte avec les réglages enregistrés et compte les messages, sans en relever ni en déplacer.

L'audit de configuration signale ensuite un collecteur en erreur, l'absence de règle d'entité
(chaque message serait refusé) et les risques de boucle (boîte relevée qui est aussi une adresse
d'envoi de GLPI, règles natives de refus désactivées).

### Étape 20 : Inventaire Docker (si le plugin est installé)

Cette étape n'apparaît que si le plugin **Inventaire Docker** (`dockerinventory`, version 0.7.0 ou
plus) est installé et actif. Elle déclare les sources qu'il lit, sans passer par ses écrans :

- **Portainer** : adresse et jeton d'accès d'un compte dédié. Un encadré rappelle les limites de
  Portainer CE : il n'a pas de rôle en lecture seule, et un utilisateur standard ne voit que les
  ressources en accès « Public » ou attribuées à son équipe.
- **What's Up Docker (WUD)** : adresse, et compte au rôle `ro` (lecture seule) si WUD demande une
  authentification.
- **Harbor** : adresse, compte robot en lecture (pull), hôte dans les images s'il diffère, et
  **registres maîtrisés** (hôtes d'où les images déployées doivent venir), enregistrés par leur
  propre bouton.
- **Kubernetes** (avec Inventaire Docker 0.8.0) : adresse de l'API (HTTPS), jeton d'un compte de
  service en lecture seule, certificat d'autorité si le cluster a la sienne.

Pour chaque source, **Tester la connexion** interroge le serveur sans rien enregistrer et affiche
le résultat tel quel : vert si tout va bien, orange pour un avertissement (par exemple un compte
Portainer qui ne voit aucun conteneur), rouge en cas d'échec. **Enregistrer la connexion** refait
ce test, puis crée la connexion dans Inventaire Docker s'il a réussi, même avec un avertissement.
Le jeton ou le mot de passe est chiffré par Inventaire Docker avec la clé de GLPI ; il n'est jamais
réaffiché. Une connexion qui existe déjà pour la même adresse n'est jamais modifiée : ouvrez-la
dans Inventaire Docker pour la changer.

Rien n'est importé automatiquement : le bouton **Lancer un premier import** ouvre la connexion (ou
la page des connexions) dans Inventaire Docker, où le bouton « Importer maintenant » lance la
première lecture. Les imports suivants tournent ensuite tout seuls.

L'étape demande le droit « Configuration » de GLPI en modification, celui qu'Inventaire Docker
exige pour créer une connexion. Sans lui, elle l'indique et ne propose aucun formulaire.

### Étape 20 ou 21 : Récapitulatif

Dernière étape avant la création réelle : relit tous les choix des 19 étapes précédentes. Rien
n'est créé dans GLPI avant de valider ici : c'est le tout premier moment de tout le parcours où
quelque chose est réellement écrit en base. Le bouton « Modifier » de chaque ligne ramène à l'étape
concernée ; « Aller au récapitulatif », en bas de chaque étape, y revient.

![Étape 18 : Récapitulatif](screenshots/18-recapitulatif.png)

### Et ensuite ?

Une fois le récapitulatif validé, l'instance GLPI est immédiatement opérationnelle : entités,
calendrier, SLA, catégories, catalogue de services, statuts, modèles et droits sont en place et
utilisables dès la prochaine connexion ; pas besoin de redémarrer GLPI ni d'attendre une tâche
planifiée. La carte « Configuration appliquée » donne la liste de ce qui a été fait, et le bouton « Ouvrir
l'audit » montre ce qui reste à régler. Vous pouvez relancer l'assistant à tout moment (par exemple pour ajouter un nouveau
site ou ajuster un SLA) : les réglages déjà en place ne sont pas dupliqués, seuls les éléments
manquants sont créés.

**Revenir en arrière** : l'assistant garde une copie de sa configuration avant chaque application. Ouvrez
l'onglet « Historique », puis la sauvegarde voulue : la page montre, réglage par réglage, la valeur actuelle
et celle de la sauvegarde. Décochez ce que vous voulez garder, puis cliquez sur « Restaurer la sélection ».
« Nom technique » donne, pour chaque réglage, le nom et la valeur enregistrés. Mots de passe et clés n'y
figurent jamais.

**Ouvrir un espace à un service (RH, services généraux, juridique)** : ouvrez Configuration >
Configuration GLPI Auto, onglet « Profils et Blueprints », puis « Espaces de service ». Choisissez le
service, l'entité et la langue des textes, puis cliquez sur « Voir ce qui sera créé ». La page montre le
groupe, les catégories, les formulaires et leurs questions, la rubrique et les articles de la FAQ, et une
boîte aux lettres facultative. Décochez ce qui ne vous convient pas, adaptez les textes et enregistrez le
brouillon : rien n'est encore créé dans GLPI. « Enregistrer et vérifier avant de publier » dresse la liste
finale et demande de confirmer ; GLPI 12 peut aussi demander votre mot de passe.

- Un objet du même nom déjà visible dans l'entité est réutilisé tel quel, jamais modifié. Publier de nouveau
  ne crée que ce qui manque ; un objet mis à la corbeille y reste.
- Si un droit GLPI vous manque pour un type d'objet, la ligne le dit et le reste est créé. Une personne qui a
  ce droit peut terminer la publication plus tard.
- Les formulaires et les articles sont visibles dès la publication par les utilisateurs de l'entité.
- Le collecteur est créé désactivé, sans compte ni mot de passe. Ouvrez-le dans GLPI, vérifiez la connexion,
  indiquez le compte et le mot de passe, testez, puis activez-le.
- Ajoutez ensuite les membres du service au groupe, et vérifiez qui peut lire ces tickets : un profil qui
  voit tous les tickets de l'entité voit aussi ceux du service.
- Supprimer un brouillon ne supprime aucun objet déjà créé dans GLPI.

**Reprendre les tickets d'iTop** : ouvrez Configuration > Configuration GLPI Auto, onglet « Importer des
tickets », puis « Depuis iTop ». Il faut l'adresse d'iTop (2.7 ou plus récent) et un compte qui a le profil
« REST Services User » et le droit de lire les tickets et les contacts, ou un jeton. Rien n'est écrit
dans iTop, et le mot de passe n'est pas gardé. Dans l'aperçu, choisissez l'entité de chaque organisation :
celle du même nom est proposée, sinon cochez « Créer ». Le journal privé d'iTop devient des suivis privés.
Au-delà de 5 000 tickets, importez période par période avec les dates d'ouverture. Les pièces jointes et
les liens entre tickets et matériel ne sont pas repris. Si iTop est sur un réseau privé et que GLPI 12
refuse l'appel, le message affiché indique le réglage à demander à l'administrateur du serveur.

**Reprendre les tickets de Zendesk, Freshdesk, Znuny ou OTRS 6** : onglet « Importer des tickets », puis
« Depuis Zendesk, Freshdesk ou Znuny ». Choisissez l'outil, donnez son adresse et un accès en lecture.
Gardez la page ouverte pendant la lecture : elle avance par étapes de quelques secondes et attend quand
l'outil limite le débit. Si elle s'interrompt, rouvrez la page et saisissez de nouveau l'accès : elle
reprend où elle s'était arrêtée. Vérifiez ensuite l'aperçu, puis lancez l'import. Rien n'est écrit dans
l'outil d'origine et l'accès n'est jamais enregistré. Les notes internes deviennent des suivis privés ; un
premier message interne devient lui aussi un suivi privé, jamais la description du ticket.

- Zendesk : il faut l'accès d'un administrateur, par un jeton OAuth (portée « read ») ou un jeton d'API
  avec l'adresse e-mail du compte. Comptez jusqu'à une requête par ticket pour lire les conversations :
  plusieurs milliers de tickets demandent du temps, selon la limite de votre offre.
- Freshdesk : il faut la clé d'API d'un compte qui voit tous les tickets. Les tickets archivés (clos et
  sans activité depuis 120 jours) ne sont pas dans la liste de l'API : reprenez-les par l'import CSV.
- Znuny (ou OTRS 6) : téléchargez le service web `GLPI-Import.yml` depuis la page. Dans Znuny, ouvrez Admin >
  Web Services > Add Web Service > Import web service et choisissez ce fichier sans le renommer. Il n'offre
  que deux opérations, chercher et lire des tickets. Créez un agent qui a seulement le droit « ro » sur les
  files à reprendre. L'adresse se termine par le dossier de Znuny, par exemple
  `https://support.example.test/znuny`. Une fois l'import fini, désactivez le service web et l'agent.

Les pièces jointes ne sont pas reprises (l'aperçu en donne le nombre pour Zendesk et Freshdesk). Ces outils n'ont pas de texte de
solution : la date de résolution est gardée, la réponse finale reste dans les suivis. Au-delà de 5 000
tickets, importez période par période avec les dates d'ouverture.

**Reprendre les tickets d'osTicket** : dans osTicket, ouvrez une file de tickets, puis « Export ». Dans
l'onglet « Importer des tickets », « Depuis un fichier CSV », choisissez le modèle « osTicket » : les colonnes
sont reconnues. Cet export ne contient pas les réponses ; l'aperçu le rappelle. Pour les reprendre, ajoutez un
second fichier avec une ligne par réponse et vérifiez que la colonne choisie est bien celle du numéro de
ticket, pas celle du message. L'aperçu compte les lignes qui ne correspondent à aucun ticket.

**Importer des référentiels depuis un tableur** : ouvrez Configuration > Configuration GLPI Auto,
onglet « Référentiels ». Choisissez le type (entités, lieux, groupes, catégories, fabricants), donnez le
fichier CSV et cliquez sur « Aperçu ». Si vos titres ne sont pas ceux du modèle, dépliez « Correspondance
des colonnes », choisissez la colonne de chaque champ et mettez l'aperçu à jour. Donnez un nom à ces
choix pour les retrouver au prochain fichier. Après l'import, « Reprendre dans un Blueprint » garde les
lignes pour une autre instance : exportez le Blueprint, importez-le là-bas, appliquez-le, puis ouvrez
« Déployer la configuration », qui montre ce qui sera créé et demande de confirmer. L'assistant, lui, ne
crée pas ces référentiels. Le fichier exporté contient vos données : vérifiez-le avant de le partager.

**Importer fournisseurs, contacts et matériel avec Data Injection** : le bas du même onglet prépare un
modèle pour le [plugin gratuit Data Injection](https://github.com/pluginsGLPI/datainjection) (version
2.15.0 ou plus récente pour GLPI 11, 2.16.0 ou plus récente pour GLPI 12). Cliquez sur « Préparer le
modèle », téléchargez le « Fichier à remplir », puis lancez l'import dans Outils > Data Injection. Une
ligne déjà connue (même nom de fournisseur, même nom et prénom de contact, même numéro de série) n'est
pas créée deux fois. Data Injection ne relie pas les contacts à leur fournisseur : ajoutez ce lien dans la
fiche du fournisseur.

**Importer un parc depuis Snipe-IT ou un tableur** : ouvrez Configuration > Configuration GLPI Auto,
onglet « Référentiels », puis « Parc ». Dans Snipe-IT, générez le rapport « Reports > Custom Asset
Report » au format CSV ; pour un autre outil, partez du modèle à télécharger. L'aperçu propose un type
GLPI pour chaque catégorie (ordinateur, écran, actif personnalisé...) : corrigez-le, choisissez « Ne pas
importer » pour ce qui ne vous intéresse pas, puis mettez l'aperçu à jour. Chaque ligne dit si le
matériel sera créé, s'il existe déjà ou pourquoi il est refusé ; les lignes refusées s'exportent pour
être corrigées. Les fabricants, modèles, lieux ou statuts absents de GLPI ne sont créés que si vous
cochez la case. Un utilisateur introuvable est gardé en texte sur la fiche. Un fichier contient 1000
lignes au plus : découpez un parc plus grand, relancer un fichier ne crée pas de doublon. Pour revenir
en arrière, ouvrez l'import dans l'onglet « Historique » : seuls les matériels inchangés depuis sont
supprimés.

**Créer des règles depuis un tableur** : des centaines de règles « département de l'annuaire vers
groupe GLPI » à créer ? Ouvrez Configuration > Configuration GLPI Auto, onglet « Référentiels », puis
« Règles ». Téléchargez le modèle du type voulu (habilitations, tickets, entité à l'inventaire) et
remplissez une ligne par règle : un critère, un opérateur, une valeur, et ce que la règle attribue.
L'aperçu dit pour chaque ligne si la règle sera créée, si elle existe déjà ou pourquoi elle est
refusée, et rappelle les profils attribués. Vous ne pouvez pas donner par un tableau un profil ou une
entité que vous ne pourriez pas donner dans GLPI. Les règles sont créées désactivées : relisez-les dans
GLPI, testez-les, puis activez-les (ou cochez l'activation avant de confirmer). Un attribut absent de
la liste des critères se déclare d'abord dans les critères LDAP de GLPI. Pour revenir en arrière,
ouvrez l'import dans l'onglet « Historique » : seules les règles créées par lui et inchangées depuis
sont supprimées. GLPI 12 demande de confirmer votre mot de passe à l'ouverture de cette page.

**Note de durcissement** : en haut de l'audit de configuration, une note en pourcentage résume
les contrôles applicables, globalement et par domaine (vert à partir de 80, orange de 50 à 79,
rouge en dessous). Les contrôles de sécurité pèsent 3, ceux d'exploitation 2, ceux de qualité des
données 1 ; un contrôle à surveiller rapporte la moitié de son poids, un contrôle critique rien.
Une photo par jour est gardée dans l'historique : choisissez deux audits pour voir les contrôles
améliorés, dégradés, nouveaux ou retirés, par exemple avant et après un chantier de durcissement.
La note ne corrige rien. Le calcul est expliqué sous « Comment la note est-elle calculée ? ».

**Lire la page d'audit** : la note, puis les constats à traiter, du plus grave au moins grave. Les
informations sans effet sur la note sont repliées dessous. « Corriger », « Fusionner » ou « Créer les
tickets » demandent toujours de confirmer. Plus bas, « Détail par thème » range tous les contrôles dans des
blocs repliés : l'étiquette de chaque titre dit s'il y a quelque chose à traiter, un clic ouvre le détail.
L'onglet « Audit » des réglages du plugin est rangé de la même façon, et chaque bloc s'enregistre séparément.

**Écarts avec le Blueprint appliqué** : quelqu'un a changé un délai de SLA, une plage du calendrier
ou supprimé une catégorie à la main ? Le bloc « Écarts avec le dernier Blueprint appliqué » de
l'audit compare ce que l'assistant a créé (SLA et OLA du « SLA standard », calendrier partagé,
branches de catégories, statuts) à ce qui existe aujourd'hui, avec un badge Ajouté, Modifié ou
Supprimé, la valeur dans GLPI et celle du Blueprint. Rien n'est modifié : si le changement était
voulu, reportez la valeur dans l'assistant ; sinon, « Réappliquer le Blueprint » ouvre l'écran de
déploiement, qui rappelle les écarts et propose de réaligner les SLA existants avant de confirmer.
Chaque ligne a ses propres actions : « Réappliquer », « Adopter » pour un délai de SLA ou d'OLA
(la valeur de GLPI devient la référence du Blueprint) et « Ouvrir dans GLPI ». Les règles
d'affectation des SLA désactivées ou qui visent un SLA supprimé sont aussi signalées ; elles se
corrigent depuis leur fiche. Les éléments surveillés se choisissent dans Configuration > Plugins >
Configuration GLPI Auto, onglet Audit ; la comparaison suit la fréquence du rapport périodique.

**Ma journée, sur l'accueil de GLPI** : un onglet qui aide le technicien à commencer sa journée. Il est
désactivé par défaut : Configuration > Plugins > Configuration GLPI Auto, onglet « Ma journée », où
l'on choisit aussi les blocs affichés, le délai à partir duquel une échéance est signalée comme
proche (4 heures par défaut) et les profils concernés. L'onglet ne modifie rien et chacun n'y voit que
ce que ses droits et ses entités actives lui permettent de lire.

- **Mes priorités** : les tickets non résolus attribués à la personne ou à ses groupes, en quatre cases.
  La règle est volontairement simple : *urgent* veut dire urgence Haute ou Très haute, *important* veut
  dire impact Haut ou Très haut. Urgent et important : « À faire maintenant » ; important seulement :
  « À planifier » ; urgent seulement : « À déléguer ou à traiter vite » ; ni l'un ni l'autre : « Plus
  tard ». Chaque case cite les trois premiers tickets (priorité la plus haute, puis les plus anciens) et
  son titre ouvre la liste de GLPI filtrée de la même façon.
- **Échéances proches** : les huit prochaines échéances de résolution et le temps restant, qui avance
  sans recharger la page. L'échéance est celle que GLPI calcule (calendrier du SLA et attentes passées
  compris) ; le temps restant est le temps réel, nuits et week-ends compris. Tant qu'un ticket est en
  attente, GLPI suspend son échéance et ne la recalcule qu'à la reprise : ces tickets sont comptés à
  part. Un lecteur d'écran n'annonce que le passage à « Proche » puis à « En retard ».
- **Mon agenda du jour** : les tâches planifiées des tickets, changements, problèmes et projets, les
  rappels et les événements du planning de GLPI, répétitions comprises. Les calendriers externes (iCal)
  restent dans le planning.

Le bouton « Actualiser » relit les tickets et l'agenda ; rien n'est relu tout seul, pour ne pas
prolonger la session d'un poste laissé ouvert.

**Défis d'équipe et badges, dans « Ma journée »** : deux fonctions séparées, désactivées par défaut, pour
encourager la qualité du support sans mettre les personnes en concurrence. Elles se règlent dans
Configuration > Plugins > Configuration GLPI Auto, onglet « Ma journée », page « Défis et badges ».

*Avant d'activer* : informez les personnes concernées, et leurs représentants si votre pays le demande, car
ces fonctions utilisent des données sur leur travail. N'en faites pas un outil d'évaluation (ni notation,
ni prime, ni sanction). Il n'existe ni points, ni classement de personnes.

- **Un défi** : un groupe, une entité (avec ou sans ses sous-entités), une période, un indicateur, un
  objectif. Les membres du groupe suivent la progression dans « Ma journée », à condition d'avoir accès à
  toutes les entités comptées. Un groupe de moins de trois membres actifs est refusé, et aucun chiffre
  n'est affiché sous le nombre minimal de tickets (20 par défaut, 5 au moins).
- **Ce qui est compté** : les tickets attribués au groupe ou à l'un de ses membres actuels, une seule fois
  même s'ils ont plusieurs techniciens. Les tickets supprimés, fusionnés ou marqués comme doublon d'un
  autre sont exclus. La période va du premier jour à 0 h au dernier jour à minuit, dans le fuseau du
  serveur. Les valeurs sont arrondies au dixième inférieur : 89,96 % n'atteint pas 90 %.
- **Le résultat** est provisoire pendant trois jours après la fin (un ticket peut encore être rouvert),
  puis enregistré par l'action automatique `teamchallenges` et gardé dans « Défis terminés ».

| Indicateur | Calcul | Limite |
|---|---|---|
| Tickets résolus dans les délais | Parmi les tickets résolus pendant la période avec une échéance de résolution, part de ceux résolus avant elle | Un ticket en retard toujours ouvert ne compte pas encore |
| Tickets sans réouverture | Parmi les tickets résolus pendant la période, y compris ceux rouverts depuis, part de ceux jamais rouverts | Une réouverture peut venir d'un nouveau besoin ; un ticket résolu sans solution écrite n'en garde pas la trace |
| Satisfaction moyenne | Moyenne sur 5 des enquêtes répondues pendant la période | Peu de demandeurs répondent ; GLPI efface l'enquête d'un ticket rouvert |
| Tickets anciens traités | Parmi les tickets ouverts depuis 30 jours (réglable) au premier jour, part de ceux résolus pendant la période | Certains attendent un tiers ; un ticket attribué en cours de route rejoint la liste |

- **Les badges** : « Résolu pour de bon » (10 tickets résolus et jamais rouverts), « À l'heure » (10
  tickets résolus avant leur échéance) et « Savoir partagé » (1 article de la base de connaissances écrit à
  partir d'un ticket), sur les douze derniers mois. Les seuils se règlent, 0 retire un badge. Ils sont
  calculés à l'affichage et ne sont pas enregistrés : un badge peut donc disparaître quand le travail
  compté a plus d'un an.
- **Qui les voit** : la personne seule. Le bouton « Montrer mes badges obtenus à mon équipe » les rend
  visibles des membres de ses groupes, sans aucun nombre ; « Ne plus les montrer » l'annule aussitôt.

**Base de connaissances : la carte et les parcours guidés** : deux aides pour trouver une réponse avant
d'ouvrir un ticket. Elles sont désactivées par défaut : Configuration > Plugins > Configuration GLPI
Auto, onglet « Connaissances ». Elles s'ouvrent ensuite depuis Outils > Base de connaissances, onglets
« Être guidé » et « Carte » (sur GLPI 12, qui ouvre la base sur un article, ces onglets sont ceux de
l'article), et depuis l'entrée « Trouver une solution » du menu de l'interface simplifiée. Aucun article
n'est modifié.

- **La carte** : les articles rangés en arbre, par catégorie sur GLPI 11, sous leur article parent sur
  GLPI 12. Un clic ouvre une branche, un clic sur un titre ouvre l'article. La recherche porte sur les
  titres, sans tenir compte des accents ni des majuscules. Le bouton « Liste » présente la même chose en
  liste ; le choix est retenu par le navigateur. Au clavier : Tab pour avancer, Entrée pour ouvrir. Dans
  les réglages, « Branches affichées » limite la carte à une partie de la base.
- **Les parcours guidés** : une question par page, une réponse par bouton, et à la fin un article, un
  formulaire de GLPI ou une simple consigne. Les réponses ne sont pas enregistrées.
- **Chacun ne voit que ce que GLPI lui ouvre** : un article que la personne ne peut pas lire n'apparaît
  ni par son nom, ni dans les compteurs. Sur GLPI 12, partager un article partage aussi ceux qui sont
  rangés dessous : c'est une règle de GLPI. Si un parcours y mène, la page le dit sans le nommer et propose
  de faire une demande.

*Préparer un parcours*, avec le droit « Administration de la base de connaissances » du profil :

1. Base de connaissances, onglet « Être guidé », bouton « Nouveau parcours » : un nom (« Mon
   imprimante n'imprime plus »), la première question (« Est-elle allumée ? ») et les personnes visées.
2. Pour chaque réponse possible, « Ajouter une réponse » : le texte du bouton, puis ce qui suit, soit une
   autre question, soit la fin (article, formulaire ou consigne).
3. La page signale les réponses qui ne mènent encore nulle part. Quand il n'en reste plus, « Publier » le
   rend visible. Une modification qui le rend incomplet le remet en brouillon.

*Limites* : les textes d'un parcours sont écrits dans une seule langue ; la carte montre 3 000 lignes au
plus et le dit quand elle est coupée ; la FAQ publique, sans connexion, n'est pas concernée.

**Sauvegarde des données du plugin** : avant une désinstallation et avant chaque mise à jour, le
plugin sauvegarde ses propres données (réglages de l'assistant, Blueprints, historique, droits...).
La page « Sauvegardes » de Configuration > Plugins > Configuration GLPI Auto (onglet « Général ») dit ce que contient
une sauvegarde, où elle est rangée, et liste les fichiers présents avec leur contrôle d'intégrité.
Si une désinstallation a été faite par erreur, réinstallez le plugin puis restaurez la sauvegarde
en console (simulation d'abord) : voir
[Sauvegarde des données du plugin](../README.md#sauvegarde-des-données-du-plugin).

Pour le détail technique de chaque fonctionnalité (ce qui est généré, pourquoi, et les décisions
prises en cours de route), voir [CHANGELOG.md](../CHANGELOG.md) et [ROADMAP.md](../ROADMAP.md).

## 🇬🇧 English

**Tutorial: Using the wizard**

Configuring a fresh GLPI instance by hand (entities, calendar, SLAs, categories, statuses,
templates, rights, customization) usually takes a newcomer administrator several days, with the
risk of missing something important along the way. This wizard condenses that work into 18 guided
steps: you answer questions about your organization, it builds the matching configuration, and you
see the result before it's applied. This tutorial walks through each of these 19 steps, with a
screenshot of each, so you know exactly what to expect, even before installing the plugin.

The screenshots below show the **"Multiple sites or departments"** profile: the other profiles
(Simple install, Multiple client companies/MSP, Custom) pre-fill the same steps differently, but
the flow's structure is identical.

At any point, you can go back with **Previous** without losing your answers: nothing is saved to
GLPI before step 18 (Summary). So you can go through the whole wizard to see what it proposes, risk
free, before deciding to confirm anything.

### Step 1 : Profile

The starting point: four predefined profiles (single-site SMB, multiple sites or departments,
multiple client companies/MSP, or custom). The choice pre-fills the entity structure, calendar and
SLAs of the following steps with values suited to it; everything remains adjustable afterwards,
no choice is final. An **express mode** button also lets you confirm directly with the chosen
profile's default values, without going through the next steps: it suits an organization on a single
site. Only one setting to change? "Go to the summary", then "Edit" on the line concerned, takes you there
without going through every step.

![Étape 1 : Choix du profil](screenshots/01-profil.png)

### Step 2 : Entities

Builds the entity tree: single entity, multi-site (one company, several sites/teams), or MSP
(several distinct client companies). One node per site, unlimited depth; the preview on the right
updates live with every addition, with nothing saved until you confirm the final summary. It's this
structure that later lets you differentiate the calendar, SLAs, logo or rights per site or per
client, without having to manage several separate GLPI instances.

![Étape 2 : Structure des entités](screenshots/02-entites.png)

### Step 3 : Locations

Optional: attach an address (street, city, GPS coordinates, alias, phone...) to any entity in the
tree built in the previous step, at any depth. No address entered, no location created, same as
on a fresh GLPI install. An optional address helper (Nominatim/OpenStreetMap) suggests streets as
you type once the city and country are filled in, to avoid typos that would make an address
unusable on a map. Each entity can also have child locations (building, floor, room...), and its
own native GLPI address record (Entities > Address) can be filled in at the same time with the same
details, plus phone/fax/website/e-mail.

![Étape 3 : Lieux](screenshots/03-lieux.png)

### Step 4 : Calendar

Business hours and French public holidays, used afterwards by the SLAs to compute real deadlines
(excluding non-working hours): without this setting, a "resolve within 4h" SLA would also count
nights and weekends, which would make no operational sense.

![Étape 4 : Calendrier](screenshots/04-calendrier.png)

### Step 5 : SLA

Resolution thresholds per priority (requester-side SLA) and internal commitments (OLA), with
configurable automatic L1 → L2 → L3 escalation: a ticket that's stalling escalates itself to the
next support tier before the deadline is missed, rather than relying on a technician watching the
dashboard constantly.

![Étape 5 : SLA](screenshots/05-sla.png)

### Step 6 : Categories

A 3-level ticket category tree, organized by business topic (IT, Facilities, HR...). Each
top-level branch can be selected independently: an organization with no vehicle fleet or
industrial maintenance doesn't have to keep those, rather than having to manually delete dozens of
unused categories afterwards.

![Étape 6 : Catégories](screenshots/06-categories.png)

### Step 7 : Service catalog

Generates a self-service catalog (native GLPI forms) from the categories selected in the previous
step: each service automatically routes to the right category, with no need for the end user to
choose it themselves: they describe their need in plain language ("my monitor won't turn on"),
not in ITIL classification jargon.

![Étape 7 : Catalogue de services](screenshots/07-catalogue-services.png)

### Step 8 : Statuses

Asset statuses (In stock, Assigned, Out of order...), with individual selection of which ones to
create: the basis of a usable inventory, where every asset has a clear status rather than an
empty column.

![Étape 8 : Statuts](screenshots/08-statuts.png)

### Step 9 : Pending reasons

Reasons for putting a ticket on hold, each able to automatically trigger a follow-up template and
a reminder frequency: a ticket "waiting for a part" follows up with the requester on its own, at
the right pace, with no technician having to remember to do it.

![Étape 9 : Raisons d'attente](screenshots/09-raisons-attente.png)

### Step 10 : Ticket templates

Two ticket templates automatically assigned based on the user's GLPI profile: a simplified one
(title + description) for basic profiles, a full one (category and urgency mandatory) for
technical staff; everyone sees a form suited to their level, with no extra configuration.

![Étape 10 : Modèles de tickets](screenshots/10-modeles-tickets.png)

### Step 11 : Tasks & solutions

A library of reusable task and solution templates, classified by type (support, technical
resolution, security, access management...), with a personalized greeting dynamically generated
from the ticket's actual requester: a technician inserts a template and gets text that's already
personalized, not generic text to rework by hand every time.

![Étape 11 : Tâches & solutions](screenshots/11-taches-solutions.png)

### Step 12 : Follow-ups, validations & templates

Follow-up templates (reusable reminder/notification messages), validation steps (hierarchical,
technical, committee...), and change/problem templates: enough to cover ITIL Change/Problem
Management processes from day one, without building them from scratch.

![Étape 12 : Suivis, validations & modèles](screenshots/12-suivis-validations.png)

### Step 13 : LDAP rights per entity

Optional: rules for automatically assigning an entity + profile per site during an LDAP/AD sync,
plus site-independent rules per role/department (e.g. the AD "Finance" group always gets a given
profile, regardless of the user's site): a new user synced from the directory already lands in
the right place with the right rights, with no manual intervention from a GLPI administrator.

![Étape 13 : Droits LDAP par entité](screenshots/13-droits-ldap.png)

### Step 14 : General GLPI settings

Toggling of recommended native GLPI settings: notifications, automatic actions, fields hidden on
self-service forms... settings that GLPI's own official documentation recommends, but that you'd
otherwise have to know about and find one by one in an already very dense menu.

**Two-factor authentication** (GLPI 11 and later): the "Two-factor authentication" block offers
to tick GLPI's native "Enforce 2FA" box (profile's "Security" tab) on standard interface profiles.
Super-Admin, Admin and Technician are pre-selected, but the main switch stays off: nothing changes
until you turn it on. Each profile shows whether it is already required and how many of its
accounts have no authenticator app. Each person sets up their app at their next login; unticking a
profile never removes an existing obligation (use the profile's "Security" tab).
The configuration audit lists privileged accounts that have no two-factor authentication.

**Privileged account review**: the configuration audit also reports more than 3 Super-Admin
accounts, standard interface accounts with no login for more than 90 days, accounts that never
logged in (created more than 30 days ago) and, when an LDAP directory is active, more than one
local privileged account (one local emergency account is normal). Each account links to its form;
nothing is deactivated automatically.

**Sessions and re-authentication (GLPI 12)**: the audit page checks the GLPI 12 settings that
protect open logins: re-authentication before sensitive actions, automatic clean-up of expired
sessions, "Remember me" duration (at most 7 days recommended) and login history retention. It
reports privileged accounts logged in for more than 24 hours and other accounts with a session
older than 7 days, with a link to the "Sessions" tab of their record. No session is closed
automatically. On GLPI 11 the section shows "Not applicable on GLPI 11" and the check does not
count in the score.

**End of support for systems and hardware** (optional): in the plugin settings (Setup >
Plugins, "Configure" icon, "End of support" tab), tick "Enable the end-of-support check", then
click "Suggest mappings": each recognised operating system of the fleet gets a line "Name in
GLPI = product" (for example `Debian GNU/Linux = debian`). Check these lines, add your hardware
models (`iPhone 12 = iphone 12`) and save. Then, in Configuration audit, card "End of support for
systems and hardware", click "Download dates": only the endoflife.date site is
contacted, and only at that moment. The dates are kept in the database; the audit then reports
in-service hardware that is out of support or will be within the chosen delay (180 days by
default). Without Internet access, tick offline mode and import, in the same settings tab, a
product's JSON file fetched on another computer. "Create tickets" opens a ticket linked to the hardware concerned; nothing is
changed on the hardware.

**GLPI and plugin versions**: the audit compares the installed GLPI version with the one found by
GLPI's native check ("checkupdate" automatic action, disabled by default in GLPI) and reports that
action when it is disabled, has never run, no longer runs or failed. For plugins, it reads the
latest version known to the GLPI marketplace, when a GLPI Network key is saved, and also reports
plugins installed but disabled, those whose update is not completed and those that state they do
not work with the installed GLPI version. The plugin makes no network call of its own and never
starts an update: each finding links to the plugins page or the GLPI update documentation, with a
reminder to back up the database first. Being behind becomes critical from 3 published versions
("GLPI or a plugin behind by at least" setting, "Audit" tab of the plugin settings; 0 disables
the check).

**Failed login attempts and login protection**: the audit reads the GLPI event log over 7 days and
reports the accounts and IP addresses that pile up login failures, distributed attacks (one account
tried from many addresses) and a log level too low (GLPI only records logins from level 3, Setup >
General, "System" tab). The "Logins" tab of the plugin settings also offers an optional protection,
disabled by default: after a few failures, the account or address is locked for a few minutes, then
longer if the attempts resume; password reset requests follow the same rule. To enable it, first
enter at least one rescue administration account, never locked (long password and two-factor
authentication), and the internal network among the trusted addresses. Behind a reverse proxy,
declare its address: otherwise the X-Forwarded-For header is ignored, because anyone can send it.
The same tab lists the current locks, with an "Unlock" button. If no administrator can log in any
more: rescue account, trusted address, end of the lock, or on the server
`php bin/console plugins:configurationglpiauto:loginguard --unblock-all --disable`; as a last
resort, `define('PLUGIN_CONFIGURATIONGLPIAUTO_LOGINGUARD_OFF', true);` in
`config/local_define.php` switches the protection off.

**Instance environment (test, staging)**: the "Environment" tab of the plugin settings states what
this GLPI is: production (the default, nothing changes), staging, test, development or a free label.
Outside production, a coloured banner is shown at the top of every page, simplified interface
included, and the browser tab title starts with the environment name; a checkbox also shows it on
the login page. The banner text accepts the variables `{environnement}`, `{adresse}` and `{entite}`
(or `{environment}`, `{url}` and `{entity}`). This setting belongs to the server: a Blueprint does
not carry it and a restore does not change it. Outside production, the audit reports what still
acts outside: email notifications, mail collectors, automatic actions that send messages, webhooks
or statistics, and an application URL identical to the production URL entered in the tab.
**Antivirus scan of documents (ClamAV)**: GLPI checks the extension and size of uploaded files, not
their content. The "Antivirus" tab of the plugin settings has every document checked by the free,
open source ClamAV antivirus before it is stored: ticket and follow-up attachments, documents added
by hand, attachments received by the mail collector. Disabled by default; no file is sent to an
online service. First install the clamd daemon on the server (`clamav-daemon` package, or the
`clamav/clamav` Docker container), enter its address (`tcp://127.0.0.1:3310`, or the Unix socket
`unix:///run/clamav/clamd.ctl`), click "Test the connection" (the daemon must recognise the harmless
EICAR test file), then enable the scan. An infected file is always refused, with a message giving
the reason. If clamd does not answer, the document is accepted and the incident recorded, unless you
choose to refuse every unscanned document. Each refusal appears in the antivirus log (file, signature,
account, target item; linked from the tab and from the audit) and, optionally, is emailed to the GLPI administrator. The "Antivirus scan of
documents" audit control shows whether the scan is enabled, whether the daemon answers and whether
its signature database is less than 7 days old.

**Instance exposure**: the audit page shows what a visitor without an account could see or intercept:
GLPI address over HTTP, poorly protected session cookie, debug mode, PHP errors displayed, files left
in the `public/` folder (database copy, archive, `phpinfo.php`), `files/` and `config/` folders
accessible from a browser, missing security headers. For these folders, GLPI sends a few requests to
its own address, and to no other: a probe file without any data is placed then deleted, and no file of
`config/` is read. "Cannot be verified" means the audit could not conclude, for example because a
container cannot reach its own address: open the address shown from another computer, without being
logged in; it must answer "forbidden" or "not found". Under GLPI 12, an internal address is refused by
default: the audit page gives the line to add to `config/local_define.php`. The "Audit" tab of the
plugin settings can stop these requests and record a justified exception for an intended gap (a test
GLPI over HTTP, for example). The audit fixes nothing: the settings are made on the server.

**API access**: the audit page shows the programs that can read or change GLPI without going through its
pages: API clients open to every address or without an application token, login with a password,
administration or disabled accounts that have a token, OAuth clients with extended scopes. A token is
never read or shown, only the name of the account or client. GLPI does not record the last use of an API
client: to know it, set "Log connections" to "Historical" on its form; otherwise the audit says "Cannot
be verified". If the history proves that a client was never used, a button disables it, after
confirmation. The delay (90 days by default) is set in the "Audit" tab of the plugin settings.

**Automatic actions and notifications**: the audit page checks that GLPI really does what it must do on
its own. Actions considered essential (sending and collecting e-mails, escalations, closing, purge) that
are disabled, never run, late or run in "GLPI" mode (so only when someone browses); an action stuck
"running"; failures of the last 7 days; pending notifications that are too many, too old or given up.
The queue is only counted and dated: no recipient or message is read. A disabled essential action can be
re-enabled after confirmation. The list of essential actions, the thresholds and the justified exceptions
are set in the "Audit" tab of the plugin settings.

**Database**: the audit page also looks at the GLPI database, without changing anything in it. It tells
whether the MariaDB or MySQL server is accepted by GLPI and still maintained, whether GLPI migrations
remain to be done after an update (the exact command is shown: back up the database, then have it run on
the server), and whether tables have no primary key or are close to their limit. It then checks the logs:
a purge duration that is too short deletes records needed for an investigation, a stopped purge makes the
database grow. The largest tables and the change in size between two audits are shown. If GLPI's SQL
account is not allowed to read something, the audit says "Cannot be verified". The recommended durations
(at least 12 months for security records), the thresholds and the justified exceptions are set in the
"Audit" tab of the plugin settings.

**Unused configuration**: the audit page shows what has not been used for 12 months (adjustable): ticket
categories, groups, templates, profiles, SLAs and OLAs, calendars, entities, disabled rules. Each item
links to its page, with the reason and the last dated use. "Unused" means that the audit searched
everywhere and found nothing: tickets, changes, problems, rules, templates, forms, entities, plugins.
"To check" means that GLPI cannot prove it; for example, it does not record which solution template was
chosen. A recent item, or one with a child still in use, is not reported. The audit does not look at saved
searches or external scripts: open the item before deciding. It changes nothing by itself and never deletes
an item. Filter the list by type, status or name; "Export as CSV" gives all of it. For an "Unused" category
or group, tick it, then click "Hide the ticked items": it is no longer offered in the selection lists, its
page and the old tickets do not change. The audit checks each item again before hiding it. To undo, open the
"Hidden items" entry in the plugin history and click "Restore the hidden items". GLPI cannot hide the other
types: decide from their page.
If you do not see all entities, it says "Cannot be verified". With GLPI 12, first confirm your password to
see groups and profiles: a link takes you there. The period and the justified exceptions are
set in the "Audit" tab of the plugin settings.

**Your own checks**: in the "Audit" tab of the plugin settings, "Add a check" monitors a rule of your
organisation. Example: in GLPI, search for computers without a location, save this search and make it
public; then choose it in the check and enter "at most 0". You can also monitor a configuration value,
such as the minimum password length. The numbers shown depend on your rights. The e-mail report only says
whether the rule is met, without any number or list. If the search is deleted, becomes private or cannot
be read, the audit says "Cannot be verified". A search containing "myself" or "my groups" makes no sense
in an automatic action.

**Security frameworks**: next to the findings, the audit shows the numbers of the related measures in
ISO/IEC 27001:2022 (Annex A), CIS Controls v8.1 and the ANSSI IT hygiene guide. Filter by framework, then
export the table as CSV or JSON to prepare a review. These mappings are indicative: they do not prove
compliance, and "No finding" only means that the audit found nothing to report in GLPI. Read the official
text of each measure in the original document. If the audit e-mail template already existed before the
update, add the `##problem.references##` tag to it to see the measures there.

**Manager groups (with GRC Manager 2.132.0 or later)**: GRC Manager notifies groups of managers (CISO, DPO,
quality, environment...) depending on the standards you follow. Step 14 shows those that have no group yet.

1. Keep the roles you want ticked. A role already answered for by another group is optional: it is not
   ticked.
2. Change the name of a group if needed. If a group with the same name exists, the step says so and uses
   it, without creating a second one.
3. Click "Create the ticked groups". The groups are created at once; "Finish" does not create them. With
   GLPI 12, your password may be requested.
4. Click "Add members" next to each group: an empty group notifies nobody.

You need the right to create groups in GLPI and the right to change the GRC Manager settings. A group
already chosen in GRC Manager is never replaced. Deploying a Blueprint directly only creates the CISO group,
and only if its summary says so.

![Étape 14 : Réglages généraux GLPI](screenshots/14-reglages-generaux.png)

### Step 15 : General & Tools

Cross-cutting dropdowns: manufacturers, request sources, user categories, knowledge base
categories, document topics (ISO 27001 classification), calendar events: the base set of
dropdowns that almost every other GLPI module depends on.

![Étape 15 : Général & Outils](screenshots/15-general-outils.png)

### Step 16 : Projects

Project and project task types, project task templates, project templates, calendar event
categories and templates: for running internal projects (rollout, migration...) from GLPI rather
than in a separate spreadsheet.

![Étape 16 : Projets](screenshots/16-projets.png)

### Step 17 : Visual customization

Primary color and logo, applied to the GLPI interface: shared across the whole instance or
differentiated per client/site in multi-entity mode, so an MSP client recognizes their own colors
rather than a competitor's hosted on the same instance. Live preview of the GLPI header while
adjusting it. Placed last in the flow: this is the least important part, purely cosmetic, and it
shouldn't delay the functional settings that come before it.

![Étape 17 : Personnalisation graphique](screenshots/17-personnalisation.png)

### Step 18 : SMTP configuration

Optional: review GLPI's native mail-sending settings directly (server, port, sender address,
credentials, TLS certificate verification): never a copy specific to this plugin, these settings
are written directly into GLPI's native configuration. The password is never pre-filled or sent
back to the browser, even if one is already saved. The connection test happens after finishing the
wizard, from GLPI's native screen (Setup > Notifications): GLPI only ever tests the configuration
actually saved there, never a form still being filled in.

*(Screenshot coming soon.)*

### Docker Inventory step (if the plugin is installed)

This step only appears when the **Docker Inventory** plugin (`dockerinventory`, 0.7.0 or later)
is installed and active, just before the summary. It declares the sources that plugin reads:
Portainer (address and access token, with a reminder of Portainer CE limits: no read-only role),
What's Up Docker (address, account with the `ro` role), Harbor (address, read-only robot account,
managed registries) and, with Docker Inventory 0.8.0, Kubernetes (API address, service account
token, certificate authority). **Test the connection** checks each source without saving anything
and shows the result as is: a warning stays a warning. **Save the connection** runs the same test,
then creates the connection in Docker Inventory, which encrypts the secret with the GLPI key; it is
never shown again. An existing connection with the same address is never changed. Nothing is
imported automatically: **Run a first import** opens the plugin page. Requires the GLPI
"Setup" right with update, the one Docker Inventory requires to create a connection.

### Step 19 : Summary

The last step before actual creation: reviews every choice made in the previous steps. Nothing
is created in GLPI before confirming here: this is the very first moment in the whole flow where
anything is actually written to the database. The "Edit" button of each line goes back to the step; "Go to
the summary", at the bottom of each step, returns to it.

![Étape 18 : Récapitulatif](screenshots/18-recapitulatif.png)

### What happens next?

Once the summary is confirmed, the GLPI instance is immediately operational: entities, calendar,
SLAs, categories, service catalog, statuses, templates and rights are in place and usable from the
next login; no need to restart GLPI or wait for a scheduled task. The "Configuration applied" card lists what
was done, and "Open the audit" shows what is left to set up. You can re-run the wizard at
any time (for example to add a new site or adjust an SLA): settings already in place aren't
duplicated, only missing elements are created.

**Going back**: the wizard keeps a copy of its configuration before each application. Open the "History" tab,
then the backup you want: the page shows, setting by setting, the current value and the one in the backup.
Untick what you want to keep, then click "Restore selection". "Technical name" gives the stored name and value
of each setting. Passwords and keys never appear there.

**Opening a space for a department (HR, facilities, legal)**: open Setup > Configuration GLPI Auto,
"Profiles and Blueprints" tab, then "Department spaces". Choose the department, the entity and the language
of the texts, then click "See what will be created". The page shows the group, the categories, the forms and
their questions, the FAQ category and articles, and an optional mailbox. Untick what you do not need, adapt
the texts and save the draft: nothing is created in GLPI yet. "Save and review before publishing" gives the
final list and asks you to confirm; GLPI 12 may also ask for your password.

- An object with the same name already visible in the entity is reused as is, never changed. Publishing again
  only creates what is missing; an object in the trash bin stays there.
- If you lack a GLPI right for a type of object, its line says so and the rest is created. Someone who has
  that right can finish the publication later.
- Forms and articles are visible to the entity's users as soon as you publish.
- The receiver is created disabled, without an account or password. Open it in GLPI, check the connection,
  enter the account and password, test it, then enable it.
- Then add the department's members to the group, and check who can read these tickets: a profile that sees
  all the entity's tickets also sees the department's.
- Deleting a draft does not delete any object already created in GLPI.

**Bringing over iTop tickets**: open Setup > Configuration GLPI Auto, "Import tickets" tab, then "From
iTop". You need the iTop address (2.7 or later) and an account with the "REST Services User" profile and
the right to read tickets and contacts, or a token. Nothing is written in iTop, and the password is not kept.
In the preview, choose the entity of each organization: the one with the same name is suggested, otherwise
tick "Create". The iTop private log becomes private followups. Beyond 5,000 tickets, import period by
period with the opening dates. Attachments and links between tickets and assets are not imported. If iTop is
on a private network and GLPI 12 refuses the call, the message shown gives the setting to ask the server
administrator for.

**Bringing over Zendesk, Freshdesk, Znuny or OTRS 6 tickets**: "Import tickets" tab, then "From Zendesk,
Freshdesk or Znuny". Choose the tool, give its address and a read access. Keep the page open during the
reading: it moves on in steps of a few seconds and waits when the tool limits the rate. If it stops, open the
page again and enter the access again: it resumes where it stopped. Then check the preview and start the
import. Nothing is written in the original tool and the access is never stored. Internal notes become private
followups; an internal first message also becomes a private followup, never the ticket description.

- Zendesk: an administrator access is required, with an OAuth token ("read" scope) or an API token and the
  account email address. Reading conversations takes up to one request per ticket: several thousand tickets
  take time, depending on the limit of your plan.
- Freshdesk: the API key of an account that sees all tickets is required. Archived tickets (closed and
  inactive for 120 days) are not in the API list: bring them over with the CSV import.
- Znuny (or OTRS 6): download the `GLPI-Import.yml` web service from the page. In Znuny, open Admin > Web
  Services > Add Web Service > Import web service and choose this file without renaming it. It offers only two
  operations, searching and reading tickets. Create an agent that only has the "ro" permission on the queues
  to import. The address ends with the Znuny folder, for example `https://support.example.test/znuny`. Once
  the import is done, disable the web service and the agent.

Attachments are not imported (the preview gives their number for Zendesk and Freshdesk). These tools have no solution text: the
resolution date is kept, the final answer stays in the followups. Beyond 5,000 tickets, import period by
period with the opening dates.

**Bringing over osTicket tickets**: in osTicket, open a ticket queue, then "Export". In the "Import tickets"
tab, "From a CSV file", choose the "osTicket" template: the columns are recognised. This export does not
contain the replies; the preview says so. To bring them over, add a second file with one line per reply and
check that the chosen column is the ticket number, not the message number. The preview counts the lines that
match no ticket.

**Importing reference data from a spreadsheet**: open Setup > Configuration GLPI Auto, "Reference data"
tab. Choose the type (entities, locations, groups, categories, manufacturers), give the CSV file and click
"Preview". If your titles differ from the template, open "Column mapping", choose the column of each field
and update the preview. Give these choices a name to find them again for the next file. After the import,
"Keep in a Blueprint" keeps the rows for another instance: export the Blueprint, import it there, apply it,
then open the deployment page, which shows what will be created and asks you to confirm. The wizard does
not create this reference data. The exported file contains your data: check it before sharing it.

**Importing suppliers, contacts and equipment with Data Injection**: the bottom of the same tab prepares a
model for the [free Data Injection plugin](https://github.com/pluginsGLPI/datainjection) (version 2.15.0 or
later for GLPI 11, 2.16.0 or later for GLPI 12). Click "Prepare the model", download the "File to fill in",
then run the import in Tools > Data Injection. A row already known (same supplier name, same contact name
and first name, same serial number) is not created twice. Data Injection does not link contacts to their
supplier: add that link in the supplier's record.

**Importing an asset fleet from Snipe-IT or a spreadsheet**: open Setup > Configuration GLPI Auto,
"Reference data" tab, then the assets page. In Snipe-IT, generate "Reports > Custom Asset Report" as CSV;
for another tool, start from the downloadable template. The preview suggests a GLPI type for each
category (computer, monitor, custom asset...): correct it, choose "Do not import" for what you do not
need, then update the preview. Each line tells whether the asset will be created, already exists or why
it is refused; refused lines can be exported and fixed. Manufacturers, models, locations or statuses
missing from GLPI are only created if you tick the box. A user who cannot be found is kept as text on the
asset. A file holds 1000 lines at most: split a larger fleet, running a file again creates no duplicate.
To go back, open the import in the "History" tab: only assets unchanged since are deleted.

**Creating rules from a spreadsheet**: hundreds of "directory department to GLPI group" rules to
create? Open Setup > Configuration GLPI Auto, "Reference data" tab, then "Rules". Download the template
for the type you need (authorizations, tickets, inventory entity) and fill in one line per rule: a
criterion, an operator, a value, and what the rule assigns. For each line the preview tells whether the
rule will be created, already exists or why it is refused, and lists the profiles being granted. A table
cannot grant a profile or an entity that you could not grant in GLPI yourself. Rules are created
disabled: review them in GLPI, test them, then enable them (or tick activation before confirming). An
attribute missing from the list of criteria must first be declared in GLPI's LDAP criteria. To go back,
open the import in the "History" tab: only the rules it created and that have not changed since are
deleted. GLPI 12 asks you to confirm your password when this page opens.

**Hardening score**: at the top of the configuration audit, a percentage sums up the applicable
controls, overall and per domain (green from 80, orange from 50 to 79, red below). Security controls
weigh 3, operations controls 2, data quality controls 1; a control to watch earns half its weight, a
critical control nothing. One snapshot per day is kept in the history: pick two audits to see the
controls that improved, got worse, are new or were removed, for example before and after a hardening
project. The score never fixes anything. The calculation is explained under "How is the score calculated?".

**Reading the audit page**: the score, then the findings to handle, from the most to the least serious.
Information with no effect on the score is folded below. "Fix", "Merge" and "Create the tickets" always ask
you to confirm. Further down, "Details by topic" puts all the checks in folded blocks: the label of each
title says whether there is something to handle, one click opens the details. The "Audit" tab of the plugin
settings works the same way, and each block is saved separately.

**Drift from the applied Blueprint**: someone changed an SLA delay or a calendar range, or deleted a
category by hand? The "Differences from the last applied Blueprint" section of the audit compares
what the wizard created (SLAs and OLAs of the "SLA standard", shared calendar, category branches,
statuses) with what exists today, with an Added, Modified or Removed badge, the value in GLPI and
the one in the Blueprint. Nothing is changed: if the change was intended, copy the value into the
wizard; otherwise "Reapply the Blueprint" opens the deployment screen, which lists the differences
and offers to realign the existing SLAs before you confirm. Each row has its own actions:
"Reapply", "Adopt" for an SLA or OLA delay (the GLPI value becomes the Blueprint reference) and
"Open in GLPI". SLA assignment rules that are disabled or point to a deleted SLA are reported too;
they are fixed from their form. The monitored items are chosen in Setup > Plugins > Configuration
GLPI Auto, Audit tab; the comparison follows the frequency of the periodic report.

**My day, on the GLPI home page**: a tab that helps technicians start their day. It is off by default:
Setup > Plugins > Configuration GLPI Auto, "My day" tab, where you also choose the blocks shown, how
long before a deadline it is flagged as soon (4 hours by default) and the profiles concerned. The tab
changes nothing, and everyone only sees what their rights and active entities let them read.

- **My priorities**: unsolved tickets assigned to the person or their groups, in four boxes. The rule is
  simple on purpose: *urgent* means urgency High or Very high, *important* means impact High or Very
  high. Urgent and important: "Do now"; important only: "To schedule"; urgent only: "Delegate or handle
  quickly"; neither: "Later". Each box names its first three tickets (highest priority, then oldest) and
  its title opens the GLPI list filtered the same way.
- **Upcoming deadlines**: the next eight resolution deadlines and the time left, which moves forward
  without reloading the page. The deadline is the one GLPI calculates (SLA calendar and past waits
  included); the time left is real time, nights and weekends included. While a ticket is pending, GLPI
  suspends its deadline and only recalculates it when work resumes: those tickets are counted
  separately. A screen reader only announces the change to "Soon", then to "Overdue".
- **My schedule today**: planned tasks of tickets, changes, problems and projects, reminders and events
  from the GLPI planning, repeated ones included. External calendars (iCal) stay in the planning.

The "Refresh" button reads the tickets and the schedule again; nothing is read automatically, so that a
workstation left open does not keep its session alive.

**Team challenges and badges, in "My day"**: two separate features, off by default, to encourage support
quality without making people compete. Set them in Setup > Plugins > Configuration GLPI Auto, "My day" tab,
"Challenges and badges" page.

*Before you turn this on*: tell the people concerned, and their representatives if your country requires
it, because these features use data about their work. Do not turn it into an evaluation tool (no grading,
no bonus, no sanction). There are no points and no ranking of people.

- **A challenge**: a group, an entity (with or without its child entities), a period, an indicator, a goal.
  Members of the group follow the progress in "My day", provided they have access to every entity counted.
  A group with fewer than three active members is refused, and no figure is shown below the minimum number
  of tickets (20 by default, at least 5).
- **What is counted**: tickets assigned to the group or to one of its current members, only once even with
  several technicians. Deleted or merged tickets and tickets marked as a duplicate of another are left out.
  The period runs from the first day at 0:00 to the last day at midnight, in the server time zone. Values
  are rounded down to one decimal: 89.96% does not reach 90%.
- **The result** is provisional for three days after the end (a ticket can still be reopened), then saved
  by the `teamchallenges` automatic action and kept under "Finished challenges".

| Indicator | Calculation | Limit |
|---|---|---|
| Tickets solved on time | Among tickets solved during the period with a resolution deadline, the share solved before it | A late ticket that is still open does not count yet |
| Tickets without reopening | Among tickets solved during the period, including those reopened since, the share never reopened | A reopening may come from a new need; a ticket solved without a written solution keeps no trace of it |
| Average satisfaction | Average out of 5 of the surveys answered during the period | Few requesters answer; GLPI deletes the survey of a reopened ticket |
| Old tickets handled | Among tickets open for 30 days (adjustable) on the first day, the share solved during the period | Some wait for a third party; a ticket assigned along the way joins the list |

- **Badges**: "Solved for good" (10 tickets solved and never reopened), "On time" (10 tickets solved before
  their deadline) and "Shared knowledge" (1 knowledge base article written from a ticket), over the last
  twelve months. Thresholds can be changed, 0 removes a badge. They are calculated on display and never
  saved: a badge can therefore disappear once the work counted is more than a year old.
- **Who sees them**: only the person. The "Show my earned badges to my team" button makes them visible to
  members of their groups, without any number; "Stop showing them" cancels it at once.

**Knowledge base: the map and guided paths**: two ways to find an answer before opening a ticket. They are
off by default: Setup > Plugins > Configuration GLPI Auto, "Knowledge" tab. They then open from
Tools > Knowledge base, "Get guided" and "Map" tabs (on GLPI 12, which opens the base on an article, these
are tabs of the article), and from the "Find a solution" entry of the simplified interface menu. No
article is changed.

- **The map**: articles arranged as a tree, by category on GLPI 11, under their parent article on
  GLPI 12. Click a branch to open it, click a title to open the article. The search looks at titles and
  ignores accents and capitals. The "List" button shows the same content as a list; the browser remembers
  the choice. With the keyboard: Tab to move, Enter to open. In the settings, "Branches shown" limits the
  map to part of the base.
- **Guided paths**: one question per page, one button per answer, and at the end an article, a GLPI form
  or a simple instruction. Answers are not recorded.
- **Everyone only sees what GLPI lets them open**: an article the person cannot read appears neither by
  name nor in the counters. On GLPI 12, sharing an article also shares the ones filed under it: this is a
  GLPI rule. If a path leads to it, the page says so without naming it and offers to make
  a request.

*Preparing a path*, with the "Knowledge base administration" right of the profile:

1. Knowledge base, "Get guided" tab, "New path" button: a name ("My printer no longer prints"),
   the first question ("Is it switched on?") and who it is for.
2. For each possible answer, "Add an answer": the button text, then what comes next, either another
   question or the end (article, form or instruction).
3. The page points out the answers that lead nowhere yet. Once there are none left, "Publish" makes the
   path visible. A change that makes it incomplete turns it back into a draft.

*Limits*: the texts of a path are written in one language only; the map shows 3,000 lines at most and says
so when it is cut; the public FAQ, without signing in, is not covered.

**Plugin data backup**: before an uninstallation and before each update, the plugin backs up its
own data (wizard settings, Blueprints, history, rights...). The "Backups" page of Setup > Plugins >
Configuration GLPI Auto ("General" tab) tells what a backup holds, where it is stored, and lists the existing files
with their integrity check. If the plugin was uninstalled by mistake, reinstall it then restore the
backup from the console (simulation first): see
[Plugin data backup](../README.en.md#plugin-data-backup).

For the technical detail of each feature (what gets generated, why, and the decisions made along
the way), see [CHANGELOG.md](../CHANGELOG.md) and [ROADMAP.md](../ROADMAP.md).
