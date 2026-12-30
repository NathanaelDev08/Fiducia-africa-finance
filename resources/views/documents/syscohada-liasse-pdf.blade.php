<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Liasse SYSCOHADA — {{ $company->name }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; }
        h1 { color: #1a3a6a; font-size: 18px; margin-bottom: 4px; }
        h2 { color: #1a3a6a; font-size: 13px; border-bottom: 1px solid #cbd5e1; padding-bottom: 4px; margin-top: 18px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { border: 1px solid #e2e8f0; padding: 6px 8px; }
        th { background: #f1f5f9; text-align: left; }
        .right { text-align: right; font-family: monospace; }
        .total { font-weight: bold; background: #eff6ff; }
    </style>
</head>
<body>
    <h1>Liasse Financière SYSCOHADA — {{ $company->name }}</h1>
    <p>Référentiel : {{ $liasse['notes_annexes']['referentiel'] }} · Devise : {{ $liasse['notes_annexes']['devise'] }} · Éditée le {{ $liasse['notes_annexes']['date_generation'] }}</p>

    <h2>1. Bilan synthétique par masses</h2>
    <table>
        <tr><th>Actif</th><th class="right">Montant</th><th>Passif</th><th class="right">Montant</th></tr>
        <tr><td>Actif immobilisé (Cl. 2)</td><td class="right">{{ number_format($liasse['bilan']['actif_immobilise'], 0, ',', ' ') }}</td><td>Capitaux propres (10-14 + résultat)</td><td class="right">{{ number_format($liasse['bilan']['capitaux_propres'], 0, ',', ' ') }}</td></tr>
        <tr><td>Actif circulant (Cl. 3 &amp; 4)</td><td class="right">{{ number_format($liasse['bilan']['actif_circulant'], 0, ',', ' ') }}</td><td>Dettes financières (16-19)</td><td class="right">{{ number_format($liasse['bilan']['dettes_financieres'], 0, ',', ' ') }}</td></tr>
        <tr><td>Trésorerie Actif (Cl. 5)</td><td class="right">{{ number_format($liasse['bilan']['tresorerie_actif'], 0, ',', ' ') }}</td><td>Passif circulant &amp; Trésorerie passif</td><td class="right">{{ number_format($liasse['bilan']['passif_circulant'] + $liasse['bilan']['tresorerie_passif'], 0, ',', ' ') }}</td></tr>
        <tr class="total"><td>TOTAL ACTIF</td><td class="right">{{ number_format($liasse['bilan']['total_actif'], 0, ',', ' ') }}</td><td>TOTAL PASSIF</td><td class="right">{{ number_format($liasse['bilan']['total_passif'], 0, ',', ' ') }}</td></tr>
    </table>

    <h2>2. Compte de résultat en liste</h2>
    <table>
        <tr><th>Rubrique</th><th class="right">Montant</th></tr>
        <tr><td>Total Produits (Classe 7)</td><td class="right">{{ number_format($liasse['compte_resultat']['total_produits'], 0, ',', ' ') }}</td></tr>
        <tr><td>Total Charges (Classe 6)</td><td class="right">{{ number_format($liasse['compte_resultat']['total_charges'], 0, ',', ' ') }}</td></tr>
        <tr class="total"><td>RÉSULTAT NET</td><td class="right">{{ number_format($liasse['compte_resultat']['resultat_net'], 0, ',', ' ') }}</td></tr>
    </table>

    <h2>3. Tableau des flux de trésorerie / TAFIRE</h2>
    <table>
        <tr><th>Catégorie</th><th class="right">Montant</th></tr>
        <tr><td>Flux liés aux activités opérationnelles</td><td class="right">{{ number_format($liasse['tafire_flux']['flux_operationnel'], 0, ',', ' ') }}</td></tr>
        <tr><td>Flux liés aux investissements</td><td class="right">{{ number_format($liasse['tafire_flux']['flux_investissement'], 0, ',', ' ') }}</td></tr>
        <tr><td>Flux liés au financement</td><td class="right">{{ number_format($liasse['tafire_flux']['flux_financement'], 0, ',', ' ') }}</td></tr>
        <tr class="total"><td>VARIATION NETTE DE TRÉSORERIE</td><td class="right">{{ number_format($liasse['tafire_flux']['variation_tresorerie'], 0, ',', ' ') }}</td></tr>
    </table>

    <h2>4. Notes annexes</h2>
    <p>Régime fiscal : {{ $liasse['notes_annexes']['regime_fiscal'] }} · Comptes mouvementés : {{ $liasse['notes_annexes']['nombre_comptes_mouvementes'] }}.</p>
</body>
</html>
