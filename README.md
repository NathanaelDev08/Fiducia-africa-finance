# Fiducia Africa Finance

Application ERP de gestion financière et administrative, construite avec Laravel,
Inertia.js, React et TypeScript. Le code regroupe les domaines comptabilité,
ventes, achats, RH, paie, fiscalité, trésorerie et reporting.

## Documentation technique

Le guide de passation se trouve dans [`docs/guide-technique.md`](docs/guide-technique.md).
Il décrit l'architecture, les modules, les environnements, les accès développeur,
la gestion des secrets, le déploiement et les sauvegardes.

## Accès à l'application

Utilisez toujours ce lien pour vous connecter :
[https://fiducia-erp.onrender.com/login](https://fiducia-erp.onrender.com/login).

## Démarrage local rapide

Prérequis : PHP 8.2+, Composer, Node.js/npm et les extensions PHP requises par
Laravel et PostgreSQL/SQLite.

```bash
composer install
cp .env.example .env
php artisan key:generate
npm ci
npm run build
php artisan migrate
php artisan serve
```

Configurez d'abord `.env` pour une base locale (SQLite par défaut dans la
configuration) et vérifiez `DB_CONNECTION`/`DB_DATABASE` avant toute migration.
Les variables `.env` ne doivent jamais être partagées ni commitées. Pour le
parcours complet, les tests et l'accès aux services externes, consultez le guide.
