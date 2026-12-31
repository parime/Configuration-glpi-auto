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


# Test XSS de bout en bout : apres `setup.php xss`, chaque champ texte libre (configuration,
# arborescence d'entites, type de carburant, point d'historique, blueprint) contient
# <svg/onload=alert('xss-canary')>. Aucune page ne doit restituer cette charge telle quelle.
#
# Usage : xss-check.sh <url GLPI> <json de setup.php xss>
set -u
BASE=$1 IDS=$2
CANARY="<svg/onload=alert('xss-canary')>"
JAR=$(mktemp)
FAIL=0
RENDERED=0
id() { jq -r ".$1" <<< "$IDS"; }
# GLPI 11 protège ses formulaires par un jeton ; GLPI 12 par l'origine de la requête, que le navigateur
# annonce dans Sec-Fetch-Site. ORIGIN accompagne chaque envoi.
MAJOR=$(id glpi_major)
case $MAJOR in
  11) ORIGIN=() ;;
  12) ORIGIN=(-H 'Sec-Fetch-Site: same-origin') ;;
  *) echo "::error::version de GLPI inconnue : $MAJOR"; exit 1 ;;
esac
check() { # libelle, url
  local body status
  body=$(curl -s -w '\n%{http_code}' -c "$JAR" -b "$JAR" "$2")
  status=${body##*$'\n'}
  body=${body%$'\n'*}
  if [ "$status" != 200 ]; then
    echo "::error::$1 : code HTTP $status (page non verifiee)"; FAIL=1; return
  fi
  if grep -qF "$CANARY" <<< "$body"; then
    echo "::error::$1 : charge XSS restituee sans echappement"; FAIL=1; return
  fi
  grep -q "xss-canary" <<< "$body" && RENDERED=$((RENDERED + 1))
  echo "OK  $1"
}

for try in 1 2 3 4 5; do
  rm -f "$JAR"
  token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/" | grep -o 'name="_glpi_csrf_token" value="[^"]*"' | sed 's/.*value="//;s/"//')
  curl -s -o /dev/null -c "$JAR" -b "$JAR" --data-urlencode "login_name=glpi" --data-urlencode "login_password=glpi" \
    --data-urlencode "_glpi_csrf_token=$token" -d noAUTO=1 "$BASE/front/login.php"
  [ "$(curl -s -o /dev/null -w '%{http_code}' -c "$JAR" -b "$JAR" "$BASE/front/central.php")" = 200 ] && break
  [ "$try" = 5 ] && { echo "::error::connexion impossible"; exit 1; }
  sleep 3
done

P=$BASE/plugins/configurationglpiauto/front
# GLPI 12 n'ouvre l'import de regles qu'apres une nouvelle saisie du mot de passe : sans elle, la page et
# son apercu ne seraient pas verifies.
if [ "$MAJOR" = 12 ]; then
  rules_page() { curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -c "$JAR" -b "$JAR" "$P/ruleimport.php"; }
  got=$(rules_page)
  if [ "$got" != "302 $BASE/ReAuth/Prompt" ]; then
    echo "::error::front/ruleimport.php : attendu la demande de mot de passe, obtenu $got"; FAIL=1
  fi
  curl -s -o /dev/null -c "$JAR" -b "$JAR" "${ORIGIN[@]}" --data-urlencode "user_input=glpi" "$BASE/ReAuth/Verify"
  got=$(rules_page)
  if [ "$got" = "200 " ]; then
    echo "OK  import de regles ouvert apres la nouvelle saisie du mot de passe"
  else
    echo "::error::front/ruleimport.php : toujours ferme apres la saisie du mot de passe ($got)"; FAIL=1
  fi
fi
# Issue #609 : apercu d'un tableau de regles piege (nom, valeur, colonne inconnue, objets introuvables).
token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' | sed 's/.*content="//;s/"//')
preview=$(curl -s -c "$JAR" -b "$JAR" "${ORIGIN[@]}" -d "preview=1&type=right" --data-urlencode "prefix=$CANARY" --data-urlencode "_glpi_csrf_token=$token" \
  --data-urlencode "content=$(printf 'nom;critere;valeur;profil;groupe;%s\n%s;memberof;%s;Self-Service;%s;\n%s;%s;x;%s;;\n' "$CANARY" "$CANARY" "$CANARY" "$CANARY" "$CANARY" "$CANARY" "$CANARY")" "$P/ruleimport.php")
if grep -qF "$CANARY" <<< "$preview" || ! grep -q "xss-canary" <<< "$preview"; then
  echo "::error::front/ruleimport.php (apercu) : charge XSS restituee sans echappement, ou apercu absent"; FAIL=1
else
  echo "OK  front/ruleimport.php (apercu)"
fi
# Issue #595 : titres, valeurs, titres en double et nom de correspondance pieges ; la correspondance
# enregistree est ensuite affichee par la page elle-meme (boucle plus bas).
token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' | sed 's/.*content="//;s/"//')
preview=$(curl -s -c "$JAR" -b "$JAR" "${ORIGIN[@]}" -d "save_mapping=1&type=location&entities_id=0&column[name]=0" --data-urlencode "mapping_name=$CANARY" --data-urlencode "_glpi_csrf_token=$token" \
  --data-urlencode "content=$(printf 'nom;ville;%s;%s\n%s;%s;%s;\n' "$CANARY" "$CANARY" "$CANARY" "$CANARY" "$CANARY")" "$P/referentials.php")
if grep -qF "$CANARY" <<< "$preview" || [ "$(grep -c "xss-canary" <<< "$preview")" -lt 5 ]; then
  echo "::error::front/referentials.php (apercu) : charge XSS restituee sans echappement, ou apercu absent"; FAIL=1
else
  echo "OK  front/referentials.php (apercu)"
fi
# Issue #608 : apercu d'un parc piege (toutes les colonnes, colonne inconnue, objets introuvables).
token=$(curl -s -c "$JAR" -b "$JAR" "$BASE/front/central.php" | grep -o 'glpi:csrf_token" content="[^"]*"' | sed 's/.*content="//;s/"//')
preview=$(curl -s -c "$JAR" -b "$JAR" "${ORIGIN[@]}" -d "preview=1&preset=generic&default_type=Computer&create_missing=1" --data-urlencode "_glpi_csrf_token=$token" \
  --data-urlencode "content=$(printf 'nom;numero de serie;categorie;modele;lieu;utilisateur;groupe;prix;%s\n%s;1;%s;%s;%s;%s;;;\nx;2;;;;;%s;%s;\n' "$CANARY" "$CANARY" "$CANARY" "$CANARY" "$CANARY" "$CANARY" "$CANARY" "$CANARY")" "$P/assetimport.php")
if grep -qF "$CANARY" <<< "$preview" || [ "$(grep -c "xss-canary" <<< "$preview")" -lt 5 ]; then
  echo "::error::front/assetimport.php (apercu) : charge XSS restituee sans echappement, ou apercu absent"; FAIL=1
else
  echo "OK  front/assetimport.php (apercu)"
fi
for url in wizard.php profile.php "profile.form.php?id=$(id profile)" "profile.form.php?id=$(id profile)&export_snapshot=1" \
  history.php "history_restore.php?id=$(id history)" \
  "history_restore.php?itemtype=GlpiPlugin%5CConfigurationglpiauto%5CConfigurationProfile&id=$(id profile)" \
  fueltype.php "fueltype.form.php?id=$(id fueltype)" space.php "space.form.php?id=$(id space)" "space.form.php?id=$(id space)&review=1" audit.php antivirus.php blueprint_import.php deploy.php referentials.php assetimport.php ruleimport.php "history_restore.php?id=$(id rule_import)" "history_restore.php?id=$(id asset_import)" "history_restore.php?id=$(id hidden_items)" \
  "config.php?tab=general" "config.php?tab=controls" "config.php?tab=eol" "config.php?tab=workday" "config.php?tab=knowledge" "config.php?tab=team" "config.php?tab=team&challenge=$(id challenge)" \
  "knowledge.php?view=map" "knowledge.php?view=guides" "guide.php?id=$(id guide)" "guide.php?id=$(id guide)&step=3" "guide.form.php?id=$(id guide)" "guide.form.php?id=$(id guide)&step=2"; do
  check "front/$url" "$P/$url"
done

rm -f "$JAR"
if [ "$RENDERED" -lt 5 ]; then
  echo "::error::la charge n'apparait (echappee) que sur $RENDERED page(s) : les donnees piegees ne sont pas affichees, le test ne prouve rien"
  FAIL=1
else
  echo "OK  charge affichee echappee sur $RENDERED pages"
fi
exit $FAIL
