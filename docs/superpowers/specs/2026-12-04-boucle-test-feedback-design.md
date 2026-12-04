# Boucle de test et retours utilisateurs — design court (2026-12-04)

## Intention

Permettre à un petit groupe de personnes de tester FIDUCIA AFRIC sur Render et
de renvoyer des critiques exploitables, sans changer l'hébergeur du site ni
déplacer la base de données.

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
- Utiliser le VPS OCI pour maintenir Render éveillé, sans y déplacer la base.

## Non-objectifs et anti-objectifs

- Aucune migration de la base Supabase vers le VPS.
- Aucun stockage S3/MinIO dans cette version.
- Aucune capture d'écran jointe au retour : elle sera ajoutée avec le stockage
  VPS si le besoin se confirme (approche 2).
- Aucun e-mail de notification, aucun domaine personnalisé.
- Aucune suppression de l'instance OCI, conservée comme secours.

## Contraintes

- Render reste l'hébergeur du site ; l'URL canonique est
  `https://fiducia-erp.onrender.com`.
- Supabase contient la base (`fiducia_erp`) et les comptes existants ; aucune
  valeur secrète ne doit entrer dans Git.
- Les fichiers utilisateurs passent déjà par `App\Support\Media` : ce chantier
  ne le modifie pas.
- L'espace super-admin sait déjà créer des utilisateurs, réinitialiser leur
  mot de passe et les activer/désactiver.

## Approches envisagées

1. **Boucle de test légère (retenue).** Comptes testeurs via l'administration
   existante, formulaire de retour intégré, liste admin, cron de maintien en
   veille depuis le VPS. Aucun risque pour la base, livraison rapide.
2. **Stockage d'images sur le VPS.** Un service compatible S3 derrière le HTTPS
   du VPS, avec `UPLOADS_DISK=s3` côté Render. Rend les images persistantes,
   mais ajoute réseau, secrets et tests. À faire seulement si les pièces
   jointes deviennent importantes.
3. **Tout déplacer sur le VPS.** Site, base et fichiers sur l'instance Oracle.
   Contredit le choix de Render et impose une migration de base risquée, sans
   bénéfice pour les testeurs. Écarté.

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

### Maintien en veille

- Tâche cron sur le VPS OCI, toutes les 10 minutes :
  `curl -fsS https://fiducia-erp.onrender.com/up` avec journalisation locale.
  Aucun secret dans la tâche, aucun changement de code Render.

### Vérification attendue

- Tests feature : un utilisateur connecté peut envoyer un avis valide ; un
  avis invalide est rejeté ; un invité est redirigé vers la connexion ; un
  super-admin voit la liste ; un utilisateur ordinaire ne peut pas y accéder.
- Vérification manuelle : envoi d'un avis depuis le navigateur puis lecture
  dans l'écran admin, et journal du cron montrant des réponses 200.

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
- La base Supabase, les trois comptes existants et les secrets ne sont pas
  modifiés.
