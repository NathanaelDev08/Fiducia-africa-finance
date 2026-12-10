#!/usr/bin/env bash
# Déploiement / mise à jour de l'ERP sur l'instance Oracle Cloud.
# À exécuter SUR LE SERVEUR, depuis la racine du dépôt :
#   ./deploy/deploy.sh            # démarre avec l'image déjà présente
#   ./deploy/deploy.sh --build    # reconstruit l'image sur le serveur (long)
#
# Le script est idempotent : swap, Docker, pare-feu et dépôt ne sont créés
# qu'une seule fois.
set -euo pipefail

REPO_URL="${REPO_URL:-https://github.com/NathanaelDev08/Fiducia-africa-finance.git}"
BRANCH="${BRANCH:-main}"
APP_DIR="${APP_DIR:-/opt/fiducia-erp}"
SWAP_GB="${SWAP_GB:-4}"
IMAGE="${IMAGE:-fiducia-erp:latest}"
BUILD=0
[ "${1:-}" = "--build" ] && BUILD=1

log()  { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
warn() { printf '\033[1;33m    %s\033[0m\n' "$*"; }
die()  { printf '\033[1;31mERREUR : %s\033[0m\n' "$*" >&2; exit 1; }

if [ "$(id -u)" -eq 0 ]; then
    SUDO=""
else
    SUDO="sudo"
    $SUDO -A true 2>/dev/null || die "Cette opération nécessite une confirmation sudo."
fi

# ---------------------------------------------------------------------------
# 1. Swap (indispensable avec 1 Go de RAM pour compiler / faire tourner PHP)
# ---------------------------------------------------------------------------
if ! swapon --show | grep -q .; then
    log "Création d'un swap de ${SWAP_GB} Go"
    if ! $SUDO fallocate -l "${SWAP_GB}G" /swapfile 2>/dev/null; then
        $SUDO dd if=/dev/zero of=/swapfile bs=1M count=$((SWAP_GB * 1024)) status=none
    fi
    $SUDO chmod 600 /swapfile
    $SUDO mkswap /swapfile >/dev/null
    $SUDO swapon /swapfile
    grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' | $SUDO tee -a /etc/fstab >/dev/null
else
    log "Swap déjà actif : $(swapon --show=NAME,SIZE --noheadings | tr '\n' ' ')"
fi
echo 'vm.swappiness=10' | $SUDO tee /etc/sysctl.d/99-fiducia.conf >/dev/null
$SUDO sysctl --system >/dev/null

# ---------------------------------------------------------------------------
# 2. Docker
# ---------------------------------------------------------------------------
if ! command -v docker >/dev/null 2>&1; then
    log "Installation de Docker"
    curl -fsSL https://get.docker.com | $SUDO sh
fi
$SUDO systemctl enable --now docker >/dev/null
DOCKER="$SUDO docker"
$DOCKER info >/dev/null 2>&1 || die "Le démon Docker ne répond pas."

# ---------------------------------------------------------------------------
# 3. Pare-feu : 80/443 (ufw + règles Oracle legacy)
# ---------------------------------------------------------------------------
log "Ouverture des ports 80 et 443"
$SUDO ufw allow 80/tcp  >/dev/null 2>&1 || true
$SUDO ufw allow 443/tcp >/dev/null 2>&1 || true
$SUDO ufw allow 443/udp >/dev/null 2>&1 || true
if $SUDO iptables -C INPUT -j REJECT --reject-with icmp-host-prohibited 2>/dev/null; then
    # Les images Ubuntu d'Oracle placent un REJECT avant les chaînes ufw :
    # on insère les ACCEPT en tête, puis on persiste.
    for port in 80 443; do
        $SUDO iptables -C INPUT -p tcp --dport "$port" -j ACCEPT 2>/dev/null \
            || $SUDO iptables -I INPUT 1 -p tcp --dport "$port" -j ACCEPT
    done
    $SUDO netfilter-persistent save >/dev/null 2>&1 || warn "netfilter-persistent absent : règles non persistées."
fi
warn "Pensez à autoriser l'ingress TCP 80/443 dans la Security List OCI (console)."

# ---------------------------------------------------------------------------
# 4. Code source
# ---------------------------------------------------------------------------
log "Synchronisation du code ($BRANCH) dans $APP_DIR"
if [ ! -d "$APP_DIR/.git" ]; then
    $SUDO mkdir -p "$APP_DIR"
    $SUDO chown -R "$(id -u):$(id -g)" "$APP_DIR"
    git clone --branch "$BRANCH" "$REPO_URL" "$APP_DIR"
else
    [ -z "$(git -C "$APP_DIR" status --porcelain)" ] \
        || die "Le dépôt sur le serveur contient des changements locaux. Sauvegardez-les et nettoyez le dépôt avant mise à jour."
    git -C "$APP_DIR" fetch origin "$BRANCH"
    git -C "$APP_DIR" merge --ff-only "origin/$BRANCH" \
        || die "Mise à jour impossible sans fusion. Aucun changement local n'a été écrasé."
fi

cd "$APP_DIR"

if [ ! -f .env.production ]; then
    cp deploy/.env.production.example .env.production
    chmod 600 .env.production
    die ".env.production créé depuis l'exemple. Remplissez APP_KEY, DB_PASSWORD, ADMIN_*, puis relancez ./deploy/deploy.sh"
fi

# Protection d'accès HTTP Basic Auth : les identifiants restent hors du dépôt.
if [ ! -f .env.caddy ]; then
    log "Création de la protection d'accès (Basic Auth)"
    AUTH_USER="${ERP_AUTH_USER:-fiducia}"
    AUTH_PASS="$(openssl rand -hex 12)"
    AUTH_HASH="$($DOCKER run --rm caddy:2-alpine caddy hash-password --plaintext "$AUTH_PASS")"
    # Docker Compose interprète les "$" des fichiers env : on les double pour
    # que le hash bcrypt arrive intact dans le conteneur.
    AUTH_HASH_ESCAPED="$(printf '%s' "$AUTH_HASH" | sed 's/\$/$$/g')"
    {
        printf 'ERP_AUTH_USER=%s\n' "$AUTH_USER"
        printf 'ERP_AUTH_HASH=%s\n' "$AUTH_HASH_ESCAPED"
    } > .env.caddy
    chmod 600 .env.caddy
    cat <<EOF

    Accès protégé par mot de passe :
      utilisateur : $AUTH_USER
      mot de passe : $AUTH_PASS
    Notez ces identifiants : ils sont aussi enregistrés dans .env.caddy.
EOF
fi

# ---------------------------------------------------------------------------
# 5. Image applicative
# ---------------------------------------------------------------------------
if [ "$BUILD" -eq 1 ] || ! $DOCKER image inspect "$IMAGE" >/dev/null 2>&1; then
    log "Construction de l'image $IMAGE (peut durer 20-40 min sur 1 Go RAM)"
    $DOCKER build -t "$IMAGE" .
else
    log "Image $IMAGE déjà présente (utilisez --build pour la reconstruire)"
fi

# ---------------------------------------------------------------------------
# 6. Démarrage
# ---------------------------------------------------------------------------
log "Sauvegarde chiffrée avant toute migration"
./deploy/backup.sh

log "Démarrage des conteneurs"
$DOCKER compose -f docker-compose.prod.yml up -d --remove-orphans

log "Attente de la santé de l'application (migrations Supabase incluses)"
for _ in $(seq 1 60); do
    if $DOCKER compose -f docker-compose.prod.yml exec -T app curl -fsS http://127.0.0.1:8080/up >/dev/null 2>&1; then
        log "Application saine."
        break
    fi
    sleep 5
done

if ! $DOCKER compose -f docker-compose.prod.yml exec -T app curl -fsS http://127.0.0.1:8080/up >/dev/null 2>&1; then
    warn "L'application ne répond pas encore. Derniers logs :"
    $DOCKER compose -f docker-compose.prod.yml logs --tail=80 app || true
    die "Vérifiez DATABASE_URL / DB_HOST dans .env.production et l'onglet Réseau Supabase."
fi

log "Vérification de l'état des migrations"
migration_status="$($DOCKER compose -f docker-compose.prod.yml exec -T app php artisan migrate:status --no-interaction)" \
    || die "Impossible de vérifier l'état des migrations."
if printf '%s\n' "$migration_status" | grep -qi 'Pending'; then
    printf '%s\n' "$migration_status" >&2
    die "Des migrations restent en attente après le démarrage."
fi

$DOCKER compose -f docker-compose.prod.yml exec -T app curl -fsS http://127.0.0.1:8080/login >/dev/null \
    || die "La page de connexion ne répond pas après le déploiement."

$DOCKER compose -f docker-compose.prod.yml ps

cat <<EOF

Déploiement terminé.
  - Application : https://erp.fiducia-africa.com
  - Logs        : sudo docker compose -f docker-compose.prod.yml logs -f app
  - Console     : sudo docker compose -f docker-compose.prod.yml exec app php artisan tinker

Rappels :
  1. L'enregistrement DNS A erp.fiducia-africa.com doit pointer vers cette IP.
  2. La Security List OCI doit autoriser l'ingress TCP 80 et 443.
  3. Configurez la sauvegarde : ./deploy/backup.sh + cron (voir deploy/README-ORACLE.md).
EOF
