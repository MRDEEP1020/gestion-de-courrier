#!/usr/bin/env bash
# Prépare un VPS Ubuntu 24.04 neuf pour GEC. À lancer UNE fois, en root, depuis le dossier du paquet décompressé :
#   sudo bash deploy/installer-serveur.sh courrier.exemple.com admin@exemple.com
set -euo pipefail

DOMAINE="${1:?Usage : installer-serveur.sh <domaine> <e-mail pour le certificat>}"
COURRIEL="${2:?Usage : installer-serveur.sh <domaine> <e-mail pour le certificat>}"
APP=/var/www/gec
SOURCE="$(cd "$(dirname "$0")/.." && pwd)"
PHPV=8.4

[ "$(id -u)" -eq 0 ] || { echo "À lancer en root (sudo)."; exit 1; }
. /etc/os-release
[ "$VERSION_ID" = "24.04" ] || { echo "Prévu pour Ubuntu 24.04 (trouvé : $PRETTY_NAME)."; exit 1; }
[ ! -f "$APP/.env" ] || { echo "$APP/.env existe déjà : serveur déjà installé. Utilisez deploy/deployer.sh."; exit 1; }

export DEBIAN_FRONTEND=noninteractive
echo "== Paquets système"
apt-get update
apt-get install -y software-properties-common ca-certificates curl gnupg unzip git acl rsync openssl
add-apt-repository -y ppa:ondrej/php
curl -fsSL https://deb.nodesource.com/setup_24.x | bash -
apt-get update
apt-get install -y nginx mysql-server supervisor ufw certbot python3-certbot-nginx nodejs \
    php$PHPV-fpm php$PHPV-cli php$PHPV-mysql php$PHPV-mbstring php$PHPV-xml php$PHPV-curl \
    php$PHPV-zip php$PHPV-gd php$PHPV-bcmath php$PHPV-intl php$PHPV-gmp \
    tesseract-ocr tesseract-ocr-fra tesseract-ocr-eng tesseract-ocr-osd ghostscript qpdf
timedatectl set-timezone Africa/Douala

echo "== Composer"
curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
ATTENDU="$(curl -fsSL https://composer.github.io/installer.sig)"
[ "$(sha384sum /tmp/composer-setup.php | cut -d' ' -f1)" = "$ATTENDU" ] || { echo "Installateur Composer altéré."; exit 1; }
php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
rm /tmp/composer-setup.php

echo "== Réglages PHP"
cat > /etc/php/$PHPV/mods-available/gec.ini <<'INI'
upload_max_filesize = 25M
post_max_size = 30M
memory_limit = 512M
max_execution_time = 120
expose_php = Off
; Code gardé compilé en mémoire, partagée par tous les workers (vérifié au plus une fois par minute ;
; deployer.sh recharge PHP-FPM, ce qui vide cette mémoire, après chaque mise à jour).
opcache.enable = 1
opcache.memory_consumption = 256
opcache.interned_strings_buffer = 32
opcache.max_accelerated_files = 30000
opcache.revalidate_freq = 60
realpath_cache_size = 4096K
realpath_cache_ttl = 600
INI
phpenmod -v $PHPV gec

# Workers PHP selon la mémoire (≈ 60 Mo chacun, la moitié de la RAM au plus, entre 5 et 40) : avec les 5 par défaut,
# quelques clics simultanés suffisaient à faire attendre les autres.
RAM_MO=$(awk '/MemTotal/ {print int($2 / 1024)}' /proc/meminfo)
WORKERS=$(( RAM_MO / 2 / 60 ))
[ "$WORKERS" -ge 5 ] || WORKERS=5
[ "$WORKERS" -le 40 ] || WORKERS=40
RESERVE=$(( WORKERS < 8 ? WORKERS : 8 ))
sed -i -E \
    -e "s/^pm\.max_children = .*/pm.max_children = $WORKERS/" \
    -e "s/^pm\.start_servers = .*/pm.start_servers = 2/" \
    -e "s/^pm\.min_spare_servers = .*/pm.min_spare_servers = 2/" \
    -e "s/^pm\.max_spare_servers = .*/pm.max_spare_servers = $RESERVE/" \
    /etc/php/$PHPV/fpm/pool.d/www.conf

echo "== Compte et dossiers"
id gec >/dev/null 2>&1 || useradd --create-home --shell /bin/bash gec
usermod -aG www-data gec
mkdir -p "$APP" /var/backups/gec/dossiers
chown gec:www-data "$APP"
chown -R www-data:www-data /var/backups/gec/dossiers
# Traversable sans être lisible : l'application écrit dans « dossiers », la base reste réservée à root.
chmod 711 /var/backups/gec

