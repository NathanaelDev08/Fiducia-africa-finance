# Sécurisation des mises en production

## Préproduction locale

Cette configuration est isolée de la production : PostgreSQL et les fichiers utilisent des volumes Docker dédiés, le port applicatif est lié uniquement à `127.0.0.1:8081` et aucun secret de production ni donnée réelle ne doit être copié dans cet environnement.

1. Copier `.env.staging.example` vers `.env.staging`.
2. Générer une clé avec `php artisan key:generate --show`, puis la définir dans `.env.staging`.
3. Démarrer et valider la préproduction avec `./deploy/staging-migrate.sh`.
4. Tester les parcours fonctionnels dans `http://127.0.0.1:8081`; les migrations sont précédées d'un dump PostgreSQL local conservé hors du dépôt.
5. Pour arrêter l'application : `docker compose --env-file .env.staging -f docker-compose.staging.yml down`. Les volumes locaux sont conservés pour permettre la reprise.

La stack locale ne provisionne aucun service cloud et n'est pas un substitut à une préproduction distante isolée avant une future mise en production.

Les pièces justificatives locales utilisent un disque privé local. En production, `financial_documents` utilise par défaut le disque S3 privé : renseigner les identifiants S3 nécessaires avant d'activer les téléversements. Ne pas basculer ce disque vers un stockage public.

## Procédure de production

- Configurer `BACKUP_GPG_RECIPIENT` avec une clé publique GPG de sauvegarde dont la clé privée est conservée hors du serveur.
- `bash deploy/deploy.sh` refuse d'écraser les modifications non commitées, crée et vérifie les sauvegardes chiffrées avant le démarrage (où les migrations de production s'exécutent), puis vérifie `/up`, `/login` et l'état des migrations.
- Les fichiers `.env.production` ne sont pas inclus dans les sauvegardes. Les secrets doivent être conservés et restaurés par le gestionnaire de secrets utilisé par l'organisation.
- Vérifier la restauration d'une sauvegarde chiffrée sur un environnement isolé avant toute mise en production.

La procédure ci-dessus n'a pas été exécutée sur la production et ne crée aucune ressource distante.

## Checklist de clôture avant pilote

- [ ] Passer tous les changements fonctionnels en revue et les regrouper en commits cohérents.
- [ ] Valider la base de préproduction avec les migrations et les parcours vente, achat, paie, fiscalité et trésorerie.
- [ ] Générer un `TELEMETRY_SECRET` indépendant pour chaque environnement.
- [ ] Restreindre `CORS_ALLOWED_ORIGINS` aux domaines officiels.
- [ ] Activer `UPLOADS_DISK=s3` uniquement après validation du bucket privé et des clés.
- [ ] Faire une restauration complète d'une sauvegarde chiffrée hors du serveur.
- [ ] Vérifier les variables Render ou Oracle directement dans la console d'hébergement.
- [ ] Confirmer que les anciennes clés de base, S3 et applications ont été révoquées si elles ont été exposées.
- [ ] Déployer sur un environnement pilote, vérifier `/up`, `/login` et les journaux pendant 24 heures.
- [ ] Préparer un plan de retour arrière : commit précédent, sauvegarde précédente et procédure de restauration.
