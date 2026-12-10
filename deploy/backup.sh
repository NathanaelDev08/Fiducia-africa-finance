#!/usr/bin/env bash
# Sauvegarde quotidienne : dump PostgreSQL (Supabase) + volume des fichiers.
# À exécuter SUR LE SERVEUR, depuis la racine du dépôt.
# Cron conseillé (2 h du matin) :
#   0 2 * * * cd /opt/fiducia-erp && ./deploy/backup.sh >> /var/log/fiducia-backup.log 2>&1
set -euo pipefail

APP_DIR="${APP_DIR:-/opt/fiducia-erp}"
BACKUP_DIR="${BACKUP_DIR:-/opt/fiducia-backups}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
STAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP_GPG_RECIPIENT="${BACKUP_GPG_RECIPIENT:-}"

run_privileged() {
    if [[ "$(id -u)" -eq 0 ]]; then
        "$@"
    else
        sudo -A "$@"
    fi
}

cd "$APP_DIR"
[ -f .env.production ] || { echo "ERREUR : .env.production introuvable"; exit 1; }
[ -n "$BACKUP_GPG_RECIPIENT" ] || { echo "ERREUR : BACKUP_GPG_RECIPIENT doit désigner une clé GPG publique de sauvegarde."; exit 1; }
command -v gpg >/dev/null 2>&1 || { echo "ERREUR : gpg est requis pour chiffrer les sauvegardes."; exit 1; }

RAW_ENV="$(mktemp)"
chmod 600 "$RAW_ENV"
WORK_DIR="$(mktemp -d)"
chmod 700 "$WORK_DIR"
trap 'rm -f "$RAW_ENV"; rm -rf -- "$WORK_DIR"' EXIT
python3 deploy/env-to-raw.py .env.production > "$RAW_ENV"

mkdir -p "$WORK_DIR/data"

echo "[$(date -Is)] Dump PostgreSQL (Supabase pooler)"
run_privileged docker run --rm \
    --env-file "$RAW_ENV" \
    -e STAMP="$STAMP" \
    -v "$WORK_DIR/data":/backup \
    postgres:17-alpine \
    sh -c 'PGPASSWORD="$DB_PASSWORD" pg_dump \
        -h "$DB_HOST" -p "${DB_PORT:-5432}" \
        -U "$DB_USERNAME" -d "$DB_DATABASE" \
        --schema="${DB_SCHEMA:-public}" --no-owner --no-privileges \
        -Fc -f "/backup/fiducia-db-$STAMP.dump"'

echo "[$(date -Is)] Archive du volume de fichiers"
run_privileged docker run --rm \
    -v fiducia-erp_app_storage:/data:ro \
    -v "$WORK_DIR/data":/backup \
    alpine \
    tar czf "/backup/fiducia-uploads-$STAMP.tar.gz" -C /data .

for artifact in "$WORK_DIR/data/fiducia-db-$STAMP.dump" "$WORK_DIR/data/fiducia-uploads-$STAMP.tar.gz"; do
    [ -s "$artifact" ] || { echo "ERREUR : sauvegarde incomplète : $artifact"; exit 1; }
    gpg --batch --encrypt --recipient "$BACKUP_GPG_RECIPIENT" --output "$artifact.gpg" "$artifact"
    [ -s "$artifact.gpg" ] || { echo "ERREUR : chiffrement impossible : $artifact"; exit 1; }
done

run_privileged mkdir -p "$BACKUP_DIR"
run_privileged chmod 700 "$BACKUP_DIR"
run_privileged install -m 600 "$WORK_DIR/data/fiducia-db-$STAMP.dump.gpg" "$BACKUP_DIR/"
run_privileged install -m 600 "$WORK_DIR/data/fiducia-uploads-$STAMP.tar.gz.gpg" "$BACKUP_DIR/"

echo "[$(date -Is)] Purge des sauvegardes de plus de $RETENTION_DAYS jours"
run_privileged find "$BACKUP_DIR" -maxdepth 1 -type f -name '*.gpg' -mtime +"$RETENTION_DAYS" -delete

run_privileged ls -lh "$BACKUP_DIR" | tail -10
echo "[$(date -Is)] Sauvegarde terminée"