echo "== Documents et compte de copie vers le bureau"
# gec-copie ne peut que LIRE les documents (chiffrés) et les sauvegardes de la base, par clé SSH.
id gec-copie >/dev/null 2>&1 || useradd --create-home --shell /bin/bash gec-copie
mkdir -p /var/lib/gec/documents /var/backups/gec/base /home/gec-copie/.ssh
chmod 755 /var/lib/gec
chown www-data:www-data /var/lib/gec/documents
chmod 750 /var/lib/gec/documents
chmod 700 /var/backups/gec/base /home/gec-copie/.ssh
setfacl -R -m u:www-data:rwX,u:gec:rwX,u:gec-copie:rX /var/lib/gec/documents
setfacl -R -d -m u:www-data:rwX,u:gec:rwX,u:gec-copie:rX /var/lib/gec/documents
setfacl -m u:gec-copie:rX /var/backups/gec/base
touch /home/gec-copie/.ssh/authorized_keys
chmod 600 /home/gec-copie/.ssh/authorized_keys
chown -R gec-copie:gec-copie /home/gec-copie/.ssh

echo "== Base de données"
MDP="$(openssl rand -hex 24)"
mysql <<SQL
CREATE DATABASE IF NOT EXISTS gec CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'gec'@'localhost' IDENTIFIED BY '$MDP';
ALTER USER 'gec'@'localhost' IDENTIFIED BY '$MDP';
GRANT ALL PRIVILEGES ON gec.* TO 'gec'@'localhost';
FLUSH PRIVILEGES;
SQL

echo "== Fichier .env"
sed -e "s/__DOMAINE__/$DOMAINE/g" -e "s/__MOT_DE_PASSE_BASE__/$MDP/g" "$SOURCE/deploy/env.production.exemple" > "$APP/.env"
chown gec:www-data "$APP/.env"
chmod 640 "$APP/.env"

echo "== Serveur web"
cat > /etc/nginx/sites-available/gec <<NGINX
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAINE;
    root $APP/public;
    index index.php;
    charset utf-8;
    server_tokens off;
    client_max_body_size 30M;

    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
    # Lecteur PDF : sans ce type, le navigateur refuse de charger les modules .mjs.
    location ~ \.mjs\$ { types { } default_type application/javascript; try_files \$uri =404; }
    location = /manifest.webmanifest { types { } default_type application/manifest+json; }

    location ~ ^/index\.php(/|\$) {
        fastcgi_pass unix:/run/php/php$PHPV-fpm.sock;
        include snippets/fastcgi-php.conf;
        fastcgi_read_timeout 120;
    }
    # Aucun autre fichier PHP n'est exécutable.
    location ~ \.php\$ { return 404; }
    location ~ /\.(?!well-known) { deny all; }
}
NGINX
ln -sf /etc/nginx/sites-available/gec /etc/nginx/sites-enabled/gec
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx

echo "== File d'attente et planificateur"
cat > /etc/supervisor/conf.d/gec.conf <<CONF
[program:gec-file]
process_name=%(program_name)s_%(process_num)02d
command=php $APP/artisan queue:work --queue=notifications,ocr,indexation,replication,default --sleep=1 --tries=3 --max-time=3600
user=www-data
numprocs=2
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=3600
redirect_stderr=true
stdout_logfile=/var/log/supervisor/gec-file.log
stdout_logfile_maxbytes=10MB
CONF
echo "* * * * * www-data cd $APP && php artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/gec
echo "30 1 * * * root bash $APP/deploy/sauvegarde.sh >> /var/log/gec-sauvegarde.log 2>&1" > /etc/cron.d/gec-sauvegarde
chmod 644 /etc/cron.d/gec /etc/cron.d/gec-sauvegarde

echo "== Pare-feu"
ufw allow OpenSSH
ufw allow 'Nginx Full'
ufw --force enable
systemctl restart php$PHPV-fpm

echo "== Certificat https"
if certbot --nginx -d "$DOMAINE" -m "$COURRIEL" --agree-tos --non-interactive --redirect; then
    echo "Certificat installé."
else
    echo "ATTENTION : certificat non obtenu. Vérifiez que $DOMAINE pointe vers ce serveur, puis relancez :"
    echo "  certbot --nginx -d $DOMAINE -m $COURRIEL --agree-tos --redirect"
fi

cat <<FIN

Serveur prêt. Suite (voir deploy/LISEZMOI.md) :
  1. Compléter $APP/.env (Pusher, e-mail) :  sudo -u gec nano $APP/.env
  2. Premier déploiement :  sudo bash $SOURCE/deploy/deployer.sh
FIN
