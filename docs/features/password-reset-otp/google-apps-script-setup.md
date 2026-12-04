# Configuration de l’envoi Gmail sans domaine

L’application peut envoyer ses courriels via un Web App Google Apps Script. Le script s’exécute avec le compte Gmail expéditeur et reçoit les demandes par HTTPS, ce qui évite les ports SMTP bloqués sur Render Free.

## 1. Créer le script avec le compte expéditeur

Connectez-vous à [script.google.com](https://script.google.com) avec `nathanaelkouassi55@gmail.com`, créez un projet et remplacez son contenu par [Code.gs](./apps-script/Code.gs).

Dans **Paramètres du projet → Propriétés du script**, ajoutez :

| Propriété | Valeur |
|---|---|
| `FIDUCIA_MAIL_TOKEN` | Un secret aléatoire long, généré par exemple avec `openssl rand -hex 32` |

Ne partagez pas ce secret dans le chat et ne le mettez pas dans le dépôt.

## 2. Déployer le Web App

Dans **Déployer → Nouveau déploiement**, choisissez **Application Web** :

- Exécuter en tant que : **Moi** (`nathanaelkouassi55@gmail.com`)
- Qui a accès : **Tout le monde**

Autorisez l’accès Gmail lorsque Google le demande. Copiez l’URL du déploiement terminant par `/exec`.

Le Web App est public, mais refuse les requêtes sans le secret partagé. Gardez le secret confidentiel et utilisez un secret différent pour chaque environnement.

## 3. Configurer Render

Dans les variables d’environnement du service `fiducia-erp`, renseignez :

| Variable | Valeur |
|---|---|
| `MAIL_MAILER` | `apps-script` |
| `MAIL_FROM_ADDRESS` | `nathanaelkouassi55@gmail.com` |
| `MAIL_FROM_NAME` | `FIDUCIA AFRICA` |
| `GOOGLE_APPS_SCRIPT_URL` | L’URL `/exec` du déploiement |
| `GOOGLE_APPS_SCRIPT_TOKEN` | Le même secret que `FIDUCIA_MAIL_TOKEN` |

Enregistrez puis redéployez le service. Le secret doit être saisi séparément dans les propriétés Apps Script et dans Render; ne le mettez pas dans `render.yaml`.

## Courriels d’invitation

Lorsqu’un compte est créé, l’invitation indique l’adresse de connexion, les entreprises et rôles attribués, les modules et actions autorisés, le lien d’activation (valide 24 heures) et les étapes de première connexion. L’utilisateur choisit son propre mot de passe via le lien; aucun mot de passe temporaire n’est envoyé. Un code à usage unique est envoyé par courriel lors de la première connexion.

## Limites

L’offre Gmail grand public a un quota quotidien de destinataires. Les envois dépassant le quota ou échouant dans Apps Script seront signalés comme échecs par l’application.
