# Architecture multi-sociétés

## Décisions

- `companies` reste l’unité de cloisonnement des données comptables.
- `company_user` demeure la source de vérité des adhésions entreprise existantes. Il est étendu avec `permissions`; aucune seconde table d’adhésions entreprise n’est créée.
- Un compte `users` conserve un seul e-mail et un seul mot de passe, et peut être associé à plusieurs sociétés via `company_user`. Le rôle et les permissions de modules sont lus depuis l’adhésion de la société active, pas depuis une société voisine.
- `cabinets`, `cabinet_memberships` et `cabinet_company_access` apportent les relations cabinet, les mandats explicites et les droits associés.
- `companies.management_mode` accepte `CABINET_MANAGED`, `SELF_MANAGED` et `HYBRID`. Une société existante est ajoutée comme `SELF_MANAGED` et sans cabinet afin de ne pas créer de mandat implicite.
- `users.type` vaut `COMPANY` par défaut. Les comptes cabinet sont explicitement promus en `CABINET`. Le super-admin a un accès complet aux sociétés actives et non bloquées, y compris sans adhésion directe.
- `cabinets.company_id` désigne la société comptable privée du cabinet. Elle reste distincte de ses sociétés clientes, qui sont reliées par `companies.cabinet_id` et un mandat actif.
- `companies.archived_at` permet au cabinet d’archiver puis de restaurer une société cliente sans supprimer ses écritures. La suppression définitive reste réservée au super-admin.
- Les données comptables existantes ne sont ni déplacées ni réaffectées pendant la migration.

## Schéma de permissions

Les adhésions et mandats portent des permissions JSON. La forme canonique est :

```json
{
  "company": {
    "manage_company": false,
    "manage_members": false
  },
  "modules": {
    "accounting": {
      "can_view": true,
      "can_create": false,
      "can_edit": false,
      "can_delete": false
    }
  }
}
```

Le niveau `access_level` (`read`, `accounting`, `full`, ou `explicit`) est descriptif; les booléens JSON sont la décision effective. `company.manage_company` autorise la modification des informations et l’archivage/restauration; `company.manage_members` autorise la gestion des comptes entreprise. Le middleware `module` vérifie les quatre actions à partir du mandat ou de l’adhésion de la société active. La migration de permissions copie les droits globaux existants dans chaque adhésion afin de préserver les accès actuels; toute modification ultérieure ne change que la société active. L’interface d’administration peut associer un e-mail déjà enregistré : aucun deuxième compte ni mot de passe n’est créé, et l’utilisateur conserve ses identifiants. Un ancien mandat `full` sans les nouvelles clés est interprété comme accordant ces deux permissions, afin de préserver son comportement.

`CABINET_MANAGED` exige une relation `cabinet_company_access` active et des permissions. `HYBRID` exige une relation et des permissions explicites. Pour `SELF_MANAGED`, une relation n’est utilisable que si `mandate=true`, valeur définie par une action explicite de rattachement; une simple présence de `cabinet_id` ne suffit pas. Le compte cabinet doit aussi avoir une adhésion active à ce cabinet. Les permissions actives du membre sont intersectées avec celles du mandat lorsqu’elles sont fournies.

## Résolution et cloisonnement

1. `SetActiveCompany` relit les adhésions et mandats en base à chaque requête web; aucun cache d’autorisation ne retarde une révocation.
2. Le `active_company_id` de session est accepté uniquement s’il passe `TenantCompanyAccessService::resolveAccess`. Le client ne choisit pas librement le tenant actif.
3. Les routes métier exigent `company.required`. Le middleware vérifie le contexte autorisé, refuse un `company_id` de corps différent et refuse un identifiant société de route différent. Il écrit les accès métier et refus dans `audit_logs`.
4. Les contrôleurs comptables continuent d’utiliser la société présente dans le contexte serveur et de filtrer leurs requêtes par `company_id`. Les contrôleurs de rapports, exports, recherches et documents sont également placés derrière le middleware de contexte.
5. `CheckModuleAccess` conserve les droits historiques et ajoute le contrôle des permissions tenant pour les mandats et adhésions explicites.
6. Le changement de société crée un contexte de session, journalisé. Les ressources d’une autre société restent inaccessibles par modification de leur ID, grâce aux requêtes et validations tenant-scoped des contrôleurs.
7. L’espace `/cabinet` ne nécessite pas de société active: il agrège uniquement les cabinets auxquels l’utilisateur est membre et les sociétés pour lesquelles son mandat est actif. L’ouverture d’une société passe par le changement de contexte serveur.
8. L’archivage renseigne `archived_at`, retire immédiatement la société des choix et contextes comptables, mais conserve les écritures. Une permission `company.manage_company` est requise pour restaurer.

