#!/usr/bin/env bash

#
# -------------------------------------------------------------------------
# Configuration GLPI Auto plugin for GLPI
# Copyright (C) 2026 Vincent GUILLOTTE
# https://github.com/parime/Configuration-glpi-auto
# -------------------------------------------------------------------------
# LICENSE
#
# This program is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version. See LICENSE for the full text.
# -------------------------------------------------------------------------
#


# Matrice de controle d'acces de bout en bout (vraies requetes HTTP, vraie session GLPI).
#
# Usage : access-matrix.sh <url GLPI> <none|delegate|admin> <login> <mot de passe> <json de setup.php>
#   none     : aucun droit sur ce plugin -> chaque page lui est refusee
#   delegate : droits de ce plugin seulement -> pages du plugin utilisables, audit refuse, et la
#              soumission de l'assistant n'ecrit aucun objet natif privilegie (la CI compare
#              `setup.php snapshot` avant/apres) ; geocodage vers une adresse interne refuse ;
#              blueprint piege neutralise une fois restaure
#   admin    : super-admin -> tout reste accessible (detecte un controle trop strict)
#
# Chaque page de front/ et ajax/ est soit testee ici (son chemin apparait dans ce fichier), soit
# justifiee dans tests/security/not-covered.txt : la CI le verifie.
set -u
BASE=$1 ROLE=$2 LOGIN=$3 PASSWORD=$4 IDS=$5
JAR=$(mktemp)
FAIL=0
id() { jq -r ".$1" <<< "$IDS"; }
code() { curl -s -o /dev/null -w '%{http_code}' -c "$JAR" -b "$JAR" "$@"; }
page() { curl -s -c "$JAR" -b "$JAR" "$@"; }
csrf() { curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' | sed 's/.*content="//;s/"//'; }
expect() { # libelle, attendu, obtenu
  if [ "$2" = "$3" ]; then echo "OK  $1 ($3)"; else echo "::error::$ROLE - $1 : attendu $2, obtenu $3"; FAIL=1; fi
}
shows() { # libelle, texte, attendu (oui|non), contenu
  local got=non; grep -qF "$2" <<< "$4" && got=oui
  expect "$1" "$3" "$got"
}
calendar_is_json() {
  local page_body
  page_body=$(page "$P/wizard.php")
  for var in initialCalendarDays initialCalendarDayHours; do
    if grep -qE "var $var = (\[[0-9,]*\]|\{[^;<]*\});" <<< "$page_body"; then
      echo "OK  $1 : $var est du JSON"
    else
      echo "::error::$ROLE - $1 : $var n'est pas du JSON : $(grep -o "var $var = [^;]*;" <<< "$page_body" | head -1)"
      FAIL=1
    fi
  done
}

for try in 1 2 3 4 5; do
  rm -f "$JAR"
  token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | sed 's/.*value="//;s/"//')
  curl -s -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "login_name=$LOGIN" --data-urlencode "login_password=$PASSWORD" \
    --data-urlencode "_glpi_csrf_token=$token" -d noAUTO=1 "$BASE/front/login.php"
  [ "$(code "$BASE/front/central.php")" = 200 ] && break
  [ "$try" = 5 ] && { echo "::error::connexion impossible pour $LOGIN"; exit 1; }
  sleep 3
done

P=$BASE/plugins/configurationglpiauto/front
A=$BASE/plugins/configurationglpiauto/ajax
case "$ROLE" in
  none)     OPEN=403; KNOW=403; KNOW_FIX=403; SPACE=403; AUDIT=403; AUDIT_FIX=403; JIRA=403; NET=403; MAILTEST=403; DOCKER=403; HELPDESK=403 ;;
  delegate) OPEN=200; KNOW=403; KNOW_FIX=403; SPACE=302; AUDIT=403; AUDIT_FIX=403; JIRA=403; NET=403; MAILTEST=403; DOCKER=403; HELPDESK=403 ;;
  *)        OPEN=200; KNOW=200; KNOW_FIX=302; SPACE=302; AUDIT=200; AUDIT_FIX=302; JIRA=200; NET=200; MAILTEST=404; DOCKER=404; HELPDESK=400 ;;
esac

