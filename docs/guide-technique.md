# Guide technique et passation — Fiducia Africa Finance

**Objet :** conserver les informations nécessaires au développement, à
l'exploitation et à la reprise du projet. Ce document décrit l'état observé du
dépôt; il ne remplace ni les consoles des hébergeurs ni leurs sauvegardes.

> **Sécurité :** ce guide ne contient aucun mot de passe, clé privée, jeton,
> chaîne de connexion ou valeur de `APP_KEY`. Les accès se donnent par invitation
> nominative et les secrets restent dans les gestionnaires de secrets des
> fournisseurs, jamais dans Git, un ticket ou une conversation.

## 1. Application en bref

FIDUCIA AFRICA est une application web de gestion ERP multi-entreprise
(multi-tenant). L'interface est rendue avec Inertia.js et React; Laravel fournit
les routes, règles métier, accès aux données, authentification et opérations
administratives.

- **Dépôt GitHub :** [NathanaelDev08/Fiducia-africa-finance](https://github.com/NathanaelDev08/Fiducia-africa-finance)
- **Branche déployée :** `main` (le service Render redéploie à chaque push)
- **Lien unique à communiquer pour la connexion :**
  [https://fiducia-erp.onrender.com/login](https://fiducia-erp.onrender.com/login).
  Utiliser ce lien comme point d'entrée de l'application.
- **Contrôle de santé HTTP :** `/up`.
- **Point d'entrée HTTP :** `public/index.php`; routes web : `routes/web.php` et
  `routes/auth.php`.

Les utilisateurs doivent recevoir uniquement le lien de connexion ci-dessus.
Cela ne change pas les URLs des pages internes après authentification. La valeur
`APP_URL` reste le domaine racine `https://fiducia-erp.onrender.com` (sans
`/login`), car Laravel l'utilise comme base pour composer les URLs des autres
routes.

Hébergements :
- **Render (canonique)** : service `fiducia-erp`, plan gratuit, région `oregon`,
  base Supabase `wifgzyhgtbvnvywdtbck`, schéma `fiducia_erp`.
- **OCI (secours)** : `https://147-15-142-155.sslip.io/login` fonctionne;
  l'ancien nom `fiducia-erp.duckdns.org` ne résout plus.

Avant toute intervention, vérifier le commit et l'environnement actifs dans
GitHub et la console d'hébergement.

## 2. Technologies et structure

| Couche | Technologies constatées | Source principale |
|---|---|---|
| Serveur | PHP 8.3+, Laravel 13 | `composer.json`, `app/`, `routes/` |
| Interface | Inertia Laravel/React 2, React 18, TypeScript, Vite 6 | `package.json`, `resources/js/` |
| Styles | Tailwind CSS 3, PostCSS | `tailwind.config.js`, `resources/css/` |
| Données | Eloquent; SQLite pour les tests et le développement possible; PostgreSQL pour la production configurée | `config/database.php`, `database/migrations/` |
| Stockage de fichiers | disques Laravel local/public ou S3-compatible | `config/filesystems.php` |
| Conteneur | image PHP-FPM, Nginx et Supervisor; assets compilés à la construction | `Dockerfile`, `docker/` |

`composer.json` déclare PHP `^8.3`; l'image du `Dockerfile` utilise PHP 8.4.
Les mises à jour de runtime doivent respecter les dépendances Composer et être
validées par les tests et le build TypeScript.

### Repères dans le dépôt

| Chemin | Rôle |
|---|---|
| `app/Http/` | Contrôleurs, middleware et requêtes partagés |
| `app/Modules/` | Domaines métier, modèles, services, contrôleurs et providers |
| `resources/js/Pages/` | Pages React/Inertia |
| `resources/js/Components/` | Composants d'interface réutilisables |
| `routes/` | Routes web, authentification et administration |
| `database/migrations/` | Évolution du schéma de base |
| `database/seeders/` et `app/Modules/*/Database/` | Rôles, référentiels et données d'initialisation |
| `tests/Feature/`, `tests/Unit/` | Tests PHPUnit |
| `config/` | Configuration Laravel et adaptateurs de services |
| `docker/`, `deploy/` | Image, démarrage conteneur et scripts de déploiement/maintenance |
| `public/build/` | Assets compilés; produit par le build, non source de l'interface |

## 3. Domaines fonctionnels

Les répertoires de modules présents dans `app/Modules/` sont listés ci-dessous.
Cette liste décrit l'organisation du code, **pas** une certification de complétude
fonctionnelle : consulter routes, contrôleurs, tests et interface avant de
promettre une fonction.

| Domaine | Responsabilités principales représentées par le code |
|---|---|
| Accounting | Plan comptable, journaux, écritures, périodes et états comptables |
| Sales | Clients, facturation, paiements et écritures comptables liées |
| Purchasing | Achats et fournisseurs |
| Inventory | Articles, stocks et mouvements |
| Assets | Immobilisations |
| Treasury | Trésorerie et opérations de banque/caisse |
| Hr | Employés, contrats, référentiels et congés |
| Payroll | Cycles de paie, calculs, bulletins et intégration comptable |
| Tax | Paramètres, déclarations et échéances fiscales |
| Reporting | Balance, bilan, résultat et exports |
| Settings | Paramètres d'entreprise, utilisateurs, rôles et accès aux modules |
| Saas | Entreprises/tenants, plans et abonnements |
| System | Fonctions système, traçabilité et support |
| Core | Enregistrement et infrastructure commune des modules |

Les providers spécifiques sont enregistrés dans `bootstrap/providers.php`.
Plusieurs contrôleurs de page restent regroupés sous `app/Http/Controllers/Inertia/`;
les opérations de domaine sont aussi présentes dans `app/Modules/`.

**Limite connue :** la page `/comptabilite/grand-livre` est accessible, mais son
contenu détaille actuellement l'indisponibilité des mouvements et renvoie vers
les écritures. Ne pas la présenter comme un grand livre détaillé déjà livré.

## 4. Routes, utilisateurs et sécurité applicative

- `/login`, réinitialisation de mot de passe, vérification d'adresse et déconnexion
  sont déclarés dans `routes/auth.php`.
- Les routes ERP principales sont dans `routes/web.php`; la majorité requiert
  `auth`, et certaines requièrent aussi `verified`.
- Les routes `/super-admin/*` sont protégées par `auth` et le middleware
  `super.admin` (`routes/super-admin.php`).
- Le contexte d'entreprise active et les protections transversales sont ajoutés
  par `bootstrap/app.php`: session support, Inertia, changement de mot de passe,
  entreprise active, blocage entreprise, journalisation et OTP de première
  connexion.
- Les alias de middleware incluent notamment `module`, `role`,
  `company.required` et `support.account`.
- Les contrôles d'accès par entreprise et module sont couverts notamment par
  `TenantCompanyContextTest`, `ModuleMiddlewareTest` et
  `CompanyUserManagementAuthorizationTest`.

Les accès super-admin, support et exploitation donnent des privilèges étendus.
Attribuer le minimum requis, utiliser des comptes personnels, activer les
protections MFA proposées par les fournisseurs et révoquer rapidement tout accès
qui n'est plus nécessaire.

## 5. Données et stockage

Les migrations définissent les utilisateurs, entreprises, associations
utilisateur-entreprise, plans/abonnements, permissions, activité, modules et
domaines métier. Les migrations Laravel sont la source de vérité du schéma;
ne pas modifier directement la base de production comme substitut à une migration.

- Le driver par défaut de `config/database.php` est SQLite si
  `DB_CONNECTION` n'est pas défini.
- PostgreSQL utilise `DATABASE_URL` (ou `DB_URL`) et `DB_SCHEMA`; vérifier le
  schéma réellement configuré avant une migration ou une restauration.
- `config/filesystems.php` choisit le disque d'upload via `UPLOADS_DISK`.
  Le disque S3 utilise des identifiants et un endpoint fournis par variables
  d'environnement et garde les objets privés par défaut. En production, les
  avatars et photos employés sont destinés au bucket Supabase privé
  `fiducia-media` (protocole S3, URL signées).
- Le système utilise également des sessions, cache, jobs et mails configurés
  par les variables Laravel (`SESSION_DRIVER`, `CACHE_STORE`,
  `QUEUE_CONNECTION`, `MAIL_MAILER`, etc.).

Ne jamais exécuter des migrations, seeders destructifs ou commandes de réparation
sur production sans approbation, sauvegarde vérifiée et plan de retour arrière.
Les fichiers `dump_*.sql.gz` ou une base SQLite locale ne sont pas une preuve de
sauvegarde restaurable de la production.

## 6. Environnements et déploiement

### Configuration Render déclarée dans le dépôt

`render.yaml` déclare un service Web Docker sur le plan gratuit, région `oregon`,
avec le contrôle `/up`. Il fixe `APP_ENV=production`, `APP_DEBUG=false`,
`APP_TIMEZONE=UTC`, `APP_URL=https://fiducia-erp.onrender.com`, les sessions en
cookie et la file en `sync`. En production, `UPLOADS_DISK` reste actuellement
`public`; le changement local vers `s3` n'est pas encore déployé. La base
PostgreSQL externe est configurée par les variables `DB_*` marquées `sync: false`
dans la console Render, qui ne contient aucune valeur secrète dans le dépôt.

Un Blueprint Render est relié au dépôt (`autoSync` actif) : tout push sur `main`
applique `render.yaml` puis redéploie. Toute variable gérée par le Blueprint doit
donc être modifiée dans le fichier, pas seulement dans le dashboard, sous peine
d'être écrasée au push suivant.

Ne pas ajouter `/login` à `APP_URL` : le lien de connexion communiqué est
`https://fiducia-erp.onrender.com/login`, tandis que `APP_URL` doit rester
`https://fiducia-erp.onrender.com`.

Le plan gratuit met le service en veille après 15 minutes sans trafic (réveil de
30 à 90 s) et n'offre pas de disque persistant : les fichiers déposés sur un
disque local seraient perdus à chaque redéploiement. Le stockage retenu est donc
**Supabase Storage**, bucket privé `fiducia-media` :

- endpoint S3 : `https://wifgzyhgtbvnvywdtbck.storage.supabase.co/storage/v1/s3`
- région : `eu-west-1`, chemin forcé (`AWS_USE_PATH_STYLE_ENDPOINT=true`)
- `FILESYSTEM_DISK=local` reste inchangé ; seul `UPLOADS_DISK=s3` bascule les
  fichiers utilisateurs
- `AWS_ACCESS_KEY_ID` et `AWS_SECRET_ACCESS_KEY` sont saisis uniquement dans le
  dashboard Render (`sync: false`), jamais dans Git ni dans le navigateur
- les objets restent privés et sont servis par URL signée temporaire
  (`X-Amz-Signature`) ; ne pas ajouter `AWS_URL`
- `UPLOADS_DISK` ne passe à `s3` qu'après création du bucket et des clés ; sinon
  les uploads échouent

Rotation des clés S3 : générer une nouvelle paire dans Supabase → Storage →
Settings → S3, remplacer les deux variables dans Render, redéployer, vérifier un
dépôt d'avatar, puis révoquer l'ancienne paire dans Supabase. Les objets déjà
stockés restent lisibles tant que le bucket et le chemin ne changent pas.

### Autre chemin de déploiement présent (Oracle/Docker)

`docker-compose.prod.yml`, `deploy/deploy.sh`, `deploy/backup.sh` et
`deploy/README-ORACLE.md` décrivent un chemin séparé, historique, pour une VM
Oracle, Docker/Caddy et PostgreSQL Supabase; cette documentation mentionne aussi
un volume Docker pour les fichiers.

**Ces deux chemins ne sont pas interchangeables.** Le guide Oracle contient des
valeurs et hypothèses de réseau/base différentes des valeurs Render/Neon/B2.
En particulier, `deploy/backup.sh` sauvegarde une base avec `DB_HOST`,
`DB_USERNAME`, `DB_PASSWORD` et un volume Docker local; ce n'est pas, à lui seul,
une sauvegarde validée de l'installation Render utilisant `DATABASE_URL` et le
stockage externe. Confirmer l'hébergeur réellement actif avant d'utiliser un
script, une procédure de restauration ou de changer des variables.

La stack `docker-compose.staging.yml` fournit maintenant une préproduction
locale isolée. Sa procédure de migration et de vérification est documentée dans
[`release-safety.md`](release-safety.md); elle ne provisionne aucun service
cloud et ne doit pas recevoir de copie de données de production.

### Démarrage d'un conteneur

`docker/entrypoint.sh` prend le port défini par l'hébergeur (8080 par défaut),
prépare le stockage et, en production, lance les migrations, les seeders de rôles
et d'entreprise admin, puis les caches Laravel avant Supervisor. Le démarrage
peut donc modifier la base. Vérifier les logs et la santé `/up` après déploiement.

## 7. Poste développeur

### Prérequis

- Git
- PHP 8.3 ou compatible avec `composer.json`, Composer
- Node.js/npm compatibles avec `package-lock.json`
- SQLite pour le développement local ou PostgreSQL de développement
- Docker seulement si l'on travaille sur la construction ou l'exécution conteneurisée

### Installation locale prudente

```bash
git clone https://github.com/NathanaelDev08/Fiducia-africa-finance.git
cd Fiducia-africa-finance
git switch feat/free-storage-neon-b2
composer install
cp .env.example .env
```

Éditer ensuite `.env` pour une base **locale**, vérifier
`APP_ENV=local`, `APP_DEBUG=true` et les valeurs `DB_CONNECTION`/`DB_DATABASE`,
puis exécuter :

```bash
php artisan key:generate
npm ci
php artisan migrate
npm run build
php artisan serve
```

L'URL de développement est normalement `http://127.0.0.1:8000`. Les seeders
peuvent créer des rôles et données de démonstration; lire
`database/seeders/DatabaseSeeder.php` et ne les lancer que sur une base locale
jetable. Ne copiez pas le `.env` de production sur un poste développeur.

### Vérifications avant livraison

```bash
php artisan test
npm run build
git diff --check
```

Les tests PHPUnit sont configurés pour employer SQLite en mémoire
(`phpunit.xml`). Le build npm exécute d'abord le contrôle TypeScript (`tsc`),
puis Vite. Ajouter des tests ciblés aux changements métier et vérifier au minimum
les flux de contrôle d'accès liés aux données touchées.

## 8. Accès développeur et comptes fournisseurs

Ce tableau est un **registre de procédure**, pas un coffre-fort. Les personnes
responsables et les comptes de facturation doivent être confirmés avec le
propriétaire du projet avant d'accorder des accès.

| Ressource | Procédure d'accès | Niveau conseillé / vérification |
|---|---|---|
| Code GitHub | Demander une invitation nominative au dépôt ou à l'équipe GitHub qui le gère | Droits lecture pour contribuer via PR; droits d'écriture uniquement aux mainteneurs |
| Déploiement Render | Le propriétaire invite le développeur dans l'équipe/service | Limiter aux droits nécessaires; confirmer le service, la branche liée et les journaux |
| Base PostgreSQL (Neon ou fournisseur effectivement actif) | Invitation nominative ou accès de développement séparé | Base/branche de développement isolée; éviter les identifiants de production |
| Stockage objet (B2/S3 compatible) | Créer une clé dédiée au développeur/environnement | Restreindre au bucket et aux opérations nécessaires; ne pas réutiliser la clé prod |
| DNS/domaine | Demander accès au gestionnaire DNS au propriétaire de domaine | Accès DNS limité; ne jamais transmettre le compte principal |
| VM Oracle (si encore utilisée) | Clé SSH nominative et accès via le propriétaire système | Compte individuel non-root, permissions minimales, journaliser et révoquer en fin de mission |
| Courriel, facturation, autres services | Invitation gérée par le propriétaire du service | Éviter les comptes personnels partagés et conserver les propriétaires de facturation identifiés |

Avant le premier accès, confirmer par écrit : responsable de la ressource,
environnement (local/staging/prod), rôle accordé, date d'expiration ou de revue,
procédure d'urgence et procédure de révocation. Lors d'un départ, révoquer les
comptes/tokens, retirer les clés et faire tourner tout secret auquel la personne
a pu accéder.

### Registre des secrets (ne jamais mettre les valeurs ici)

Tenir cette liste dans un coffre sécurisé d'équipe. N'y inscrire que le nom de la
variable, son propriétaire et l'endroit sécurisé où sa valeur est gérée.

| Variable / famille | Usage | Où gérer la valeur |
|---|---|---|
| `APP_KEY` | Chiffrement Laravel; doit rester stable pour les données existantes | Gestionnaire de secrets de l'environnement applicatif |
| `DATABASE_URL`, `DB_SCHEMA` | Connexion et schéma PostgreSQL | Variables privées du service et console du fournisseur DB |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_ENDPOINT`, `AWS_BUCKET`, `AWS_DEFAULT_REGION` | Stockage objet S3-compatible | Variables privées; clé dédiée et bucket restreint |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `ADMIN_RESET_PASSWORD` | Initialisation ou dépannage d'un compte | Fournisseur d'hébergement temporairement; retirer le secret de secours après usage |
| SMTP / `MAIL_*` | Envoi d'emails si un transport externe est activé | Gestionnaire de secrets du fournisseur mail et de l'application |
| Clés SSH, comptes DNS et accès console | Administration infrastructure | Gestionnaire de mots de passe/identités approuvé; jamais le dépôt |

Ne pas copier de valeurs de `.env`, `.env.production`, `.env.caddy`, d'exports
cloud, de logs ou d'une sauvegarde dans ce guide. Le fichier `.gitignore` exclut
les principaux fichiers `.env`; vérifier le statut Git avant chaque commit.

## 9. Sauvegardes et reprise après incident

1. Identifier d'abord le déploiement actif (Render/Neon/B2 ou VM Oracle/Supabase).
2. Le forfait gratuit Supabase n'inclut pas les sauvegardes automatiques. La
   procédure locale chiffrée est décrite dans
   [`backup-supabase-local.md`](backup-supabase-local.md) et fournie par
   `deploy/backup-supabase-local.sh`. Elle n'envoie pas les données à un service
   tiers et ne remplace pas une copie hors site.
3. La sauvegarde de la base ne comprend pas les objets du bucket Supabase
   Storage. Prévoir et vérifier séparément la protection des fichiers utilisateurs.
4. Tester périodiquement une restauration dans un environnement isolé, jamais
   directement en production. Vérifier données, pièces jointes, connexion et
   cohérence inter-modules.
5. Pour Oracle, lire entièrement `deploy/README-ORACLE.md` et confirmer les
   variables/volumes avant `deploy/backup.sh`. Le script exige une clé GPG
   publique de sauvegarde, chiffre les dumps et n'inclut pas `.env.production`;
   la clé privée doit rester hors du serveur.

**État actuel :** aucune sauvegarde automatique gratuite de la base active n'est
confirmée. Le script local doit être exécuté par une personne ayant l'accès
Supabase; aucune sauvegarde ni restauration de production n'a été exécutée par
ce dépôt. Noter ici la dernière restauration testée, son environnement et son
responsable après vérification opérationnelle :

- Environnement sauvegardé : à confirmer
- Fréquence et rétention : à confirmer avec les fournisseurs
- Responsable opérationnel : à désigner
- Dernier test de restauration : à planifier et consigner hors de ce dépôt

## 10. Exploitation et dépannage

- **HTTP 5xx / démarrage :** consulter les journaux du fournisseur et vérifier
  `/up`, les migrations et la disponibilité de la base.
- **Échec base :** valider le fournisseur actif, `DATABASE_URL` ou les paramètres
  `DB_*`, le schéma `DB_SCHEMA`, l'accès réseau et l'état du cluster; ne pas
  copier les valeurs dans un ticket.
- **Images/documents absents :** vérifier `UPLOADS_DISK`, l'endpoint, le bucket,
  les permissions de la clé et que le stockage choisi est persistant.
- **Email non envoyé :** `MAIL_MAILER=log` écrit dans les logs et n'envoie pas de
  mail réel; un transport doit être configuré dans l'environnement.
- **Connexion bloquée :** vérifier l'état utilisateur, l'entreprise active,
  l'email vérifié, le changement de mot de passe initial, OTP et permissions.
- **Après déploiement :** vérifier les logs, `/up`, les assets compilés, une
  connexion avec compte autorisé et un parcours fonctionnel non destructif.

Les journaux et exports peuvent contenir des informations personnelles ou
techniques sensibles. Les partager seulement après masquage et avec les personnes
autorisées.

## 11. Écarts et éléments à confirmer

- Le README précédent était le texte générique du squelette Laravel; ce guide le
  remplace comme point d'entrée de passation.
- `deploy/README-ORACLE.md` référence encore un domaine, une base Supabase et une
  IP qui ne correspondent pas forcément au Render/Neon/B2 configuré récemment.
  Ne pas considérer ses valeurs comme actuelles.
- `deploy/.env.production.example` documente également un chemin Oracle et des
  choix de stockage différents de `render.yaml`.
- Le service réel, sa branche, le fournisseur DB actif, le bucket, la stratégie
  de sauvegarde, les propriétaires de facturation et les personnes ayant accès
  doivent être confirmés dans les consoles par le propriétaire.

Toute modification durable de la topologie doit mettre à jour ensemble ce guide,
les fichiers d'infrastructure concernés et les procédures de sauvegarde/restauration.

## 12. Parcours des contrôles financiers

- **Rapprochement bancaire :** importer un relevé CSV dans Trésorerie, ouvrir
  l'onglet Rapprochement, examiner les écritures suggérées puis confirmer chaque
  correspondance manuellement. Le relevé n'est finalisable qu'une fois toutes
  les lignes rapprochées.
- **Paie :** calculer la période, examiner les contrôles bloquants et alertes
  inhabituelles, puis valider avec le rôle ayant `payroll.validate`. La
  comptabilisation exige une période validée et le droit `payroll.post`; le
  rôle Comptable reçoit ce droit via `RoleSeeder`. Les validations et
  comptabilisations sont inscrites dans l'historique de la période.
- **Échéances :** `routes/console.php` déclenche chaque jour à 07:00 la
  génération des notifications en base pour les échéances déclaratives, les
  factures à régler/encaisser, les contrats et les documents RH. Le planificateur
  Laravel doit être actif.
- **Tableau de bord :** sélectionner les dates « Du » et « Au » pour filtrer les
  indicateurs et l'activité de la période. La trésorerie et les soldes de
  créances/dettes restent des soldes courants.
- **Pièces justificatives :** dans Documents, utiliser « Ajouter » pour une
  facture, un paiement ou une déclaration, puis ouvrir le nom du fichier pour le
  télécharger. Le contrôleur vérifie l'entreprise active et le droit de création
  du module; les téléchargements restent authentifiés. Le disque
  `financial_documents` est privé; en production, il requiert le stockage S3
  privé configuré.
