#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

if [[ ! -f .env.staging ]]; then
    printf 'ERREUR : créez .env.staging à partir de .env.staging.example.\n' >&2
    exit 1
fi

if ! grep -Eq '^APP_KEY=base64:.+' .env.staging; then
    printf 'ERREUR : définissez APP_KEY dans .env.staging avant de continuer.\n' >&2
    exit 1
fi

compose=(docker compose --env-file .env.staging -f docker-compose.staging.yml)
"${compose[@]}" config --quiet
"${compose[@]}" up --build -d

backup_dir="${HOME:?HOME doit être défini}/.local/share/fiducia-staging-backups"
mkdir -p "$backup_dir"
chmod 700 "$backup_dir"
backup_file="$backup_dir/staging-db-before-migration-$(date +%Y%m%d-%H%M%S).sql"

printf 'Création de la sauvegarde locale avant migration…\n'
if ! "${compose[@]}" exec -T db sh -c 'pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB"' > "$backup_file" || [[ ! -s "$backup_file" ]]; then
    rm -f -- "$backup_file"
    printf 'ERREUR : sauvegarde pré-migration absente ou vide; migrations non lancées.\n' >&2
    exit 1
fi
chmod 600 "$backup_file"

printf 'Exécution des migrations sur la base de staging locale…\n'
"${compose[@]}" exec -T app php artisan migrate --force --no-interaction

migration_status="$("${compose[@]}" exec -T app php artisan migrate:status --no-interaction)"
if grep -qi 'Pending' <<< "$migration_status"; then
    printf '%s\n' "$migration_status" >&2
    printf 'ERREUR : des migrations restent en attente.\n' >&2
    exit 1
fi

if curl --fail --silent --show-error --max-time 10 http://127.0.0.1:8081/up >/dev/null \
    && curl --fail --silent --show-error --max-time 10 http://127.0.0.1:8081/login >/dev/null; then
    printf 'Staging local opérationnelle sur http://127.0.0.1:8081.\n'
else
    "${compose[@]}" exec -T app curl --fail --silent --show-error --max-time 10 http://127.0.0.1:8080/up >/dev/null
    "${compose[@]}" exec -T app curl --fail --silent --show-error --max-time 10 http://127.0.0.1:8080/login >/dev/null
    printf 'Staging local opérationnelle en interne; le port hôte 8081 n est pas publié par cet environnement Docker.\n'
fi
printf 'Staging local opérationnelle. Sauvegarde pré-migration : %s\n' "$backup_file"