La base de données n’active pas de RLS PostgreSQL dans cette évolution: la garantie repose sur les guards applicatifs et les requêtes métier scoppées. Toute nouvelle route ou requête comptable doit utiliser le contexte serveur et un filtre `company_id`; ne jamais utiliser un `company_id` client pour construire seul une requête.

## API

| Méthode et route | Autorisation / effet |
|---|---|
| `GET /me/companies` | Retourne uniquement les sociétés autorisées. |
| `POST /companies` | Super-admin ou membre `owner`/`admin` d’un cabinet; crée la société et son contexte comptable par défaut. Le mode, et les permissions hybrides, sont validés côté serveur. |
| `POST /companies/{companyId}/members` | Société active obligatoire; admin de la société, mandat cabinet avec `company.manage_members`, ou super-admin; associe un utilisateur `COMPANY` existant en conservant son mot de passe. |
| `DELETE /companies/{companyId}/members/{userId}` | Société active obligatoire; révoque l’adhésion sans supprimer l’historique; effet immédiat. |
| `POST /cabinet/companies/{companyId}/link` | Admin/owner du cabinet ou super-admin; lie explicitement la société et enregistre permissions et mandat. |
| `DELETE /cabinet/companies/{companyId}/link` | Révoque le mandat; l’affiliation et les données de la société ne sont pas supprimées. |
| `POST /auth/switch-company` | Accepte `company_id` uniquement après résolution serveur; retourne `403` si non autorisé. |
| `POST /super-admin/cabinets` | Crée le cabinet, son espace comptable privé, et son compte propriétaire avec mot de passe initial. |
| `GET /cabinet` | Tableau de bord cabinet: comptabilité propre, sociétés clientes accessibles et sociétés archivées. |
| `GET /cabinet/companies/create` | Formulaire limité aux cabinets où l’utilisateur est owner/admin; demande un administrateur principal et des identifiants initiaux. |
| `PUT /cabinet/companies/{companyId}` | Modifie les coordonnées d’une société cliente lorsque `company.manage_company` est accordé. |
| `POST /cabinet/companies/{companyId}/archive` | Archive sans effacer les données; le cabinet propriétaire de son espace ne peut pas être archivé ici. |
| `POST /cabinet/companies/{companyId}/restore` | Restaure une société archivée si le mandat actif autorise `company.manage_company`. |
| `POST /super-admin/cabinets/{cabinetId}/initialize-workspace` | Initialise explicitement la société comptable des anciens cabinets n’ayant pas encore de `company_id`. |
| `POST /super-admin/cabinets/{cabinetId}/members` | Associe un utilisateur existant au cabinet; une adhésion entreprise active doit être révoquée avant conversion de type. |
| `DELETE /super-admin/cabinets/{cabinetId}/members/{userId}` | Révoque le membre cabinet immédiatement. |

Les routes de changement historiques `/companies` et `/companies/{company}/switch` sont conservées. Les refus `403`, changements de contexte, adhésions, mandats et accès aux routes métier sont journalisés.

## Migration progressive

La migration est additive et conserve les tables comptables et `company_user`. Valeurs initiales prudentes :

- utilisateur existant : `type=COMPANY`;
- société existante : `management_mode=SELF_MANAGED`, `cabinet_id=NULL`;
- aucune adhésion cabinet ou aucun mandat n’est automatiquement créé;
- `company_user.is_active` reste l’indicateur de révocation existant.

Procédure de déploiement : sauvegarder la base; déployer le code et appliquer les migrations; vérifier le contexte et les tests; créer les cabinets et leurs utilisateurs; rattacher les sociétés qui ont un mandat confirmé; attribuer les permissions explicites; enfin vérifier les exports et rapports par société. Les entreprises qui doivent être gérées par cabinet sont converties et liées explicitement après confirmation métier. Un retour arrière ne doit pas supprimer les tables comptables ni réaffecter les données.

## Critères d’acceptation vérifiés

- société A inaccessible depuis un contexte utilisateur de B et modification de `company_id` refusée;
- cabinet lié uniquement à A, refus pour B;
- société `SELF_MANAGED` refusée au cabinet sans mandat explicite;
- super-admin autorisé sans adhésion directe à une société active;
- cabinet doté d’une société comptable distincte de ses clients;
- sociétés clientes invisibles si leur mandat est révoqué ou appartient à un autre cabinet;
- société archivée exclue des contextes comptables et restaurable sans perte des données;
- gestion des utilisateurs limitée par `company.manage_members`;
- utilisateur multi-sociétés limité à ses adhésions actives; son rôle et ses modules peuvent différer par société, avec le même compte et mot de passe;
- adhésion ou mandat révoqué bloqué dès la requête suivante;
- permissions module d’un mandat vérifiées pour les actions métier;
- rapports, exports et recherches traversent les routes nécessitant un contexte société.

Tests ciblés : `php artisan test --filter=TenantCompanyContextTest`.
