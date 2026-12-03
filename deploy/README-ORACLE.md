# Déploiement sur Oracle Cloud Free Tier

ERP FIDUCIA AFRICA (Laravel 11 + Inertia/React + PostgreSQL Supabase) sur une
instance Oracle Cloud **AMD Micro** (1 Go RAM, Ubuntu 24.04, x86_64).

## Architecture

```
Internet ──443──> Caddy (HTTPS auto) ──8080──> app (nginx + php-fpm)
                                                     │
                                                     └──> Supabase PostgreSQL (pooler IPv4, eu-west-1)
```

- Seuls les ports **80/443** sont exposés ; l'application et la base ne sont pas
  publiées sur l'hôte.
- PostgreSQL reste sur **Supabase** (sauvegardes et haute disponibilité gérées).
  Le host direct `db.<ref>.supabase.co` est **IPv6 uniquement** et n'est pas
  joignable depuis l'instance Oracle : on utilise le **pooler IPv4**.
- Les fichiers utilisateurs sont stockés dans le volume Docker
  `fiducia-erp_app_storage` (sauvegardé par `deploy/backup.sh`).

## 1. DNS

Chez le registrar / Vercel qui gère `fiducia-africa.com`, ajouter :

| Type | Nom | Valeur          | TTL   |
|------|-----|-----------------|-------|
| A    | erp | 147.15.142.155  | 300 s |

Vérification (avant de déployer, Caddy a besoin que le nom résolve) :

```bash
dig +short erp.fiducia-africa.com   # doit renvoyer 147.15.142.155
```

> Réservez l'IP publique dans la console OCI (Instances → IP publique →
> « Reserve »), sinon elle peut changer après un arrêt/démarrage.

## 2. Security List OCI

Console OCI → VCN de l'instance → **Security Lists** → celle du subnet →
**Add Ingress Rules** :

| Source      | Protocole | Port destination | Description        |
|-------------|-----------|------------------|--------------------|
| `0.0.0.0/0` | TCP       | `80`             | HTTP → redirection |
| `0.0.0.0/0` | TCP       | `443`            | HTTPS              |
| `0.0.0.0/0` | UDP       | `443`            | HTTP/3 (optionnel) |

Sans ces règles, le pare-feu Ubuntu peut être correct et le trafic sera quand
même bloqué en amont par OCI.

## 3. Base Supabase (pooler)

Supabase Dashboard → **Project Settings → Database → Connection string** →
onglet **Session pooler** (port **5432**) :

- Host : `aws-1-eu-west-1.pooler.supabase.com` (ou `aws-0-…` selon le projet)
- Utilisateur : `postgres.wifgzyhgtbvnvywdtbck`
- Base : `postgres`
- Mot de passe : celui du projet

Renseignez-les dans `.env.production` (voir étape 4). Utilisez le **session
pooler (5432)**, pas le transaction pooler (6543) : les migrations et les
`SET search_path` de Laravel ont besoin d'une session stable.

## 4. Configuration des secrets

Sur votre machine, à la racine du dépôt :

```bash
cp deploy/.env.production.example .env.production
# Éditez .env.production : APP_KEY (réutilisez la clé existante si la base a
# déjà des données), DB_PASSWORD, ADMIN_EMAIL, ADMIN_PASSWORD.
# Générer une nouvelle clé si nécessaire :
php artisan key:generate --show
```

`.env.production` est ignoré par Git. Transférez-le sur le serveur :

```bash
scp -i ~/.ssh/zephyr_key .env.production ubuntu@147.15.142.155:/opt/fiducia-erp/.env.production
```

## 5. Premier déploiement

Deux méthodes. La première est recommandée : elle évite de compiler sur 1 Go
de RAM.

### A. Depuis votre machine (recommandée)

```bash
# Clone initial sur le serveur (une seule fois)
ssh -i ~/.ssh/zephyr_key ubuntu@147.15.142.155 \
  'sudo mkdir -p /opt/fiducia-erp && sudo chown ubuntu:ubuntu /opt/fiducia-erp &&
   git clone --branch feat/free-storage-neon-b2 \
     https://github.com/NathanaelDev08/Fiducia-africa-finance.git /opt/fiducia-erp'

# Copie du .env.production (étape 4) puis :
scp -i ~/.ssh/zephyr_key .env.production ubuntu@147.15.142.155:/opt/fiducia-erp/.env.production

# Build local + transfert + démarrage
./deploy/push-image.sh
```

`push-image.sh` fait : `docker build` → `docker save | ssh docker load` →
`deploy/deploy.sh` distant. Le script distant installe Docker, crée un swap de
4 Go, ouvre 80/443 et démarre la stack.