# --- Chaque page du plugin : refusee sans droit, utilisable avec ---
expect "front/wizard.php"                       $OPEN "$(code "$P/wizard.php")"
expect "front/profile.php"                      $OPEN "$(code "$P/profile.php")"
expect "front/profile.form.php (blueprint)"     $OPEN "$(code "$P/profile.form.php?id=$(id profile)")"
expect "front/blueprint_import.php"             $OPEN "$(code "$P/blueprint_import.php")"
# Issue #473 : espaces de service, droit des profils et Blueprints ; un service inconnu renvoie a la
# liste. Publier avec une empreinte perimee n ecrit rien (la CI compare les objets natifs).
expect "front/space.php"                        $OPEN "$(code "$P/space.php")"
expect "front/space.form.php (nouvel espace)"   $OPEN "$(code "$P/space.form.php?service=hr&language=fr_FR&entities_id=0")"
expect "front/space.form.php (brouillon)"       $OPEN "$(code "$P/space.form.php?id=$(id space)")"
expect "front/space.form.php (confirmation)"    $OPEN "$(code "$P/space.form.php?id=$(id space)&review=1")"
expect "front/space.form.php (enregistrement)"  $SPACE "$(code -d "save=1&service=legal&language=en_GB&entities_id=0&_glpi_csrf_token=$(csrf)" "$P/space.form.php")"
expect "front/space.form.php (publication)"     $OPEN "$(code -d "publish=1&id=$(id space)&fingerprint=faux&_glpi_csrf_token=$(csrf)" "$P/space.form.php")"
expect "front/history.php"                      $OPEN "$(code "$P/history.php")"
# Issue #349 : carte de la base et parcours guides, droits natifs de la base de connaissances (absents
# du delegue) ; preparer un parcours exige le droit natif d administrer la base.
expect "front/knowledge.php (carte)"            $KNOW "$(code "$P/knowledge.php?view=map")"
expect "front/knowledge.php (parcours)"         $KNOW "$(code "$P/knowledge.php?view=guides")"
expect "front/guide.php (parcours publie)"      $KNOW "$(code "$P/guide.php?id=$(id guide)")"
expect "front/guide.form.php (preparation)"     $KNOW "$(code "$P/guide.form.php?id=$(id guide)")"
expect "front/guide.form.php (nouveau)"         $KNOW "$(code "$P/guide.form.php")"
expect "front/guide.form.php (creation)"        $KNOW_FIX "$(code -d "create=1&name=Matrice&text=Question&entities_id=0&_glpi_csrf_token=$(csrf)" "$P/guide.form.php")"
expect "front/guide.form.php (publication)"     $KNOW_FIX "$(code -d "publish=1&id=$(id guide)&_glpi_csrf_token=$(csrf)" "$P/guide.form.php")"
if [ "$KNOW" = 403 ]; then
  shows "front/guide.php : nom non divulgue" "Parcours securite" non "$(page "$P/guide.php?id=$(id guide)")"
fi
# Issue #345 : import Jira, exige aussi le droit natif de creer des tickets (absent du delegue).
expect "front/jiraimport.php"                   $JIRA "$(code "$P/jiraimport.php")"
# Issue #617 : import iTop, memes droits que l import Jira.
expect "front/itopimport.php"                   $JIRA "$(code "$P/itopimport.php")"
# Issue #575 : import Zendesk, Freshdesk et Znuny, memes droits ; service web a telecharger et lecture.
expect "front/helpdeskimport.php"               $JIRA "$(code "$P/helpdeskimport.php")"
expect "front/helpdeskimport.php (service web)" $JIRA "$(code "$P/helpdeskimport.php?webservice=1")"
# Issue #430 : import CSV generique, memes droits que l import Jira (dont la creation de tickets).
expect "front/csvimport.php"                    $JIRA "$(code "$P/csvimport.php")"
expect "front/referentials.php"                 $JIRA "$(code "$P/referentials.php")"
expect "front/referentials.php (modele)"        $JIRA "$(code "$P/referentials.php?template=location")"
# Issue #595 : creation, correspondance enregistree et reprise dans un Blueprint, memes droits.
for action in import save_mapping to_blueprint; do
  expect "front/referentials.php ($action)"     $JIRA "$(code -d "$action=1&type=location&entities_id=0&fingerprint=faux&content=nom%0Amatrice-595&_glpi_csrf_token=$(csrf)" "$P/referentials.php")"
