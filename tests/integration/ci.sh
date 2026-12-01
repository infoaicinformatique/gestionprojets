#!/bin/bash
# Vérification complète des intégrations sur un Nextcloud neuf (CI GitHub, ou en local) :
#
#   tests/integration/ci.sh 35 /tmp/gp-ci        (version majeure de Nextcloud, dossier de travail)
#
# Télécharge Nextcloud, l'installe (SQLite), y copie l'application construite (js/ compris : npm run build avant),
# démarre Nextcloud et les faux serveurs Mattermost / Rocket.Chat, prépare un projet de test
# (preparer_instance.py) puis lance verifier_integrations.py avec la passe sur l'interface.
# Code de sortie 1 si une vérification échoue. Rapport JSON dans <dossier>/rapport.json.
set -euo pipefail

MAJEURE="${1:?version majeure de Nextcloud, ex. 35}"
DIR="$(mkdir -p "${2:-/tmp/gp-ci}" && cd "${2:-/tmp/gp-ci}" && pwd)"
APP_DIR="$(cd "$(dirname "$0")/../.." && pwd)"
HERE="$APP_DIR/tests/integration"
PORT="${PORT:-8080}"
URL="http://localhost:$PORT"
NC="$DIR/nextcloud"

echo "▶ Nextcloud $MAJEURE dans $DIR"
if [ ! -f "$NC/occ" ]; then
	# Archive gardée entre deux exécutions (NC_CACHE, cache de la CI) ; téléchargement borné et répété en cas d'échec
	CACHE="${NC_CACHE:-$DIR}"; CACHE="${CACHE/#\~/$HOME}"
	ARCHIVE="$CACHE/nextcloud-latest-$MAJEURE.tar.bz2"
	mkdir -p "$(dirname "$ARCHIVE")"
	if [ ! -s "$ARCHIVE" ] || ! bzip2 -tq "$ARCHIVE" 2>/dev/null; then
		curl -fsSL --connect-timeout 20 --max-time 600 --retry 4 --retry-delay 10 --retry-all-errors \
			-o "$ARCHIVE.part" "https://download.nextcloud.com/server/releases/latest-$MAJEURE.tar.bz2"
		mv "$ARCHIVE.part" "$ARCHIVE"
	fi
	tar -xjf "$ARCHIVE" -C "$DIR"
fi
rm -rf "$DIR/data" "$NC/config/config.php" "$NC/custom_apps"
php "$NC/occ" maintenance:install --database sqlite --admin-user admin --admin-pass 'Adm1n-Pass-2026!' --data-dir "$DIR/data" >/dev/null
php "$NC/occ" config:system:set overwrite.cli.url --value="$URL" >/dev/null
mkdir -p "$NC/custom_apps"
# apps/ en lecture seule, custom_apps/ pour les applications ajoutées (disposition de Nextcloud AIO)
php -r '$f = $argv[1] . "/config/config.php"; include $f;
	$CONFIG["apps_paths"] = [["path" => $argv[1] . "/apps", "url" => "/apps", "writable" => false],
		["path" => $argv[1] . "/custom_apps", "url" => "/custom_apps", "writable" => true]];
	file_put_contents($f, "<?php\n\$CONFIG = " . var_export($CONFIG, true) . ";\n");' "$NC"
php "$NC/occ" status | grep versionstring

echo "▶ Application installée dans custom_apps (comme sur Nextcloud AIO)"
rm -rf "$NC/custom_apps/gestionprojets" && mkdir -p "$NC/custom_apps/gestionprojets"
(cd "$APP_DIR" && cp -r appinfo lib templates img css js l10n "$NC/custom_apps/gestionprojets/")

echo "▶ Serveurs"
# Un serveur déjà présent sur ce port fausserait tout le test
if curl -fs -o /dev/null "$URL/status.php"; then echo "✘ le port $PORT est déjà utilisé" >&2; exit 1; fi
: > "$DIR/mattermost.log"; : > "$DIR/rocketchat.log"; : > "$DIR/matrix.log"; : > "$DIR/smtp.log"; rm -rf "$DIR/maildir"
# Messagerie de test : boîte IMAP des demandes (e-mail → tâche) et SMTP qui journalise les envois
python3 "$HERE/fake_mail.py" --imap-port 1143 --smtp-port 2525 --maildir "$DIR/maildir" --smtp-log "$DIR/smtp.log" > "$DIR/fake-mail.out" 2>&1 &
for k in "mail_smtpmode smtp" "mail_smtphost 127.0.0.1" "mail_from_address noreply" "mail_domain exemple.test"; do
	set -- $k; php "$NC/occ" config:system:set "$1" --value "$2" >/dev/null
done
php "$NC/occ" config:system:set mail_smtpport --value 2525 --type integer >/dev/null
python3 "$HERE/fake_mattermost.py" --port 8065 --log "$DIR/mattermost.log" --token jeton-bot --team palmbeach --users alice,bob > "$DIR/fake-mm.out" 2>&1 &
python3 "$HERE/fake_matrix.py" --port 8008 --log "$DIR/matrix.log" --token jeton-matrix > "$DIR/fake-matrix.out" 2>&1 &
python3 "$HERE/fake_rocketchat.py" --port 3000 --log "$DIR/rocketchat.log" --user-id botid0000000000 --token jeton-rc --users alice,bob > "$DIR/fake-rc.out" 2>&1 &
# (sans sous-shell : le serveur est bien arrêté à la fin par le « trap »)
NO_PROXY="localhost,127.0.0.1" no_proxy="localhost,127.0.0.1" PHP_CLI_SERVER_WORKERS=4 php -S "localhost:$PORT" -t "$NC" > "$DIR/php-server.log" 2>&1 &
trap 'kill $(jobs -p) 2>/dev/null; pkill -P $$ 2>/dev/null || true' EXIT
for _ in $(seq 1 30); do curl -fs -o /dev/null "$URL/status.php" && break; sleep 1; done

python3 "$HERE/preparer_instance.py" --url "$URL" --occ "php $NC/occ" --mattermost http://127.0.0.1:8065 --rocketchat http://127.0.0.1:3000 \
	--matrix http://127.0.0.1:8008 | tee "$DIR/preparation.log"
PROJET="$(sed -n 's/^PROJET=//p' "$DIR/preparation.log")"

echo "▶ Vérification"
python3 "$HERE/verifier_integrations.py" --url "$URL" --project "$PROJET" --user 'alice:Alice-Pass-2026!' --member 'bob:Bob-Pass-2026!' \
	--mattermost-log "$DIR/mattermost.log" --mattermost-url http://127.0.0.1:8065 --mattermost-token jeton-bot --mattermost-command-token jeton-commande \
	--rocketchat-log "$DIR/rocketchat.log" --rocketchat-url http://127.0.0.1:3000 --rocketchat-user-id botid0000000000 --rocketchat-token jeton-rc \
	--rocketchat-webhook-token jeton-webhook --matrix-log "$DIR/matrix.log" --matrix-url http://127.0.0.1:8008 --occ "php $NC/occ" \
	--smtp-log "$DIR/smtp.log" --maildir "$DIR/maildir" --imap-port 1143 --ui --json "$DIR/rapport.json"
