# Guide d'utilisation de Fiducia Africa Finance

Ce guide présente la création d'un compte utilisateur, les modules principaux
et le parcours conseillé pour exploiter Fiducia au quotidien.

## 1. Se connecter

1. Ouvrir [Fiducia](https://fiducia-erp.onrender.com/login).
2. Saisir ses identifiants.
3. Terminer l'activation du compte ou la vérification initiale si le système le
   demande.
4. Vérifier l'entreprise active avant de créer ou consulter des opérations.

![Page de connexion de Fiducia](./guide-utilisateur-connexion.png)

*Capture de la page de connexion.*

Fiducia est multi-entreprise : les données et les permissions dépendent de
l'entreprise sélectionnée. Les menus et actions visibles dépendent aussi du
rôle et des droits attribués au compte.

### Mot de passe oublié

Depuis la page de connexion, cliquer sur **Mot de passe oublié ?**, saisir
l'adresse e-mail du compte et suivre le lien reçu par e-mail pour choisir un
nouveau mot de passe.

![Page de récupération du mot de passe](./guide-utilisateur-mot-de-passe-oublie.png)

*Capture de la page de récupération du mot de passe.*

## 2. Créer un compte utilisateur

La création d'un compte pour une entreprise doit être réalisée par un
administrateur autorisé de cette entreprise.

1. Se connecter avec le compte administrateur.
2. Sélectionner la bonne entreprise.
3. Ouvrir **Paramétrage → Gestion utilisateurs**.
4. Cliquer sur **Nouvel utilisateur**.
5. Saisir le **nom complet** et l'**adresse e-mail** de la personne.
6. Choisir le rôle adapté :
   - Comptable
   - Gestionnaire de paie
   - Fiscaliste
   - Responsable RH
   - Commercial
   - Auditeur
   - Manager
   - Employé
7. Choisir les modules autorisés.
8. Pour chaque module sélectionné, définir les actions permises :
   **consulter**, **créer**, **modifier** et **supprimer**.
9. Cliquer sur **Créer + envoyer l'e-mail**.

Attribuer uniquement les accès nécessaires au travail de la personne.
L'option qui active tous les modules et toutes les actions ne doit être utilisée
que si cela est justifié.

### Activation du compte

Après la création, l'application tente d'envoyer un lien d'activation temporaire
pour permettre à l'utilisateur de définir son mot de passe. La réception dépend
de la configuration du service d'envoi d'e-mails en production. Un code de
vérification envoyé par e-mail peut également être demandé lors de sa première
connexion.

Si l'envoi échoue, le compte peut quand même être créé, mais l'administrateur
reçoit un message d'échec. Il doit vérifier la configuration e-mail, puis
renvoyer l'activation.

Si l'application signale que l'e-mail n'a pas été envoyé, elle affiche un lien
d'activation de secours avec un bouton **Copier le lien**. Ce lien expire après
24 heures : transmets-le à l'utilisateur par un canal privé et ne le publie pas.
La même solution est disponible si l'envoi échoue lors d'un renvoi d'invitation.

Si l'invitation n'arrive pas alors que l'application indique que l'envoi a
réussi :

1. vérifier que l'adresse e-mail est exacte;
2. vérifier les courriers indésirables;
3. utiliser l'action **Renvoyer l'activation**;
4. si l'envoi échoue encore, demander à l'administrateur de vérifier la
   configuration de messagerie.

L'administrateur peut également vérifier le statut du compte, modifier ses
permissions, réinitialiser son mot de passe ou suspendre son accès à l'entreprise.
Le rôle **Super Admin** ne peut pas être attribué depuis la gestion normale des
utilisateurs d'une entreprise.

## 3. Paramétrage initial de l'entreprise

Avant de saisir des opérations réelles, vérifier les éléments de configuration
nécessaires :

1. **Entreprise et utilisateurs** : informations de l'entreprise, comptes,
   rôles et permissions.
2. **Comptabilité** : plan comptable, journaux et périodes comptables.
3. **Fiscalité** : paramètres, taxes et échéances applicables.
4. **Ventes et achats** : clients, fournisseurs et données de facturation.
5. **Stock** : articles et paramètres de suivi des quantités.
6. **Ressources humaines** : départements, postes, employés et contrats.
7. **Paie** : rubriques, contributions et paramètres de calcul.
8. **Trésorerie et caisse** : comptes et moyens utilisés pour enregistrer les
   mouvements financiers.
9. **Immobilisations** : biens à suivre comme actifs de l'entreprise.

Les paramètres comptables et fiscaux influencent les résultats. Ils doivent être
vérifiés par une personne responsable avant le démarrage des opérations.

## 4. Présentation des modules

| Module | Utilisation principale |
|---|---|
| **Tableau de bord** | Vue d'ensemble et accès aux activités de l'entreprise. |
| **Applications** | Espace de navigation vers les modules disponibles. |
| **Comptabilité** | Plan comptable, journaux, écritures, périodes et états comptables. |
| **Ventes** | Clients, facturation, paiements et écritures associées. |
| **Achats** | Fournisseurs et opérations d'achat. |
| **Stock & Inventaire** | Articles, quantités et mouvements de stock. |
| **Ressources Humaines** | Employés, contrats, départements, postes et congés. |
| **Paie** | Périodes, variables, calculs, bulletins et intégration comptable. |
| **Fiscalité** | Paramètres fiscaux, déclarations et échéances. |
| **Trésorerie** | Suivi des opérations bancaires et de trésorerie. |
| **Caisse** | Suivi des mouvements de caisse. |
| **Immobilisations** | Suivi des biens immobilisés. |
| **Rapports** | États comptables et exports disponibles. |
| **Documents** | Accès aux documents autorisés. |
| **Paramétrage** | Réglages de l'entreprise, gestion des utilisateurs et accès. |
| **Historique d'audit** | Consultation des actions journalisées. |
| **Traçabilité inter-modules** | Suivi des relations entre certaines opérations. |

Certains modules peuvent ne pas être visibles si le compte n'a pas reçu les
permissions correspondantes.

## 5. Parcours des opérations courantes

### Ventes

1. Créer ou sélectionner le client.
2. Préparer l'opération commerciale et la facture.
3. Vérifier les informations, les lignes et les montants.
4. Valider ou comptabiliser selon les actions autorisées.
5. Enregistrer et suivre le règlement dans les fonctions financières prévues.

### Achats

1. Créer ou sélectionner le fournisseur.
2. Enregistrer l'achat et les informations de facturation.
3. Vérifier les montants et les données comptables.
4. Enregistrer le règlement lorsqu'il est effectué.
5. Mettre à jour le stock lorsque l'achat concerne des articles suivis.

### Stock

Enregistrer les entrées, sorties et ajustements dans le module de stock.
Vérifier les quantités avant de valider un mouvement afin d'éviter les écarts
entre le stock enregistré et le stock réel.

### Ressources humaines

Maintenir à jour les fiches des employés, leurs coordonnées, leurs contrats,
leurs départements et les informations utiles au traitement de la paie.
Enregistrer et suivre les congés dans le module RH.

### Paie

1. Créer ou ouvrir la période de paie.
2. Vérifier les employés et les contrats concernés.
3. Saisir les variables nécessaires, par exemple les heures supplémentaires.
4. Lancer le calcul de la période.
5. Contrôler les résultats et les bulletins.
6. Valider la paie selon les permissions de l'utilisateur.
7. Effectuer l'intégration comptable si nécessaire.
8. Consulter ou télécharger les bulletins.

Une modification ultérieure de la fiche employé ou du contrat actualise les
informations descriptives affichées sur un bulletin déjà calculé, sans modifier
les montants calculés. Ne recalculer la paie que si le recalcul est réellement
souhaité.

### Trésorerie et caisse

Enregistrer et contrôler les encaissements, décaissements et mouvements de
banque ou de caisse. Vérifier le compte utilisé et la période avant de valider
une opération.

### Fiscalité et rapports

Suivre les paramètres, déclarations et échéances fiscales dans **Fiscalité**.
Utiliser **Rapports** pour consulter les états disponibles et exporter les
informations nécessaires aux contrôles.

## 6. Contrôles de fin de période

Avant de terminer une période :

- vérifier les factures et les règlements;
- contrôler les écritures et les opérations de banque et de caisse;
- vérifier les mouvements de stock pertinents;
- contrôler les bulletins et les opérations de paie;
- consulter les échéances fiscales;
- comparer les rapports disponibles avec les données saisies;
- vérifier l'entreprise et la période actives avant toute validation.

Ne pas saisir deux fois la même opération, notamment si une intégration
automatique a déjà créé une écriture comptable. Faire vérifier les opérations
sensibles avant leur validation ou leur comptabilisation.

## 7. Sécurité et limites à connaître

- Utiliser un compte nominatif; ne pas partager son mot de passe.
- Accorder les permissions minimales nécessaires.
- Vérifier l'entreprise active avant de consulter ou modifier des données.
- Signaler rapidement la perte d'accès ou l'utilisation suspecte d'un compte.
- Les fonctions disponibles dépendent des modules activés et des permissions.
- Le grand livre détaillé n'est actuellement pas disponible comme registre
  complet des mouvements; consulter les écritures et les états comptables
  accessibles.
