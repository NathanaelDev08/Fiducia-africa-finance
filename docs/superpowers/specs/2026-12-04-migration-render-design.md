# Réparation du déploiement Render de l'ERP — design court

Date : 2026-12-04 (révision 2 — le service existe déjà)
Statut : proposé (en attente de validation)

## Intention

Remettre `https://fiducia-erp.onrender.com` en service, avec la base Supabase
existante (`wifgzyhgtbvnvywdtbck`, schéma `fiducia_erp`), sans perte de données
ni de comptes. L'infrastructure OCI/DuckDNS reste le secours pendant la
bascule.

## État constaté (preuves)

| Constat | Preuve |
|---|---|
| Le service existe déjà | `srv-da0b39mgekts739gpso0`, créé le 2026-08-15, plan `free`, `oregon`, branche `main`, `autoDeploy: yes`, health check `/up` |
| `/up` répond | HTTP 200 en 0,7 s |
| `/login` est cassé | HTTP 500 |
| La base refuse le mot de passe Render | logs Render : `FATAL: password authentication failed for user "postgres"` |
| Le mot de passe Render est faux | 17 caractères côté Render, 18 dans `.env.production` ; test direct : `user=postgres.<ref>` + mot de passe Render → échec, + mot de passe `.env.production` → **OK, 3 utilisateurs** |
| `APP_KEY` est vide côté Render | 0 caractère (le `generateValue: true` du `render.yaml` n'a jamais été appliqué) |
| `APP_URL` pointe ailleurs | `https://fiducia-africa.onrender.com` au lieu de `https://fiducia-erp.onrender.com` |
| Le code déployé est en retard | `origin/main` = `6936bf9` ; le code OCI/local a 22 commits de plus (correctif `/super-admin`, retrait du service worker, `/reparer`) ; le correctif `search_path` de `6936bf9` est déjà présent localement |

## Décision d'architecture

On ne crée rien : on **répare** le service existant par l'API Render, puis on
aligne le code déployé. L'approche Blueprint reste écartée : elle exigerait de
relier le dépôt dans le dashboard et de ressaisir les secrets à la main.

## Changements prévus

### 1. Variables bloquantes (3)

| Variable | Valeur | Raison |
|---|---|---|
| `DB_PASSWORD` | mot de passe de `.env.production` | authentification Supabase |
| `APP_KEY` | `base64:` + 32 octets aléatoires (neuf) | sans clé, Laravel renvoie 500 |
| `APP_URL` | `https://fiducia-erp.onrender.com` | liens, cookies, assets |

Rotation d'`APP_KEY` sans risque : aucun cast `encrypted`, aucun `Crypt::`
dans `app/` et `database/`. Seules les sessions en cours seront invalidées.

### 2. Alignement sur la configuration OCI qui fonctionne (recommandé)

`SESSION_DRIVER=cookie`, `QUEUE_CONNECTION=sync`, `UPLOADS_DISK=public`,
`MAIL_MAILER=log`, `APP_TIMEZONE=UTC`, `APP_LOCALE=fr`,
`LOG_CHANNEL=stderr`, `LOG_LEVEL=info`, `BCRYPT_ROUNDS=12`,
`FILESYSTEM_DISK=local`, `SESSION_SECURE_COOKIE=true`, `SESSION_SAME_SITE=lax`.

Justifications :
- `QUEUE_CONNECTION=database` sans worker Render = tâches silencieusement perdues.
- `UPLOADS_DISK` absent → repli sur `s3` sans identifiants → uploads en erreur.
- `SESSION_DRIVER=file` perd les sessions à chaque redéploiement.

### 3. Code déployé (à valider séparément)

Fusionner `origin/main` (`6936bf9`) avec la branche locale, puis pousser les
22 commits sur `main` pour que Render déploie le code réellement en production
sur OCI. Sans cette étape, Render tourne sur une version antérieure aux
correctifs de cache/PWA et au correctif `/super-admin`.

## Hors périmètre

- Migration de données (Supabase reste la source de vérité).
- Suppression d'OCI/DuckDNS.
- Domaine personnalisé.
- Stockage d'uploads durable sur Render : le plan gratuit n'a pas de disque
  persistant. `UPLOADS_DISK=public` fonctionne mais les fichiers seront perdus
  à chaque redéploiement. Aucun fichier n'existe aujourd'hui (8 Ko, vide), donc
  aucune perte immédiate. Suite possible : Backblaze B2/S3 ou Supabase Storage.

## Vérification de réussite

1. `GET /up` → 200.
2. `GET /login` → 200, assets chargés, pas de page blanche.
3. `POST /login` admin → 302 `/dashboard` → 200.
4. Idem compte testeur.
5. `/super-admin` → 200 en admin.
6. Logs Render : plus d'erreur d'authentification base, aucune erreur fatale PHP.
7. `php artisan about` (ou log de boot) confirme `APP_KEY` non vide et
   `search_path = fiducia_erp`.

## Reste à trancher

- Feu vert pour pousser les 22 commits locaux sur `main`.
- Acceptation du stockage d'uploads non persistant sur le plan gratuit.

## Résultat de l'exécution (2026-12-04)

- `main` fusionné et poussé : `9579a7b` (22 commits, dont `/super-admin`,
  retrait du service worker, `/reparer`), puis `5fcd2a7` (`render.yaml` aligné).
- Variables Render corrigées : `DB_PASSWORD` (18 caractères),
  `APP_URL=https://fiducia-erp.onrender.com`, `APP_KEY` générée par Render mais
  préfixée `base64:` (la valeur brute de 44 caractères était refusée par
  Laravel : `Unsupported cipher or incorrect key length`), plus l'alignement
  OCI (`SESSION_DRIVER=cookie`, `QUEUE_CONNECTION=sync`, `UPLOADS_DISK=public`,
  `APP_TIMEZONE=UTC`, etc.).
- Déploiement `dep-dc987d6q1p3s73cqf7sg` : `live`.
- Vérifications : `/up` 200, `/login` 200, `POST /login` admin → 302
  `/dashboard` → 200, idem testeur, `/super-admin` 200, asset JS 200.
- Performance constatée : tableau de bord ~14 s sur Render contre ~11 s sur OCI
  (même base Supabase eu-west-1). Le ralentissement est applicatif, pas imputable
  à Render ; à traiter séparément (requêtes/rendu).
- Blueprint `fiducia-erp` : `in_sync`, `autoSync` actif. Toute variable gérée
  doit désormais être modifiée dans `render.yaml`.

