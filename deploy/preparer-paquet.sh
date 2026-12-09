#!/usr/bin/env bash
# À lancer sur le poste de développement (Git Bash) : fabrique le paquet à envoyer sur le VPS.
#   bash deploy/preparer-paquet.sh
# N'embarque ni .env, ni documents, ni journaux, ni tests, ni outils locaux.
set -euo pipefail

cd "$(dirname "$0")/.."
SORTIE="${1:-$HOME/Documents/gec-paquets}"
mkdir -p "$SORTIE"
PAQUET="$SORTIE/gec-$(date +%F-%H%M).tar.gz"

[ -f public/ocr/lang/fra.traineddata ] || { echo "public/ocr est incomplet : lecture des scans impossible."; exit 1; }

# Fins de ligne Linux : un seul retour chariot de Windows suffit à faire échouer les scripts sur le serveur.
sed -i 's/\r$//' deploy/*.exemple deploy/*.md deploy/installer-serveur.sh deploy/deployer.sh deploy/sauvegarde.sh

# Liste blanche : rien d'autre que ce dont le serveur a besoin.
tar -czf "$PAQUET" \
    --exclude='bootstrap/cache/*.php' --exclude='database/*.sqlite*' --exclude='public/build' \
    --exclude='public/hot' --exclude='public/storage' \
    app bootstrap config database lang public resources routes deploy \
    artisan composer.json composer.lock package.json package-lock.json vite.config.js

if tar -tzf "$PAQUET" | grep -E '(^|/)\.env($|\.)|\.sqlite|\.pem$|\.key$'; then
    rm -f "$PAQUET"
    echo "Fichier sensible détecté : paquet supprimé."
    exit 1
fi

echo "Paquet prêt : $PAQUET ($(du -h "$PAQUET" | cut -f1), $(tar -tzf "$PAQUET" | wc -l) entrées)"
