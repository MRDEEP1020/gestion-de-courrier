#!/usr/bin/env bash
# Installe ou met à jour GEC à partir d'un paquet décompressé. En root :
#   sudo bash deploy/deployer.sh
# Le .env et le dossier storage du serveur ne sont jamais écrasés.
set -euo pipefail

APP=/var/www/gec
SOURCE="$(cd "$(dirname "$0")/.." && pwd)"
PHPV=8.4

[ "$(id -u)" -eq 0 ] || { echo "À lancer en root (sudo)."; exit 1; }
[ -f "$APP/.env" ] || { echo "$APP/.env absent : lancez d'abord deploy/installer-serveur.sh."; exit 1; }
[ "$SOURCE" != "$APP" ] || { echo "Lancez ce script depuis le paquet décompressé, pas depuis $APP."; exit 1; }

enGec() { sudo -u gec -H bash -c "cd '$APP' && umask 002 && $*"; }
reglage() { grep -E "^$1=" "$APP/.env" | head -1 | cut -d= -f2- | tr -d "\"'"; }

[ "$(reglage STOCKAGE_PILOTE)" != "local" ] || [ -d "$(reglage STOCKAGE_RACINE)" ] \
    || { echo "Dossier des documents introuvable (STOCKAGE_RACINE) : voir deploy/installer-serveur.sh."; exit 1; }

PREMIERE=non
[ -d "$APP/vendor" ] || PREMIERE=oui
if [ "$PREMIERE" = non ]; then
    echo "== Sauvegarde de la base avant mise à jour"
    bash "$APP/deploy/sauvegarde.sh"
    enGec "php artisan down --retry=30" || true
    # Remet le site en ligne même si la mise à jour échoue.
    trap 'enGec "php artisan up" || true' EXIT
fi

echo "== Copie des fichiers"
rsync -a --delete \
    --exclude='/.env' --exclude='/storage/' --exclude='/vendor/' --exclude='/node_modules/' \
    --exclude='/public/build/' --exclude='/bootstrap/cache/*.php' \
    "$SOURCE/" "$APP/"
mkdir -p "$APP"/storage/app/private "$APP"/storage/app/public "$APP"/storage/fonts "$APP"/storage/logs \
    "$APP"/storage/framework/{cache/data,sessions,views} "$APP"/bootstrap/cache
chown -R gec:www-data "$APP"
chmod 640 "$APP/.env"
# L'application (www-data) et les commandes (gec) écrivent toutes deux dans ces dossiers.
setfacl -R -m u:www-data:rwX,u:gec:rwX "$APP/storage" "$APP/bootstrap/cache"
setfacl -R -d -m u:www-data:rwX,u:gec:rwX "$APP/storage" "$APP/bootstrap/cache"

echo "== Dépendances et interface"
enGec "composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction"
enGec "npm ci --no-audit --no-fund"
enGec "npm run build"

echo "== Clés (créées seulement si absentes)"
[ -n "$(reglage APP_KEY)" ] || enGec "php artisan key:generate --force"
if [ -z "$(reglage GEC_FICHIERS_CLE)" ]; then
    enGec "php artisan gec:cle-fichiers"
fi
[ -n "$(reglage VAPID_PUBLIC_KEY)" ] || enGec "php artisan webpush:vapid --force"

echo "== Base de données"
enGec "php artisan config:clear"
enGec "php artisan migrate --force"
# Base sans aucun compte : installation neuve (ou premier déploiement interrompu puis relancé).
if [ "$(mysql -N -e 'SELECT COUNT(*) FROM gec.users')" = "0" ]; then
    # Jamais « db:seed » sans --class sur le serveur.
    for s in ProfilSeeder PrivilegeSeeder ServiceSeeder ParametreSeeder; do
        enGec "php artisan db:seed --class=$s --force"
    done
fi

echo "== Mise en service"
enGec "php artisan optimize"
systemctl reload php$PHPV-fpm
# Recharge tout de suite le code en mémoire (vidée par le rechargement) : la première visite reste rapide.
enGec "php artisan gec:prechauffer --sans-vues" || echo "Préchauffage non fait : le site reste utilisable, juste plus lent à la première visite."
supervisorctl reread
supervisorctl update
enGec "php artisan queue:restart"
trap - EXIT
enGec "php artisan up"

echo
echo "GEC est déployé : $(reglage APP_URL)"
if [ "$(mysql -N -e 'SELECT COUNT(*) FROM gec.users')" = "0" ]; then
    echo "Créez le premier administrateur :  cd $APP && sudo -u gec php artisan gec:premier-admin"
    echo "Copiez EN LIEU SÛR, hors du serveur, les lignes APP_KEY et GEC_FICHIERS_CLE de $APP/.env."
fi
