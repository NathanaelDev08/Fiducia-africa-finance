# Paramètres fiscaux ivoiriens — règles provisoires

Les paramètres ci-dessous proviennent de la section 7 du classeur `PARAMETRE DE GESTION.xlsx`. Ils sont enregistrés dans `config/ivorian_tax.php` et servent aux suggestions, simulations, fiches de préparation et échéances du module Fiscalité.

> **Important :** ces valeurs ne sont pas une source officielle. Elles doivent être confirmées auprès de la DGI ou du centre des impôts avant toute déclaration ou tout paiement. Les fiches PDF produites par l’application sont des documents de préparation, pas des formulaires officiels.

## Seuils et calculs chargés

Le chiffre d’affaires de comparaison est annuel, TTC, en FCFA/XOF.

| Régime | Chiffre d’affaires annuel | Calcul indicatif extrait du classeur |
|---|---:|---|
| TCE | Jusqu’à 5 000 000 FCFA | 2 % commerce; 2,5 % autres activités |
| TEE | Plus de 5 000 000 à 50 000 000 FCFA | 4 % commerce; 5 % autres activités; taux réduit de moitié avec un CGA |
| RME | Plus de 50 000 000 à 200 000 000 FCFA | 6 %; 4 % avec un CGA |
| RSI | Plus de 200 000 000 à 500 000 000 FCFA | BIC indicatif à 25 % du bénéfice; IMF indicatif à 0,5 % du CA TTC, minimum 3 000 000 FCFA |
| RNI | Plus de 500 000 000 FCFA | BIC indicatif à 25 % du bénéfice, 30 % pour télécommunications/TIC; même IMF indicatif que le RSI |

Le classeur mentionne une TVA standard de 18 %, un seuil de 200 000 000 FCFA TTC, ainsi que des taux de 9 % et 0 % pour des cas spécifiques. La simulation fiscale ne calcule pas un montant de TVA à payer sans base de TVA collectée et déductible.

## Utilisation dans l’application

1. Dans **Paramètres > Entreprise**, saisir le régime choisi, le CA annuel TTC en XOF, l’activité principale, l’adhésion à un CGA et le centre des impôts.
2. La suggestion fondée sur le CA ne remplace pas le choix ni la confirmation du régime.
3. Dans **Fiscalité > Déclarations**, créer une fiche annuelle provisoire, modifier les données disponibles et recalculer la simulation. Pour le RSI/RNI, saisir le bénéfice imposable pour obtenir l’estimation liée au bénéfice.
4. Le PDF généré est archivé avec une version et peut être téléchargé ultérieurement. Il ne reproduit pas un formulaire DGI non fourni.
5. Les valeurs provisoires doivent être confirmées explicitement avant de marquer une fiche comme déposée ou payée.
6. Dans **Fiscalité > Échéances**, générer les dates indicatives du régime. Les échéances apparaissent avec un avertissement et les alertes d’interface signalent les dates passées ou dans les sept prochains jours.
7. La déclaration mensuelle ITS reprend la base imposable et l’impôt net calculés sur les bulletins de la période. Le RICF appliqué est affiché séparément sur le bulletin et préremplit les rubriques d’impôt brut, de réduction pour charges de famille et d’impôt net de la préparation ITS.
8. La liste des obligations dans **Fiscalité > Déclarations** suit le régime sélectionné. La génération de TVA respecte l’applicabilité configurée pour ce régime; les obligations et échéances restent indicatives et doivent être confirmées.

## Points explicitement incertains

- Le classeur donne des indications contradictoires sur l’applicabilité de l’ITS et de la contribution employeur aux petits régimes.
- Il mentionne une TVA trimestrielle pour le RSI, mais aussi une périodicité semestrielle.
- La date mensuelle du RME est donnée comme étant « autour du 15 ».
- Les dates varient selon le centre de rattachement et certaines règles mentionnent des échéances différentes pour DGE/DME.

Ces obligations et dates restent signalées comme provisoires dans l’application; aucune déclaration ni aucun paiement n’est transmis automatiquement.
