# Sauvegarde locale de la base Supabase

Le forfait gratuit Supabase ne fournit pas de sauvegardes automatiques. Les
sauvegardes quotidiennes sont incluses à partir du forfait Pro; PITR est un
supplément payant. Cette procédure ne change pas le forfait et n'active aucun
service payant.

## Créer une sauvegarde chiffrée

La sauvegarde est écrite dans `~/fiducia-backups/`, en dehors du dépôt Git. Le
dump temporaire est supprimé après chiffrement. La chaîne de connexion et la
phrase secrète sont saisies dans le terminal, masquées, et ne doivent jamais
être collées dans une conversation, un ticket ou le dépôt.

Prérequis gratuits sur l'ordinateur :

- Bash, Python 3 et GnuPG (`gpg`)
- `pg_dump`, fourni par le client PostgreSQL. Sa version majeure doit être
  identique ou supérieure à celle du serveur Supabase.

Depuis la racine du dépôt, exécuter :

```bash
bash deploy/backup-supabase-local.sh
```

Le script demande la chaîne de connexion PostgreSQL Supabase et crée un dump
personnalisé du schéma applicatif `fiducia_erp`. Si la connexion directe échoue
à cause d'IPv6, choisir la chaîne **Session pooler** dans le panneau **Connect**
de Supabase. Le mot de passe de la base doit rester privé.

GPG demande ensuite une phrase secrète de chiffrement. Choisir une phrase
différente du mot de passe de la base et la conserver dans un gestionnaire de
mots de passe ou séparément de la sauvegarde. Sans cette phrase, le fichier
`.gpg` est irrécupérable. Copier périodiquement le fichier chiffré sur un
support externe chiffré; garder la seule copie sur l'ordinateur ne protège pas
contre la perte ou la panne de cet ordinateur.

## Limites et restauration

- Cette sauvegarde couvre les tables du schéma `fiducia_erp`, pas les objets du
  bucket Supabase Storage, les paramètres du projet, les clés, ni les rôles.
- Supabase confirme également que les sauvegardes de base n'incluent pas les
  objets Storage. Les fichiers doivent donc avoir leur propre sauvegarde.
- Le script n'effectue aucune restauration et ne modifie pas la base distante.
  Ne jamais restaurer directement sur la base de production. Une restauration
  doit d'abord être préparée sur un projet de test séparé, puis vérifiée avant
  toute utilisation.
- Une sauvegarde chiffrée qui n'a jamais été déchiffrée/restaurée n'est pas une
  preuve de restauration réussie. Faire périodiquement un exercice dans un
  environnement isolé.

Les limites et fonctions de sauvegarde Supabase peuvent évoluer. Vérifier les
[sauvegardes Supabase](https://supabase.com/docs/guides/platform/backups) et la
[tarification officielle](https://supabase.com/pricing) avant de choisir une
solution hébergée.
