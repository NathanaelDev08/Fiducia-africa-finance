#!/usr/bin/env bash
# À exécuter DEPUIS VOTRE MACHINE (pas sur le serveur).
# Construit l'image Docker en local (amd64), la transfère sur l'instance Oracle
# puis relance le déploiement. Évite de compiler sur les 1 Go de RAM du VPS.
#
#   ./deploy/push-image.sh
#   HOST=ubuntu@1.2.3.4 SSH_KEY=~/.ssh/ma-cle ./deploy/push-image.sh
set -euo pipefail

HOST="${HOST:-ubuntu@147.15.142.155}"
SSH_KEY="${SSH_KEY:-$HOME/.ssh/zephyr_key}"
APP_DIR="${APP_DIR:-/opt/fiducia-erp}"
BRANCH="${BRANCH:-feat/free-storage-neon-b2}"
IMAGE="${IMAGE:-fiducia-erp:latest}"

cd "$(dirname "$0")/.."

log() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }

log "Construction de l'image $IMAGE"
docker build -t "$IMAGE" .

log "Transfert de l'image vers $HOST (compression à la volée)"
docker save "$IMAGE" | gzip -1 | ssh -i "$SSH_KEY" "$HOST" 'gunzip | sudo docker load'

log "Mise à jour du code et redémarrage sur le serveur"
ssh -i "$SSH_KEY" "$HOST" "set -e; cd '$APP_DIR'; git fetch origin '$BRANCH'; git reset --hard 'origin/$BRANCH'; ./deploy/deploy.sh"

log "Terminé. Vérifiez : curl -I https://erp.fiducia-africa.com"