done
# Issue #608 : import du parc, exige aussi le droit natif de creer un des types de materiel.
expect "front/assetimport.php"                  $JIRA "$(code "$P/assetimport.php")"
expect "front/assetimport.php (modele)"         $JIRA "$(code "$P/assetimport.php?template=1")"
expect "front/assetimport.php (creation)"       $JIRA "$(code -d "import=1&preset=generic&default_type=Computer&fingerprint=faux&content=nom%0Amatrice-608&_glpi_csrf_token=$(csrf)" "$P/assetimport.php")"
# Issue #609 : import de regles, exige aussi le droit natif de creer un des types de regle.
expect "front/ruleimport.php"                   $JIRA "$(code "$P/ruleimport.php")"
expect "front/ruleimport.php (modele)"          $JIRA "$(code "$P/ruleimport.php?template=right")"
expect "front/ruleimport.php (creation)"        $JIRA "$(code -d "import=1&type=right&fingerprint=faux&content=critere;valeur;profil%0Amemberof;matrice-609;Super-Admin&_glpi_csrf_token=$(csrf)" "$P/ruleimport.php")"
# Issue #343 : plan d'adressage, exige aussi les droits natifs sur les VLAN et reseaux IP.
expect "front/addressplan.php"                  $NET "$(code "$P/addressplan.php")"
expect "front/addressplan.php (creation)"       $NET "$(code -d "import=1&plan=Securite%091%09Securite%09192.0.2.0/24&_glpi_csrf_token=$(csrf)" "$P/addressplan.php")"
expect "front/history_restore.php (historique)" $OPEN "$(code "$P/history_restore.php?id=$(id history)")"
# Issue #338 : recapitulatif du deploiement direct (le deploiement lui-meme reste wizard.php).
expect "front/deploy.php"                       $OPEN "$(code "$P/deploy.php")"
expect "front/fueltype.php"                     $OPEN "$(code "$P/fueltype.php")"
expect "front/fueltype.form.php"                $OPEN "$(code "$P/fueltype.form.php?id=$(id fueltype)")"
expect "front/audit.php (consultation)"         $AUDIT "$(code "$P/audit.php")"
expect "front/audit.php (correction)"           $AUDIT_FIX "$(code -d "fix=notifications_disabled&_glpi_csrf_token=$(csrf)" "$P/audit.php")"
# Issues #614 et #615 : exports de la correspondance et controles personnalises, memes droits.
expect "front/audit.php (export CSV)"           $AUDIT "$(code "$P/audit.php?export=csv&framework=cis")"
expect "front/audit.php (export JSON)"          $AUDIT "$(code "$P/audit.php?export=json")"
# Issue #616 : liste de la configuration inutilisee et masquage confirme, memes droits que l audit.
expect "front/audit.php (export inutilises)"    $AUDIT "$(code "$P/audit.php?export=unused")"
expect "front/audit.php (masquage)"             $AUDIT_FIX "$(code -d "hide_unused=unused_categories&_glpi_csrf_token=$(csrf)" "$P/audit.php")"
expect "front/config.php (controle perso)"     $AUDIT_FIX "$(code -d "delete_custom_check=absent&_glpi_csrf_token=$(csrf)" "$P/config.php")"
# Issue #580 : journal de l analyse antivirus, memes droits que l audit.
expect "front/antivirus.php"                    $AUDIT "$(code "$P/antivirus.php")"
# Issue #495 : page de configuration du plugin (reglages de l audit deplaces), memes droits que
# l audit : droit du plugin et droit natif config, UPDATE des deux pour enregistrer.
expect "front/config.php (onglet General)"     $AUDIT "$(code "$P/config.php")"
expect "front/config.php (onglet Audit)"       $AUDIT "$(code "$P/config.php?tab=controls")"
expect "front/config.php (onglet Fin de support)" $AUDIT "$(code "$P/config.php?tab=eol")"
# Issue #349 : reglages de la carte et des parcours, memes droits que les autres reglages.
expect "front/config.php (onglet Connaissances)" $AUDIT "$(code "$P/config.php?tab=knowledge")"
expect "front/config.php (save_knowledge)"     $AUDIT_FIX "$(code -d "save_knowledge=1&knowledge_map=1&knowledge_guides=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
# Issue #348 : reglages de l onglet « Ma journee », memes droits que les autres reglages.
expect "front/config.php (onglet Ma journee)"  $AUDIT "$(code "$P/config.php?tab=workday")"
expect "front/config.php (save_workday)"       $AUDIT_FIX "$(code -d "save_workday=1&workday_alert_hours=4&_glpi_csrf_token=$(csrf)" "$P/config.php")"
# Issue #337 : reglages des defis et badges ; le partage des badges ne lit aucun identifiant et reste
# refuse tant que les badges sont desactives.
expect "front/config.php (page Defis et badges)" $AUDIT "$(code "$P/config.php?tab=team&challenge=$(id challenge)")"
expect "front/config.php (save_team)"          $AUDIT_FIX "$(code -d "save_team=1&_glpi_csrf_token=$(csrf)" "$P/config.php")"
expect "front/config.php (save_challenge)"     $AUDIT_FIX "$(code -d "save_challenge=1&challenge_id=$(id challenge)&_glpi_csrf_token=$(csrf)" "$P/config.php")"
expect "front/badge.form.php (badges desactives)" 403 "$(code -d "share_badges=1&_glpi_csrf_token=$(csrf)" "$P/badge.form.php")"
expect "front/config.php (enregistrement)"     $AUDIT_FIX "$(code -d "save_park=1&audit_ghost_days=30&audit_warranty_days=30&_glpi_csrf_token=$(csrf)" "$P/config.php")"
expect "front/audit.php (ancien formulaire)"   $AUDIT_FIX "$(code -d "save_park=1&audit_ghost_days=30&audit_warranty_days=30&_glpi_csrf_token=$(csrf)" "$P/audit.php")"
# Issue #429 : test de connexion d'un collecteur, exige aussi le droit natif config (collecteurs) ;
# le super-admin obtient 404 pour un collecteur inexistant.
expect "ajax/mailcollector_test.php"            $MAILTEST "$(code -X POST -H "X-Glpi-Csrf-Token: $(csrf)" -H 'X-Requested-With: XMLHttpRequest' -d 'id=0' "$A/mailcollector_test.php")"
# Issue #575 : tranche de lecture ; un outil inconnu ne lit rien, meme avec les droits.
expect "ajax/helpdesk_read.php"                 $HELPDESK "$(code -X POST -H "X-Glpi-Csrf-Token: $(csrf)" -H 'X-Requested-With: XMLHttpRequest' -d 'source=inconnu' "$A/helpdesk_read.php")"
# Issue #452 : connexions d'Inventaire Docker, exige aussi le droit natif config ; le super-admin
# obtient 404 quand le plugin Inventaire Docker n'est pas installe (cas de la CI).
expect "ajax/dockerinventory_connection.php"    $DOCKER "$(code -X POST -H "X-Glpi-Csrf-Token: $(csrf)" -H 'X-Requested-With: XMLHttpRequest' -d 'action=test&type=portainer' "$A/dockerinventory_connection.php")"
if [ "$ROLE" = none ]; then
  expect "ajax/geocode.php" 403 "$(code "$A/geocode.php?q=rue%20de%20la%20Paix")"
  rm -f "$JAR"; exit $FAIL
