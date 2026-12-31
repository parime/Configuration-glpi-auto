[🇫🇷 Français](ACCESSIBILITY.md) | [🇬🇧 English](ACCESSIBILITY.en.md)

# Accessibilité : constats de l'audit manuel initial

Issue #444. Référence : WCAG 2.2, niveaux A et AA. **Ce n'est pas un audit de conformité** : il ne permet pas
de dire que le plugin est conforme.

## Méthode

- GLPI 11.0.13, interface en français, palettes claire (`auror`) et sombre (`midnight`) ; écrans corrigés revus
  sur GLPI 12.0.2.
- axe-core 4.10 dans Chromium (Playwright) sur les écrans de `front/`, les onglets de la page du plugin, les
  étapes de l'assistant, les aperçus d'import, la carte et les parcours, « Ma journée » et l'onglet des profils.
- En complément : parcours au clavier, visibilité du focus, champs reliés à leur aide et à leurs erreurs,
  largeur de 640 px (équivalent d'un zoom de 200 %).

## Constats

| Écran | Critère WCAG 2.2 | Constat | État |
|---|---|---|---|
| Assistant | 1.3.1, 4.1.2 | Champs sans nom (calendrier, délais SLA/OLA, adresses, SMTP, couleurs, logos, droits LDAP) | Corrigé |
| Assistant | 1.4.1 | Liens noyés dans le texte, reconnaissables à la seule couleur | Corrigé |
| Assistant | 2.4.3, 4.1.3 | Focus perdu à la première et à la dernière étape ; changement d'étape non annoncé | Corrigé |
| Assistant | 3.3.1 | Valeur refusée dans une étape masquée : « Terminer » ne faisait rien, sans message | Corrigé |
| Imports, réglages | 1.3.1, 3.3.2 | Aides non reliées à leur champ ; listes d'entité et de groupe sans groupe nommé | Corrigé |
| Imports | 3.3.1 | Messages de fichier ou d'entité refusés non reliés au champ | Corrigé |
| Imports, espaces, plan d'adressage, historique | 1.4.3 | Boutons verts à 2,6:1 | Corrigé |
| « Ma journée » (palette sombre) | 1.4.3 | Textes secondaires à 1,3:1 | Corrigé |
| Audit | 2.5.8 | Liens de liste de moins de 24 px de haut | Corrigé |
| Carte de la base | 2.4.7 | Bouton « Carte » ou « Liste » enfoncé sans contour de focus visible | Corrigé |
| Parcours (préparation) | 1.3.1 | Étape ouverte signalée par sa seule bordure | Corrigé |
| Blueprint | 1.4.10 | Boutons débordant à 200 % de zoom | Corrigé |

## Passe suivante : 320 px, infobulles et noms

Mêmes outils, GLPI 11.0.13 en français.

| Écran | Critère WCAG 2.2 | Constat | État |
|---|---|---|---|
| Rangées de boutons, étiquettes, champs, assistant | 1.4.10 | Défilement horizontal à 320 px | Corrigé |
| Déploiement, assistant, audit, historique, espaces | 1.4.13, 2.1.1 | Texte lisible seulement au survol | Corrigé |
| Listes d'entité, de groupe, de catégorie, d'article | 4.1.2 | Bouton d'information sans nom | Retiré |
| Défis et badges | 4.1.2 | Liste multiple sans nom | Corrigé |
| Imports, audit, plan d'adressage | 4.1.3 | Résultats et alertes sans rôle | Corrigé |
| Tableaux qui défilent à 320 px (audit, sauvegardes...) | 2.1.1 | Défilement impossible au clavier | Corrigé : le cadre prend le focus quand il défile |

Reste à 320 px : les deux dates du pied de fiche de GLPI dépassent de 4 px sur la fiche d'un modèle.

## Ce qui vient de GLPI (non contourné)

| Élément de GLPI | Critère | Constat |
|---|---|---|
| Listes déroulantes | 4.1.2 | Champ de recherche d'une liste multiple sans libellé ; le libellé visible n'est pas relié à la liste (le plugin nomme le groupe qui l'entoure) |
| Matrice des droits d'un profil | 1.3.1, 4.1.2 | Cases sans libellé, en-tête de colonne vide |
| En-tête d'une fiche, menu utilisateur, fil d'Ariane | 1.4.3, 2.5.8 | Contraste de 4,1:1, cibles petites |
| Listes de recherche (profils, historique, carburants) | 1.3.1, 2.1.1 | En-tête de colonne vide, infobulles portées par des éléments non focalisables |
| Toutes les pages | 1.3.1, 2.1.4 | Pas de titre de niveau 1, touches d'accès en double |

## Non vérifié

- Aucun lecteur d'écran réel (NVDA, JAWS, VoiceOver).
- Ni Firefox ni Safari, ni mode de contraste forcé, ni réglage d'espacement du texte (1.4.12).
- Les autres palettes de GLPI, l'interface simplifiée, les courriels envoyés par le plugin.
- Les écrans qui demandent un service extérieur (reprise en direct d'un Jira ou d'un helpdesk).

## Contrôle automatique

`tests/Unit/TemplateAccessibilityTest.php` refuse, dans les gabarits, un champ sans libellé, un bouton ou un
lien à icône seule sans nom et une image sans `alt`. `tests/Unit/ScreenContrastTest.php` surveille les classes
de couleur. Ils ne remplacent pas l'audit.
