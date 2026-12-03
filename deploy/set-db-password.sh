#!/usr/bin/env bash
# Met à jour DB_PASSWORD dans .env.production sans afficher le secret.
# À exécuter depuis la racine du dépôt : ./deploy/set-db-password.sh
set -euo pipefail

cd "$(dirname "$0")/.."
[ -f .env.production ] || { echo "ERREUR : .env.production introuvable."; exit 1; }

printf 'Mot de passe PostgreSQL Supabase (saisie masquée) : '
IFS= read -rsp '' PW
echo

if [ -z "$PW" ]; then
    echo "ERREUR : mot de passe vide." >&2
    exit 1
fi

# Échappement pour un fichier env lu par Docker Compose : \ " et $ (-> $$).
PW="$PW" php -r '
$pw = getenv("PW");
$f = ".env.production";
$content = file_get_contents($f);
$escaped = str_replace(["\\", "\"", "$"], ["\\\\", "\\\"", "$$"], $pw);
$line = "DB_PASSWORD=\"" . $escaped . "\"";
if (preg_match("/^DB_PASSWORD=.*$/m", $content)) {
    $content = preg_replace("/^DB_PASSWORD=.*$/m", $line, $content, 1);
} else {
    $content = rtrim($content) . "\n" . $line . "\n";
}
file_put_contents($f, $content);
chmod($f, 0600);
echo "DB_PASSWORD mis à jour dans .env.production (", strlen($pw), " caractères).\n";
'

echo "Test de connexion au pooler Supabase..."
# `docker run --env-file` ne retire pas les guillemets : on génère une copie
# temporaire non quotée pour le test, puis on la supprime.
TMP_ENV="$(mktemp)"
chmod 600 "$TMP_ENV"
python3 deploy/env-to-raw.py .env.production > "$TMP_ENV"

if OUT="$(docker run --rm --env-file "$TMP_ENV" postgres:16-alpine sh -c '
  PGPASSWORD="$DB_PASSWORD" psql \
    -h "${DB_HOST:-aws-1-eu-west-1.pooler.supabase.com}" \
    -p "${DB_PORT:-5432}" -U "$DB_USERNAME" -d "$DB_DATABASE" \
    -tAc "select 1" 2>&1
')"; then
    echo "Connexion OK."
else
    echo "Connexion ÉCHOUÉE. Réponse du serveur :"
    printf '%s\n' "$OUT" | tail -4
    echo
    echo "Le mot de passe doit être celui de la BASE (Settings → Database),"
    echo "pas une clé API. S'il est inconnu, cliquez sur « Reset database password »"
    echo "dans Supabase, puis relancez ce script (attendez ~1 min après le reset)."
fi
rm -f "$TMP_ENV"
