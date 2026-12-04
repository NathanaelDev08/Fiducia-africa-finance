# Boucle de test et retours utilisateurs — design court (2026-12-04)

## Intention

Permettre à un petit groupe de personnes de tester FIDUCIA AFRIC sur Render et
de renvoyer des critiques exploitables, avec Render comme unique hébergeur du
site et Supabase comme unique base de données.

## Pourquoi

Le service Render est le point d'entrée canonique, mais son plan gratuit met
l'application en veille après 15 minutes sans trafic (réveil de 30 à 90 s) et
n'offre pas de stockage persistant. Par ailleurs, il n'existe aujourd'hui aucun
canal structuré pour collecter les retours : un testeur qui rencontre un
problème n'a nulle part où le signaler, et le propriétaire n'a pas de liste
exploitable pour prioriser les adaptations.

## Objectifs

- Créer des comptes de test dédiés, clairement identifiés, et un guide court
  de prise en main avec quelques scénarios à essayer.
- Offrir dans l'application un moyen simple de décrire un problème ou une
  suggestion, avec le module concerné et une note.
- Permettre au propriétaire de lire, trier et archiver les retours.
- Maintenir Render éveillé avec un moniteur externe gratuit, sans serveur à
  administrer.
- Rendre les images persistantes avec Supabase Storage, accessible par le
  protocole S3 et protégé par des URL signées.
- Arrêter les conteneurs du VPS OCI et conserver l'instance arrêtée, sans
  détruire ses volumes.

## Non-objectifs et anti-objectifs

- Aucune migration de la base Supabase vers le VPS.
- Aucun service de stockage sur le VPS : Supabase Storage est la seule cible
  des fichiers utilisateurs.
- Aucune capture d'écran jointe aux avis dans cette version : le stockage
  persistant couvre les avatars et les photos employés, pas encore les
  pièces jointes du formulaire de retour.
- Aucun e-mail de notification, aucun domaine personnalisé.
- Aucune suppression de l'instance OCI : les conteneurs sont arrêtés, les
  volumes et la copie de secours restent sur le disque.

## Contraintes

- Render est l'unique hébergeur actif du site ; l'URL canonique est
  `https://fiducia-erp.onrender.com`.
- Supabase contient la base (`fiducia_erp`) et les comptes existants ; aucune
  valeur secrète ne doit entrer dans Git.
- Le VPS OCI reste présent mais arrêté : il ne sert plus ni de site de secours
  actif ni de source de ping. Son redémarrage reste possible en cas de besoin.
- Les fichiers utilisateurs passent déjà par `App\Support\Media`, qui sait
  déjà stocker sur S3 privé et produire une URL signée : le code applicatif
  n'a pas de réécriture majeure à subir.
- Supabase Storage expose un endpoint S3 par projet :
  `https://wifgzyhgtbvnvywdtbck.storage.supabase.co/storage/v1/s3`, région
  `eu-west-1`, avec chemin d'accès forcé (`path-style`).
- Les clés S3 Supabase donnent un accès complet aux buckets et contournent
  les politiques RLS : elles ne vivent que dans les variables Render
  (`sync: false`) et jamais dans Git ni dans le navigateur.
- L'espace super-admin sait déjà créer des utilisateurs, réinitialiser leur
  mot de passe et les activer/désactiver.

## Approches envisagées

1. **Boucle de test légère, tout sur Render (retenue).** Comptes testeurs via
   l'administration existante, formulaire de retour intégré, liste admin,
   moniteur externe gratuit pour maintenir le service éveillé, et Supabase
   Storage pour les images. Le VPS OCI est arrêté sans être détruit. Aucun
   risque pour la base, livraison rapide.
2. **Stockage d'images sur le VPS.** Un service compatible S3 derrière le HTTPS
   du VPS, avec `UPLOADS_DISK=s3` côté Render. Rend les images persistantes,
   mais garde un serveur à administrer et ajoute réseau, secrets et tests.
   Écarté au profit de Supabase Storage, déjà présent dans l'infrastructure.
3. **Tout déplacer sur le VPS.** Site, base et fichiers sur l'instance Oracle.
   Contredit le choix de Render et impose une migration de base risquée, sans
   bénéfice pour les testeurs. Écarté.
4. **Garder le VPS uniquement pour le ping.** Fonctionne, mais maintient un
   serveur et sa surface de sécurité pour un seul appel HTTP. Écarté au profit
   d'un moniteur externe gratuit.
5. **Render seul sans stockage persistant.** Le plus simple, mais les images
   disparaissent à chaque redéploiement. Écarté après arbitrage : le stockage
   Supabase est ajouté maintenant.

## Design retenu

### Comptes et guide

- Créer une entreprise de démonstration et trois comptes testeurs via
  `/super-admin/users/create`, avec des rôles distincts (administration,
  saisie, consultation). Les comptes sont actifs et clairement nommés
  `test-*` pour être repérés et désactivés ensuite.
