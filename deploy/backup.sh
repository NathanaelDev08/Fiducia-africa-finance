#!/usr/bin/env bash
# Sauvegarde quotidienne : dump PostgreSQL (Supabase) + volume des fichiers.
# À exécuter SUR LE SERVEUR, depuis la racine du dépôt.
# Cron conseillé (2 h du matin) :
#   0 2 * * * cd /opt/fiducia-erp && ./deploy/backup.sh >> /var/log/fiducia-backup.log 2>&1
set -euo pipefail

APP_DIR="${APP_DIR:-/opt/fiducia-erp}"
BACKUP_DIR="${BACKUP_DIR:-/opt/fiducia-backups}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
STAMP="$(date +%Y%m%d-%H%M)"
SUDO="sudo"

cd "$APP_DIR"
[ -f .env.production ] || { echo "ERREUR : .env.production introuvable"; exit 1; }

# `docker run --env-file` ne retire pas les guillemets : on génère une copie brute.
RAW_ENV="$(mktemp)"
chmod 600 "$RAW_ENV"
python3 deploy/env-to-raw.py .env.production > "$RAW_ENV"
trap 'rm -f "$RAW_ENV"' EXIT

$SUDO mkdir -p "$BACKUP_DIR"
$SUDO chmod 700 "$BACKUP_DIR"

echo "[$(date -Is)] Dump PostgreSQL (Supabase pooler)"
$SUDO docker run --rm \
    --env-file "$RAW_ENV" \
    -e STAMP="$STAMP" \
    -v "$BACKUP_DIR":/backup \
    postgres:17-alpine \
    sh -c 'PGPASSWORD="$DB_PASSWORD" pg_dump \
        -h "$DB_HOST" -p "${DB_PORT:-5432}" \
        -U "$DB_USERNAME" -d "$DB_DATABASE" \
        --schema="${DB_SCHEMA:-public}" --no-owner --no-privileges \
        -Fc -f "/backup/fiducia-db-$STAMP.dump"'

echo "[$(date -Is)] Archive du volume de fichiers"
$SUDO docker run --rm \
    -v fiducia-erp_app_storage:/data:ro \
    -v "$BACKUP_DIR":/backup \
    alpine \
    tar czf "/backup/fiducia-uploads-$STAMP.tar.gz" -C /data .

echo "[$(date -Is)] Copie de la configuration"
$SUDO cp .env.production "$BACKUP_DIR/env-$STAMP"
$SUDO chmod 600 "$BACKUP_DIR/env-$STAMP"

echo "[$(date -Is)] Purge des sauvegardes de plus de $RETENTION_DAYS jours"
$SUDO find "$BACKUP_DIR" -maxdepth 1 -type f -mtime +"$RETENTION_DAYS" -delete

$SUDO ls -lh "$BACKUP_DIR" | tail -10
echo "[$(date -Is)] Sauvegarde terminée"