fi

# --- SSRF : le service de geocodage configure pointe vers 127.0.0.1, le proxy refuse de l'appeler ---
shows "ajax/geocode.php : adresse interne refusee" "misconfigured_endpoint" oui \
  "$(page "$A/geocode.php?q=rue%20de%20la%20Paix")"

if [ "$ROLE" = delegate ]; then
  # Soumission de l'assistant demandant toutes les regles natives, avec une charge XSS envoyee
  # directement sous les noms de COLONNES (contournement de prepareInput() de la 1.3.0).
  code --data-urlencode "calendar_days=0;alert(document.cookie)//" --data-urlencode "calendar_day_hours=1;alert(1)//" \
    -d "finish=1&validation_supervisor_routing_enabled=1&field_unicity_enabled=1&manufacturer_dictionary_enabled=1&software_dictionary_enabled=1&os_dictionary_enabled=1&virtual_printers_ignored=1&software_categories_enabled=1&asset_types_enabled=1&assetsign_triggers_enabled=1&custom_palette_enabled=1&mail_collectors_enabled=1&mail_collectors%5B0%5D%5Baddress%5D=support%40exemple.test&mail_collectors%5B0%5D%5Bserver%5D=imap.exemple.test&mail_reject_auto_replies=1&mail_allowed_domains=exemple.test&_glpi_csrf_token=$(csrf)" \
    "$P/wizard.php" > /dev/null
  calendar_is_json "assistant soumis avec une charge XSS"
  # Issue #473 : publication confirmee avec la vraie empreinte. Sans droit natif sur les collecteurs et
  # leurs regles, rien n est cree de ce cote (snapshot) et l espace le dit.
  fingerprint=$(page "$P/space.form.php?id=$(id space)&review=1" | grep -o 'name="fingerprint" value="[^"]*"' | sed 's/.*value="//;s/"//')
  code -d "publish=1&id=$(id space)&fingerprint=$fingerprint&_glpi_csrf_token=$(csrf)" "$P/space.form.php" > /dev/null
  # Blueprint piege (memes charges, stockees dans le fichier) restaure en entier.
  code -d "restore_all=1&itemtype=GlpiPlugin%5CConfigurationglpiauto%5CConfigurationProfile&id=$(id profile)&_glpi_csrf_token=$(csrf)" \
    "$P/history_restore.php" > /dev/null
  calendar_is_json "blueprint piege restaure"
fi

rm -f "$JAR"
exit $FAIL