- Rédiger un guide du testeur court : URL canonique, règle sur le réveil du
  service, mot de passe initial remis par canal privé, cinq scénarios à essayer
  (connexion, fiche entreprise, employé, opération comptable, rapport), et où
  déposer un retour.

### Collection des retours

- Nouvelle table `feedback` : `id`, `user_id`, `company_id`, `category`
  (`bug`, `suggestion`, `autre`), `rating` (1 à 5, facultatif), `message`,
  `page_url`, `status` (`new`, `read`, `archived`), `created_at`, `updated_at`.
- Migration, modèle `Feedback`, contrôleur `FeedbackController@store` derrière
  `auth`, et page Inertia avec formulaire accessible depuis la navigation.
- Validation : catégorie imposée, message de 10 à 2000 caractères, note dans
  1..5 si fournie. L'auteur et l'entreprise sont forgés côté serveur, jamais
  acceptés du formulaire.
- Page `/super-admin/feedback` derrière `auth` + `super.admin` : liste des
  avis, filtre par statut, actions « marquer lu » et « archiver ». L'admin ne
  supprime pas les avis : ils restent comme historique des tests.

### Stockage des images

- Créer un bucket Supabase privé `fiducia-media` et activer la connexion S3
  dans les réglages Storage du projet.
- Générer une paire de clés S3 dans le tableau de bord Supabase. Les saisir
  uniquement dans Render :
  - `UPLOADS_DISK=s3`
  - `AWS_ACCESS_KEY_ID` et `AWS_SECRET_ACCESS_KEY` en `sync: false`
  - `AWS_DEFAULT_REGION=eu-west-1`
  - `AWS_BUCKET=fiducia-media`
  - `AWS_ENDPOINT=https://wifgzyhgtbvnvywdtbck.storage.supabase.co/storage/v1/s3`
  - `AWS_USE_PATH_STYLE_ENDPOINT=true`
  - `AWS_URL` vide : les URL sont signées, pas publiques.
- `FILESYSTEM_DISK` reste `local` : seul le disque d'upload change.
- `App\Support\Media` et l'accesseur `User::avatarUrl` produisent déjà une URL
  signée quand le disque est S3 : aucune réécriture des écrans.
- Les fichiers déjà stockés sur Render ou sur le VPS ne sont pas migrés : les
  chemins en base pointent vers des objets absents, et les avatars peuvent
  être redéposés. Aucune donnée comptable n'est concernée.
- Ajouter un test feature avec `Storage::fake('s3')` : un avatar envoyé par un
  utilisateur connecté est écrit sur le disque configuré et le chemin relatif
  est enregistré en base.

### Maintien en veille

- Moniteur externe gratuit UptimeRobot, créé par le propriétaire : requête
  `GET` sur `https://fiducia-erp.onrender.com/up` toutes les 5 minutes, avec
  alerte e-mail en cas d'échec. C'est le mécanisme principal.
- Filet de sécurité dans le dépôt public : workflow GitHub Actions planifié
  toutes les 5 minutes (`.github/workflows/keep-render-awake.yml`) qui fait un
  `curl` sur `/up`. Aucun secret ; GitHub peut retarder une exécution, d'où le
  doublon avec UptimeRobot.
- Aucun changement de code Render, aucun serveur à maintenir.

### Sort du VPS OCI

- Arrêter les conteneurs avec `docker compose down` (sans `-v`) dans le
  répertoire de déploiement : les volumes, la copie de secours et les fichiers
  restent sur le disque de l'instance.
- Conserver l'instance et sa clé SSH ; documenter dans le guide technique la
  commande exacte de redémarrage (`docker compose up -d`).
- Ne pas supprimer l'instance, ne pas supprimer les volumes, ne pas toucher aux
  DNS tant que l'arrêt n'a pas été vérifié.

### Vérification attendue

- Tests feature : un utilisateur connecté peut envoyer un avis valide ; un
  avis invalide est rejeté ; un invité est redirigé vers la connexion ; un
  super-admin voit la liste ; un utilisateur ordinaire ne peut pas y accéder.
- Vérification manuelle : envoi d'un avis depuis le navigateur puis lecture
  dans l'écran admin, et journal du moniteur montrant des réponses 200.
- Vérification du stockage : dépôt d'un avatar sur Render, URL signée
  accessible, puis redéploiement et vérification que l'image est toujours
  affichée.
- Vérification de l'arrêt : les conteneurs OCI ne répondent plus, l'instance
  reste joignable en SSH et les volumes sont toujours présents.

## Décisions laissées au builder

- Emplacement exact du lien « Donner mon avis » dans la navigation existante.
- Détails des colonnes/index de la migration, dans la convention des
  migrations déjà présentes.
- Formulation finale du guide du testeur.

## Critères d'acceptation

- Un testeur peut se connecter, parcourir les scénarios et laisser un avis
  sans aide.
- Le propriétaire voit tous les avis dans une seule page et peut les trier.
- Le site Render répond sans réveil long pendant la période de test.
- Une image déposée reste accessible après un redéploiement Render.
- La base Supabase, les trois comptes existants et les secrets ne sont pas
  modifiés.
