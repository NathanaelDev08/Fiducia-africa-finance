#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

for tool in git gpg pg_dump python3; do
    if ! command -v "$tool" >/dev/null 2>&1; then
        printf 'ERREUR : %s est requis pour créer la sauvegarde.\n' "$tool" >&2
        exit 1
    fi
done

repo_root="$(git -C "$(dirname -- "${BASH_SOURCE[0]}")/.." rev-parse --show-toplevel)"
repo_root="$(cd "$repo_root" && pwd -P)"
backup_dir="${HOME:?Le répertoire HOME doit être défini}/fiducia-backups"
mkdir -p "$backup_dir"
chmod 700 "$backup_dir"
backup_dir="$(cd "$backup_dir" && pwd -P)"

case "$backup_dir/" in
    "$repo_root/"*)
        printf 'ERREUR : le dossier de sauvegarde ne doit pas être dans le dépôt Git.\n' >&2
        exit 1
        ;;
esac

temp_dir="$(mktemp -d "$backup_dir/.fiducia-backup.XXXXXXXX")"
cleanup() {
    rm -rf -- "$temp_dir"
}
trap cleanup EXIT

printf 'Colle la chaîne de connexion PostgreSQL Supabase (saisie masquée) : '
IFS= read -r -s database_url
printf '\n'
if [[ -z "$database_url" ]]; then
    printf 'ERREUR : la chaîne de connexion est vide.\n' >&2
    exit 1
fi

printf '%s' "$database_url" | python3 -c '
import os
import sys
from urllib.parse import unquote, urlsplit

destination = sys.argv[1]
try:
    parsed = urlsplit(sys.stdin.read().strip())
    if parsed.scheme not in {"postgres", "postgresql"}:
        raise ValueError("schéma PostgreSQL attendu")

    fields = {
        "host": parsed.hostname or "",
        "port": str(parsed.port or 5432),
        "dbname": unquote(parsed.path.lstrip("/")),
        "user": unquote(parsed.username or ""),
        "password": unquote(parsed.password or ""),
        "sslmode": "require",
        "connect_timeout": "20",
        "application_name": "fiducia-local-backup",
    }
    if not all(fields[key] for key in ("host", "dbname", "user", "password")):
        raise ValueError("hôte, base, utilisateur et mot de passe requis")

    def quote(value):
        slash = chr(92)
        apostrophe = chr(39)
        return apostrophe + value.replace(slash, slash + slash).replace(apostrophe, slash + apostrophe) + apostrophe

    with open(destination, "x", encoding="utf-8") as service_file:
        service_file.write("[fiducia_backup]\n")
        for key, value in fields.items():
            service_file.write(f"{key}={quote(value)}\n")
    os.chmod(destination, 0o600)
except (ValueError, OSError) as error:
    print(f"ERREUR : chaîne de connexion invalide ({error}).", file=sys.stderr)
    raise SystemExit(1)
' "$temp_dir/pg_service.conf"
unset database_url

dump_file="$temp_dir/fiducia.dump"
encrypted_file="$temp_dir/fiducia.dump.gpg"
timestamp="$(date +%Y%m%d-%H%M%S)"
backup_file="$backup_dir/fiducia-db-$timestamp.dump.gpg"

printf 'Création du dump PostgreSQL du schéma fiducia_erp…\n'
PGSERVICEFILE="$temp_dir/pg_service.conf" PGSERVICE=fiducia_backup \
    pg_dump --format=custom --no-owner --no-privileges \
        --schema=fiducia_erp --file="$dump_file"
if [[ ! -s "$dump_file" ]]; then
    printf 'ERREUR : pg_dump n’a pas produit de sauvegarde.\n' >&2
    exit 1
fi

printf 'Chiffrement GPG : choisis une phrase secrète forte et conserve-la séparément.\n'
gpg --symmetric --cipher-algo AES256 --s2k-digest-algo SHA512 \
    --output "$encrypted_file" "$dump_file"
if [[ ! -s "$encrypted_file" ]]; then
    printf 'ERREUR : le chiffrement GPG a échoué.\n' >&2
    exit 1
fi

if [[ -e "$backup_file" ]]; then
    printf 'ERREUR : une sauvegarde portant ce nom existe déjà.\n' >&2
    exit 1
fi
mv -n "$encrypted_file" "$backup_file"
if [[ -e "$encrypted_file" ]]; then
    printf 'ERREUR : impossible de déplacer la sauvegarde chiffrée.\n' >&2
    exit 1
fi
chmod 600 "$backup_file"

printf 'Sauvegarde chiffrée créée : %s\n' "$backup_file"
