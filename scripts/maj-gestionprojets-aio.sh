#!/bin/bash
# Mise à jour de l'app Gestion de projets dans Nextcloud AIO, en une commande.
#
#   sudo ./maj-gestionprojets-aio.sh              dernière version publiée
#   sudo ./maj-gestionprojets-aio.sh 1.23.0       une version précise
#   sudo ./maj-gestionprojets-aio.sh gestionprojets-1.23.0.tar.gz   une archive déjà téléchargée
#   sudo ./maj-gestionprojets-aio.sh --retour     remet la version d'avant (dernière sauvegarde)
#   sudo ./maj-gestionprojets-aio.sh --auto       mise à jour automatique chaque nuit (3 h)
#   sudo ./maj-gestionprojets-aio.sh --auto 04:30 … à l'heure choisie
#   sudo ./maj-gestionprojets-aio.sh --auto-retrait   plus de mise à jour automatique
#
# Options :
#   -c, --conteneur NOM   conteneur Nextcloud (défaut : nextcloud-aio-nextcloud)
#   -y, --oui             sans demander de confirmation
#   -f, --forcer          réinstalle même si la version est déjà en place
#   -h, --aide            cette aide
#
# Étapes : téléchargement depuis les releases GitHub, contrôle de l'empreinte SHA-256,
# sauvegarde de la version en place (dans /var/backups/gestionprojets, les 5 dernières sont gardées),
# remplacement du dossier custom_apps/gestionprojets, puis « occ upgrade ». En cas d'échec
# de l'installation, la version d'avant est remise d'elle-même.
# La mise à jour automatique est une tâche planifiée (minuteur systemd, sinon cron)
# qui lance ce script avec -y ; son journal est dans /var/log/maj-gestionprojets.log.
set -euo pipefail

REPO="infoaicinformatique/gestionprojets"
CONTENEUR="${CONTENEUR:-nextcloud-aio-nextcloud}"
APPS="/var/www/html/custom_apps"
SAUVEGARDES="${SAUVEGARDES:-/var/backups/gestionprojets}"
GARDER=5
VERSION=""
LOCALE=""
OUI=0
FORCER=0
RETOUR=0
AUTO=""
AUTO_HEURE="03:00"
JOURNAL="/var/log/maj-gestionprojets.log"

aide() { sed -n '2,23p' "$0" | sed 's/^# \{0,1\}//'; }
if [ -t 1 ]; then
	info() { printf '\033[1;34m▶\033[0m %s\n' "$*"; }
	ok() { printf '\033[1;32m✔\033[0m %s\n' "$*"; }
	erreur() { printf '\033[1;31m✘\033[0m %s\n' "$*" >&2; exit 1; }
else
	# (dans le journal de la tâche planifiée : sans couleurs, avec l'heure)
	info() { printf '%s ▶ %s\n' "$(date '+%F %T')" "$*"; }
	ok() { printf '%s ✔ %s\n' "$(date '+%F %T')" "$*"; }
	erreur() { printf '%s ✘ %s\n' "$(date '+%F %T')" "$*" >&2; exit 1; }
fi

while [ $# -gt 0 ]; do
	case "$1" in
		-c|--conteneur) CONTENEUR="${2:?nom du conteneur manquant}"; shift 2 ;;
		-y|--oui) OUI=1; shift ;;
		-f|--forcer) FORCER=1; shift ;;
		-r|--retour) RETOUR=1; shift ;;
		--auto)
			AUTO=installer; shift
			if [ $# -gt 0 ] && [[ "$1" =~ ^[0-9]{1,2}:[0-9]{2}$ ]]; then AUTO_HEURE="$1"; shift; fi ;;
		--auto-retrait) AUTO=retirer; shift ;;
		-h|--aide|--help) aide; exit 0 ;;
		-*) erreur "option inconnue : $1 (voir --aide)" ;;
		*) if [ -f "$1" ]; then LOCALE="$(readlink -f "$1")"; else VERSION="${1#v}"; fi; shift ;;
	esac
done

