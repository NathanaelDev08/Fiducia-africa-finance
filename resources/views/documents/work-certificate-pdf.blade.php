<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Certificat de travail — {{ $settlement->first_name }} {{ $settlement->last_name }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1f2937; padding: 36px; line-height: 1.7; }
        h1 { color: #1a3a6a; text-align: center; font-size: 20px; border-bottom: 2px solid #1a3a6a; padding-bottom: 10px; }
        .box { margin-top: 24px; padding: 14px; background: #f8fafc; border: 1px solid #cbd5e1; }
        .sign { margin-top: 60px; text-align: right; }
    </style>
</head>
<body>
    <h1>CERTIFICAT DE TRAVAIL</h1>
    <p>Je soussigné(e), représentant légal de la société <strong>{{ $company->name }}</strong>, certifie que :</p>
    <p><strong>{{ $settlement->first_name }} {{ $settlement->last_name }}</strong> (matricule <strong>{{ $settlement->matricule }}</strong>)</p>
    <p>a été employé(e) au sein de notre entreprise du <strong>{{ $settlement->hire_date }}</strong> au <strong>{{ $settlement->termination_date }}</strong>.</p>
    <div class="box">
        <strong>Récapitulatif Solde de Tout Compte (brut)</strong><br>
        Indemnité de licenciement / départ : {{ number_format((float) $settlement->severance_pay, 0, ',', ' ') }} {{ $company->currency ?: 'XOF' }}<br>
        Indemnité de préavis : {{ number_format((float) $settlement->notice_pay, 0, ',', ' ') }} {{ $company->currency ?: 'XOF' }}<br>
        Indemnité compensatrice de congés payés : {{ number_format((float) $settlement->leave_pay, 0, ',', ' ') }} {{ $company->currency ?: 'XOF' }}<br>
        <strong>Total brut STC : {{ number_format((float) $settlement->total_gross, 0, ',', ' ') }} {{ $company->currency ?: 'XOF' }}</strong>
    </div>
    <p>En foi de quoi, le présent certificat lui est délivré pour servir et valoir ce que de droit.</p>
    <div class="sign">Fait le {{ now()->format('d/m/Y') }}<br><br><strong>La Direction — {{ $company->name }}</strong></div>
</body>
</html>