### B. Directement sur le serveur

```bash
cd /opt/fiducia-erp
./deploy/deploy.sh --build   # compilation sur le VPS : 20-40 min avec le swap
```

## 6. Vérifications

```bash
# Sur le serveur
sudo docker compose -f docker-compose.prod.yml ps
sudo docker compose -f docker-compose.prod.yml logs -f app
sudo docker compose -f docker-compose.prod.yml exec app php artisan about

# Depuis votre machine
curl -I https://erp.fiducia-africa.com          # 200/302
curl -s https://erp.fiducia-africa.com/up       # page de santé Laravel
```

Le premier certificat Let's Encrypt est émis au démarrage de Caddy. Comptez
1 à 2 minutes après la propagation DNS. En cas d'échec, consultez
`sudo docker compose -f docker-compose.prod.yml logs caddy`.

## 7. Mises à jour

```bash
# 1. Poussez votre code sur la branche déployée
git push origin feat/free-storage-neon-b2

# 2. Depuis votre machine : rebuild + transfert + redéploiement
./deploy/push-image.sh
```

Les migrations sont exécutées automatiquement au démarrage du conteneur
(`docker/entrypoint.sh`). Sauvegardez la base avant toute migration sensible :

```bash
cd /opt/fiducia-erp && ./deploy/backup.sh
```

## 8. Sauvegardes

```bash
cd /opt/fiducia-erp
chmod +x deploy/backup.sh
./deploy/backup.sh
```

Puis dans `crontab -e` (utilisateur `ubuntu`) :

```cron
0 2 * * * cd /opt/fiducia-erp && ./deploy/backup.sh >> /var/log/fiducia-backup.log 2>&1
```

Les dumps vont dans `/opt/fiducia-backups` (base + fichiers + `.env`, 14 jours
de rétention). Testez une restauration au moins une fois :

```bash
# Restauration du dump dans une base de test (jamais en production directement)
sudo docker run --rm -i --env-file .env.production postgres:17-alpine \
  sh -c 'PGPASSWORD="$DB_PASSWORD" pg_restore -h "$DB_HOST" -U "$DB_USERNAME" \
         -d "$DB_DATABASE" --schema=public --no-owner --clean --if-exists' \
  < /opt/fiducia-backups/fiducia-db-XXXX.dump
```

## 9. Exploitation

```bash
cd /opt/fiducia-erp
sudo docker compose -f docker-compose.prod.yml ps
sudo docker compose -f docker-compose.prod.yml logs -f app caddy
sudo docker compose -f docker-compose.prod.yml restart app
sudo docker compose -f docker-compose.prod.yml exec app php artisan tinker
sudo docker compose -f docker-compose.prod.yml exec app php artisan cache:clear
```

Créer / réinitialiser un compte admin :

```bash
sudo docker compose -f docker-compose.prod.yml exec app \
  php artisan admin:ensure-password admin@fiducia-africa.com 'MotDePasseSolide123!'
```

## 10. Dépannage

| Symptôme | Piste |
|---|---|
| `502 Bad Gateway` | `docker compose ps` : le conteneur `app` est-il `healthy` ? Logs `app`. |
| Certificat non émis | DNS pas encore propagé ou port 80 bloqué par la Security List OCI. |
| `SQLSTATE[08006]` / timeout | Vérifier le pooler (5432), le mot de passe et que le projet Supabase n'est pas en pause. |
| `Killed` / lenteurs | `dmesg \| grep -i oom`, `free -h`, `swapon --show`. Réduire `pm.max_children` dans `docker/php-fpm-tuning.conf`. |
| Port 80 déjà pris | `sudo ss -tlnp \| grep :80`. CrowdSec écoute sur 8080/6060, pas 80. |
| `permission denied` Docker | `sudo usermod -aG docker ubuntu` puis se reconnecter (le script utilise `sudo`). |

## 11. Sécurité

- `.env.production` en `chmod 600`, jamais commité.
- `APP_DEBUG=false`, `APP_ENV=production`, cookies `Secure`.
- UFW : seuls 22, 80, 443 sont nécessaires. Cowrie/CrowdSec déjà présents sur
  l'instance ; ils consomment ~500 Mo, d'où le swap et les limites mémoire.
- L'**AMD Micro (1 Go)** suffit pour un usage modéré. Pour une équipe plus
  large, migrez vers une instance **Ampere A1 (4 vCPU / 24 Go, gratuite)** :
  reconstruisez l'image avec `docker buildx build --platform linux/arm64`.
- Changez le mot de passe admin après la première connexion et faites tourner
  le mot de passe de la base Supabase périodiquement.
