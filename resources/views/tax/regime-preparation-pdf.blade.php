<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #172033; font-size: 11px; }
        h1 { font-size: 20px; margin: 0 0 6px; }
        h2 { font-size: 13px; margin: 18px 0 8px; border-bottom: 1px solid #ccd3df; padding-bottom: 5px; }
        .notice { margin: 12px 0; padding: 10px; background: #fff3cd; border: 1px solid #e8cc77; }
        .meta { color: #596579; font-size: 9px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 7px; border: 1px solid #d5dbe5; text-align: left; }
        th { width: 38%; background: #f2f4f8; }
        .amount { text-align: right; }
    </style>
</head>
<body>
    <h1>Fiche de préparation fiscale</h1>
    <div class="meta">Document de travail — ne constitue pas une déclaration officielle DGI</div>

    <div class="notice">{{ $notice }}</div>

    <h2>Entreprise et période</h2>
    <table>
        <tr><th>Entreprise</th><td>{{ $company->name }}</td></tr>
        <tr><th>N° contribuable</th><td>{{ $company->tax_id ?: 'Non renseigné' }}</td></tr>
        <tr><th>Régime sélectionné</th><td>{{ $declaration->regime_code }}</td></tr>
        <tr><th>Exercice</th><td>{{ $declaration->period }}</td></tr>
        <tr><th>Activité</th><td>{{ $profile['activity'] ?? 'Non renseignée' }}</td></tr>
        <tr><th>Centre de gestion agréé</th><td>{{ !empty($profile['has_cga']) ? 'Oui' : 'Non' }}</td></tr>
        <tr><th>Centre des impôts</th><td>{{ strtoupper($company->tax_service_center ?? 'cdi') }}</td></tr>
    </table>

    <h2>Base et estimation</h2>
    <table>
        <tr><th>Chiffre d'affaires annuel TTC (FCFA/XOF)</th><td class="amount">{{ number_format((float) ($profile['turnover'] ?? 0), 0, ',', ' ') }}</td></tr>
        <tr>
            <th>Bénéfice imposable saisi</th>
            <td class="amount">{{ isset($profile['taxable_profit']) ? number_format((float) $profile['taxable_profit'], 0, ',', ' ') . ' FCFA' : 'À renseigner' }}</td>
        </tr>
        <tr>
            <th>Montant estimatif</th>
            <td class="amount">
                @if (($estimate['estimated_tax'] ?? null) !== null)
                    {{ number_format((float) $estimate['estimated_tax'], 0, ',', ' ') }} FCFA
                @else
                    Non calculé — bénéfice imposable requis
                @endif
            </td>
        </tr>
        <tr>
            <th>TVA</th>
            <td>{{ !empty($estimate['vat_applicable']) ? 'Régime soumis à la TVA selon le classeur; taux indicatif ' . ($estimate['vat_rate_percent'] ?? 18) . ' %, seuil indicatif ' . number_format((float) ($estimate['vat_threshold_ttc'] ?? 200000000), 0, ',', ' ') . ' FCFA TTC.' : 'TVA non applicable selon le classement provisoire du classeur.' }}</td>
        </tr>
    </table>

    @if ($declaration->notes)
        <h2>Notes</h2>
        <p>{{ $declaration->notes }}</p>
    @endif

    <p class="meta" style="margin-top: 20px">Source des paramètres : {{ $source }}. Généré le {{ $generatedAt->format('d/m/Y à H:i') }}.</p>
    <p class="meta">Toute estimation et échéance doit être vérifiée auprès de la DGI ou du centre des impôts avant déclaration ou paiement.</p>
</body>
</html>