[ "$(id -u)" -eq 0 ] || erreur "à lancer en root (sudo $0 …)"
command -v docker >/dev/null || erreur "docker introuvable"
docker info >/dev/null 2>&1 || erreur "Docker ne répond pas (service arrêté ?)"
command -v curl >/dev/null || erreur "curl introuvable (apt install curl)"
command -v sha256sum >/dev/null || erreur "sha256sum introuvable"
[ "$(docker inspect -f '{{.State.Running}}' "$CONTENEUR" 2>/dev/null)" = true ] \
	|| erreur "le conteneur $CONTENEUR ne tourne pas (voir docker ps, ou l'option -c)"

# --- mise à jour automatique : la tâche planifiée --------------------------------
UNITE=/etc/systemd/system/maj-gestionprojets
CRON=/etc/cron.d/maj-gestionprojets
avec_systemd() { [ -d /run/systemd/system ] && command -v systemctl >/dev/null; }

auto_retirer() {
	if avec_systemd; then
		systemctl disable --now maj-gestionprojets.timer >/dev/null 2>&1 || true
		rm -f "$UNITE.timer" "$UNITE.service"
		systemctl daemon-reload
	fi
	rm -f "$CRON"
}

auto_installer() {
	local h m moi
	h="${AUTO_HEURE%%:*}"; m="${AUTO_HEURE##*:}"
	[ "$((10#$h))" -le 23 ] && [ "$((10#$m))" -le 59 ] || erreur "heure invalide : $AUTO_HEURE (par exemple 03:00)"
	moi="$(readlink -f "$0")"
	case "$moi" in /tmp/*|/var/tmp/*) erreur "placez d'abord le script à demeure, par exemple dans /usr/local/bin/maj-gestionprojets" ;; esac
	auto_retirer
	if avec_systemd; then
		cat > "$UNITE.service" <<UNIT
[Unit]
Description=Mise à jour de Gestion de projets (Nextcloud)
After=docker.service
Wants=docker.service

[Service]
Type=oneshot
ExecStart=$moi -y -c $CONTENEUR
StandardOutput=append:$JOURNAL
StandardError=append:$JOURNAL
UNIT
		cat > "$UNITE.timer" <<UNIT
[Unit]
Description=Mise à jour de Gestion de projets chaque nuit

[Timer]
OnCalendar=*-*-* $(printf '%02d:%02d' "$((10#$h))" "$((10#$m))"):00
RandomizedDelaySec=15min
Persistent=true

[Install]
WantedBy=timers.target
UNIT
		systemctl daemon-reload
		systemctl enable --now maj-gestionprojets.timer >/dev/null
		ok "Mise à jour automatique chaque jour vers $(printf '%02d:%02d' "$((10#$h))" "$((10#$m))") (minuteur systemd maj-gestionprojets.timer)."
		echo "   Prochaine fois : systemctl list-timers maj-gestionprojets.timer"
	else
		command -v crontab >/dev/null || [ -d /etc/cron.d ] || erreur "ni systemd ni cron sur cette machine"
		printf '# Mise à jour de Gestion de projets (retrait : sudo %s --auto-retrait)\n%d %d * * * root %s -y -c %s >> %s 2>&1\n' \
			"$moi" "$((10#$m))" "$((10#$h))" "$moi" "$CONTENEUR" "$JOURNAL" > "$CRON"
		chmod 644 "$CRON"
		ok "Mise à jour automatique chaque jour à $(printf '%02d:%02d' "$((10#$h))" "$((10#$m))") (cron : $CRON)."
	fi
	echo "   Journal : $JOURNAL — retour à la version d'avant : sudo $moi --retour"
}

if [ "$AUTO" = retirer ]; then
	auto_retirer
	ok "Plus de mise à jour automatique."
	exit 0
fi
if [ "$AUTO" = installer ]; then
	auto_installer
	exit 0
fi

dans() { docker exec "$CONTENEUR" "$@"; }
occ() { docker exec --user www-data "$CONTENEUR" php occ "$@"; }
version_en_place() {
	dans sh -c "sed -n 's:.*<version>\(.*\)</version>.*:\1:p' $APPS/gestionprojets/appinfo/info.xml 2>/dev/null" | head -n1
}
confirmer() {
	[ "$OUI" -eq 1 ] && return 0
	read -r -p "$1 [o/N] " r
	case "$r" in o|O|oui|Oui|OUI|y|Y) return 0 ;; *) echo "Abandon."; exit 0 ;; esac
}

# met l'archive $1 (sur l'hôte) à la place de custom_apps/gestionprojets, sans laisser de dossier à moitié copié
installer() {
	dans sh -c "rm -rf /tmp/gestionprojets-maj && mkdir -p /tmp/gestionprojets-maj" || return 1
	docker cp "$1" "$CONTENEUR":/tmp/gestionprojets-maj/archive.tar.gz || return 1
	dans sh -c "cd /tmp/gestionprojets-maj && tar -xzf archive.tar.gz && test -f gestionprojets/appinfo/info.xml" || return 1
	dans sh -c "rm -rf $APPS/gestionprojets.ancien && if [ -d $APPS/gestionprojets ]; then mv $APPS/gestionprojets $APPS/gestionprojets.ancien; fi \
		&& mv /tmp/gestionprojets-maj/gestionprojets $APPS/gestionprojets && chown -R www-data:www-data $APPS/gestionprojets \
		&& rm -rf $APPS/gestionprojets.ancien /tmp/gestionprojets-maj"
}

mkdir -p "$SAUVEGARDES"
ACTUELLE="$(version_en_place || true)"

if [ "$RETOUR" -eq 1 ]; then
	DERNIERE="$(ls -1t "$SAUVEGARDES"/gestionprojets-*.tar.gz 2>/dev/null | head -n1 || true)"
	[ -n "$DERNIERE" ] || erreur "aucune sauvegarde dans $SAUVEGARDES"
	info "Version en place : ${ACTUELLE:-aucune}"
	confirmer "Remettre $(basename "$DERNIERE") ?"
	installer "$DERNIERE"
	occ upgrade || true
	ok "Remis : $(version_en_place)"
	exit 0
fi

if [ -n "$LOCALE" ]; then
	VERSION="$(tar -xzOf "$LOCALE" gestionprojets/appinfo/info.xml 2>/dev/null | sed -n 's:.*<version>\(.*\)</version>.*:\1:p' | head -n1)"
	[ -n "$VERSION" ] || erreur "$LOCALE n'est pas une archive de Gestion de projets"
fi
if [ -z "$VERSION" ]; then
	info "Recherche de la dernière version publiée…"
	VERSION="$(curl -fsSL "https://api.github.com/repos/$REPO/releases/latest" \
		| sed -n 's/.*"tag_name": *"v\{0,1\}\([^"]*\)".*/\1/p' | head -n1)"
	[ -n "$VERSION" ] || erreur "impossible de lire la dernière version sur GitHub (réseau ?) : indiquez-la, par exemple $0 1.142.0"
fi
[[ "$VERSION" =~ ^[0-9]+(\.[0-9]+)*$ ]] || erreur "version invalide : $VERSION"

info "Version en place : ${ACTUELLE:-aucune}   →   version demandée : $VERSION"
if [ "$ACTUELLE" = "$VERSION" ] && [ "$FORCER" -eq 0 ]; then
	ok "Déjà à jour (--forcer pour réinstaller)."
	exit 0
fi
if [ -n "$ACTUELLE" ] && [ "$(printf '%s\n%s\n' "$ACTUELLE" "$VERSION" | sort -V | head -n1)" = "$VERSION" ] && [ "$ACTUELLE" != "$VERSION" ]; then
	info "Attention : $VERSION est plus ancienne que la version en place ($ACTUELLE)."
fi
confirmer "Installer la version $VERSION ?"

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
BASE="https://github.com/$REPO/releases/download/v$VERSION"
ARCHIVE="gestionprojets-$VERSION.tar.gz"

if [ -n "$LOCALE" ]; then
	cp "$LOCALE" "$TMP/$ARCHIVE"
	if [ -f "$LOCALE.sha256" ]; then
		(cd "$(dirname "$LOCALE")" && sha256sum -c --quiet "$(basename "$LOCALE").sha256") || erreur "empreinte SHA-256 incorrecte : archive refusée"
		ok "Empreinte vérifiée : $(cut -d' ' -f1 "$LOCALE.sha256")"
	else
		info "Archive locale $(basename "$LOCALE") (sans fichier .sha256 à côté : empreinte non vérifiée)"
	fi
else
	info "Téléchargement de $ARCHIVE…"
	curl -fsSL -o "$TMP/$ARCHIVE" "$BASE/$ARCHIVE" || erreur "téléchargement impossible : $BASE/$ARCHIVE (version publiée ?)"
	curl -fsSL -o "$TMP/$ARCHIVE.sha256" "$BASE/$ARCHIVE.sha256" || erreur "empreinte introuvable : $BASE/$ARCHIVE.sha256"
	(cd "$TMP" && sha256sum -c --quiet "$ARCHIVE.sha256") || erreur "empreinte SHA-256 incorrecte : archive refusée"
	ok "Empreinte vérifiée : $(cut -d' ' -f1 "$TMP/$ARCHIVE.sha256")"
fi
DANS_ARCHIVE="$(tar -xzOf "$TMP/$ARCHIVE" gestionprojets/appinfo/info.xml | sed -n 's:.*<version>\(.*\)</version>.*:\1:p' | head -n1)"
[ "$DANS_ARCHIVE" = "$VERSION" ] || erreur "l'archive annonce la version '$DANS_ARCHIVE' au lieu de $VERSION"

# le script lui-même, à jour avec la version (celui joint à sa release) : dès maintenant,
# même si la suite (occ upgrade) signale une erreur
MOI="$(readlink -f "$0")"
if [ -z "$LOCALE" ] && [ -w "$MOI" ] && curl -fsSL -o "$TMP/maj-gestionprojets-aio.sh" "$BASE/maj-gestionprojets-aio.sh" 2>/dev/null \
	&& bash -n "$TMP/maj-gestionprojets-aio.sh" && head -n1 "$TMP/maj-gestionprojets-aio.sh" | grep -q '^#!/bin/bash' \
	&& ! cmp -s "$TMP/maj-gestionprojets-aio.sh" "$MOI"; then
	# (à côté puis renommé : le script en cours continue de lire l'ancien fichier)
	install -m 755 "$TMP/maj-gestionprojets-aio.sh" "$MOI.nouveau" && mv -f "$MOI.nouveau" "$MOI" \
		&& info "Script de mise à jour remis à jour ($MOI)."
fi

SAUVEGARDE=""
if [ -n "$ACTUELLE" ]; then
	SAUVEGARDE="$SAUVEGARDES/gestionprojets-$ACTUELLE-$(date +%Y%m%d-%H%M%S).tar.gz"
	info "Sauvegarde de la version $ACTUELLE dans $SAUVEGARDE"
	dans tar -czf - -C "$APPS" gestionprojets > "$SAUVEGARDE"
	ls -1t "$SAUVEGARDES"/gestionprojets-*.tar.gz | tail -n +$((GARDER + 1)) | xargs -r rm -f
fi

info "Installation…"
if ! installer "$TMP/$ARCHIVE"; then
	[ -n "$SAUVEGARDE" ] && { info "Échec : remise de la version $ACTUELLE"; installer "$SAUVEGARDE"; }
	erreur "installation échouée"
fi

info "occ upgrade…"
if ! occ upgrade; then
	echo
	# « occ upgrade » met aussi à jour d'autres apps (depuis l'App Store) : l'erreur peut venir d'elles
	ENREGISTREE="$(occ app:list --enabled 2>/dev/null | sed -n 's/^ *- gestionprojets: *//p' | head -n1)"
	MAINTENANCE="$(occ status 2>/dev/null | sed -n 's/^ *- maintenance: *//p' | head -n1)"
	if [ "$ENREGISTREE" = "$VERSION" ] && [ "$MAINTENANCE" = "false" ]; then
		info "« occ upgrade » a signalé une erreur, mais Gestion de projets $VERSION est bien installé et activé,"
		info "et Nextcloud n'est pas en maintenance : l'erreur vient d'une autre app mise à jour en même temps"
		info "(voir son nom juste au-dessus). Pas besoin de revenir à la version d'avant."
	else
		echo "« occ upgrade » a échoué. Pour revenir à la version d'avant :  sudo $0 --retour"
		exit 1
	fi
fi
occ app:enable gestionprojets >/dev/null 2>&1 || true

ok "Gestion de projets $(version_en_place) installé."

