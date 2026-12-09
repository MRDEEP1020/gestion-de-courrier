#!/usr/bin/env bash
# Sauvegarde nocturne de la base (lancée par /etc/cron.d/gec-sauvegarde). Garde 14 jours sur le serveur.
# Copie hors du serveur : faite par le PC du bureau (deploy/copie-bureau.ps1). En plus, facultatif : « rclone config »
# puis la destination dans /etc/gec-sauvegarde.conf, par exemple :  DESTINATION=secours:gec-base
set -euo pipefail

DOSSIER=/var/backups/gec/base
mkdir -p "$DOSSIER"
chmod 700 "$DOSSIER"
# Le chmod retire les droits du compte de copie : on les rend aussitôt.
id gec-copie >/dev/null 2>&1 && setfacl -m u:gec-copie:rX "$DOSSIER"
FICHIER="$DOSSIER/gec-$(date +%F-%H%M).sql.gz"

umask 077
mysqldump --single-transaction --routines --triggers --no-tablespaces gec | gzip > "$FICHIER.partiel"
mv "$FICHIER.partiel" "$FICHIER"
# Lisible par le compte qui la rapatrie au bureau.
id gec-copie >/dev/null 2>&1 && setfacl -m u:gec-copie:r "$FICHIER"
find "$DOSSIER" -name 'gec-*.sql.gz' -mtime +14 -delete
echo "$(date '+%F %T') base sauvegardée : $FICHIER ($(du -h "$FICHIER" | cut -f1))"

DESTINATION=""
[ -f /etc/gec-sauvegarde.conf ] && . /etc/gec-sauvegarde.conf
if [ -n "$DESTINATION" ]; then
    rclone copy "$FICHIER" "$DESTINATION"
    echo "$(date '+%F %T') copie envoyée vers $DESTINATION"
else
    echo "$(date '+%F %T') en attente de la copie par le PC du bureau (deploy/copie-bureau.ps1)."
fi
