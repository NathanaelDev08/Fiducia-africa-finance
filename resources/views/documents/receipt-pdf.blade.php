<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Reçu {{ $doc['number'] }}</title>
    <style>
        * { margin:0; padding:0; box-sizing:border-box; }
        @page { size: A4; margin: 8mm; }
@include('documents.partials.pdf-brand-styles')
        html, body { background: #f4f6f8; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1d1d1d; padding: 0; }
        .page { width:100%; min-height:277mm; padding: 10mm; background:#fff; }
        table { border-collapse: collapse; width: 100%; }
        .section-title { font-size: 9.5px; font-weight: 700; color: #1a3a6a; margin-bottom: 6px; }
        .card { border: 1px solid #d1d5db; border-radius: 6px; overflow: hidden; }
        .card td { padding: 7px 8px; }
        .card tr + tr td { border-top: 1px solid #e5e7eb; }
        .label { width: 38%; font-weight: 700; color: #1a3a6a; }
        .value { color: #111827; }
        .highlight { background: #f3f6fa; color: #1a3a6a; font-weight: 700; }
        .signatures { width: 100%; margin-top: 12px; }
        .sign-table { width: 100%; border-collapse: collapse; }
        .sign-table td { width: 50%; padding: 8px; vertical-align: top; border: 1px solid #d1d5db; border-radius: 6px; }
        .sign-box { font-size: 9px; color: #475569; min-height: 38mm; }
        .sign-box strong { display: block; margin-bottom: 6px; color: #111827; }
        .footer { margin-top: 12px; font-size: 8px; color: #64748b; text-align: center; line-height: 1.4; }
    </style>
</head>
<body>
@php
    $fmt = fn($v) => number_format((float)$v, 2, ',', ' ');
    $fdate = fn($d) => $d ? \Carbon\Carbon::parse($d)->format('d/m/Y') : '—';
    $currencyCode = $company->currency ?? 'XOF';
    $currency = $currencyCode === 'XOF' ? 'FCFA' : $currencyCode;
    $documentMeta = [
        ['label' => 'Réf.', 'value' => $doc['number']],
        ['label' => 'Paiement le', 'value' => $fdate($doc['date'])],
        ['label' => 'Émis le', 'value' => now()->format('d/m/Y')],
    ];
@endphp

<div class="page">
    @include('documents.partials.brand-header', [
        'company' => $company,
        'brandLogo' => $brandLogo,
        'documentTitle' => 'REÇU DE PAIEMENT',
        'documentSubtitle' => 'Document officiel de validation du règlement',
        'documentMeta' => $documentMeta,
    ])

    <div class="section">
        <div class="section-title">Informations de paiement</div>
        <table class="card">
            <tr>
                <td class="label">{{ $doc['source'] === 'client' ? 'Reçu de' : 'Versé à' }}</td>
                <td class="value">{{ $doc['party_name'] }}</td>
            </tr>
            @if(!empty($doc['party_code']))
            <tr>
                <td class="label">Code tiers</td>
                <td class="value">{{ $doc['party_code'] }}</td>
            </tr>
            @endif
            @if(!empty($doc['party_address']))
            <tr>
                <td class="label">Adresse</td>
                <td class="value">{{ $doc['party_address'] }}</td>
            </tr>
            @endif
            @if(!empty($doc['party_phone']))
            <tr>
                <td class="label">Téléphone</td>
                <td class="value">{{ $doc['party_phone'] }}</td>
            </tr>
            @endif
            @if(!empty($doc['party_email']))
            <tr>
                <td class="label">Email</td>
                <td class="value">{{ $doc['party_email'] }}</td>
            </tr>
            @endif
            @if(!empty($doc['party_tax_number']))
            <tr>
                <td class="label">N° fiscal</td>
                <td class="value">{{ $doc['party_tax_number'] }}</td>
            </tr>
            @endif
            <tr>
                <td class="label">Mode de paiement</td>
                <td class="value">{{ $doc['method'] }}</td>
            </tr>
            @if($doc['invoice_ref'])
            <tr>
                <td class="label">Facture liée</td>
                <td class="value">{{ $doc['invoice_ref'] }}</td>
            </tr>
            @endif
            @if(!empty($doc['invoice_status']))
            <tr>
                <td class="label">État de la facture</td>
                <td class="value">{{ strtoupper($doc['invoice_status']) }}</td>
            </tr>
            @endif
            @if(!empty($doc['accounting_entry']))
            <tr>
                <td class="label">Écriture comptable</td>
                <td class="value">{{ $doc['accounting_entry']['reference'] }} — {{ strtoupper($doc['accounting_entry']['status'] ?? '') }} — {{ $fdate($doc['accounting_entry']['entry_date']) }}</td>
            </tr>
            @endif
            <tr>
                <td class="label">Traitement comptable</td>
                <td class="value">{{ !empty($doc['payment_posted']) ? 'Comptabilisé' : 'Non comptabilisé' }}</td>
            </tr>
            @if(!empty($doc['notes']))
            <tr>
                <td class="label">Notes</td>
                <td class="value">{{ $doc['notes'] }}</td>
            </tr>
            @endif
            <tr>
                <td class="label">Montant encaissé</td>
                <td class="value highlight">{{ $fmt($doc['amount']) }} {{ $currency }}</td>
            </tr>
            @if($doc['restant'] !== null)
            <tr>
                <td class="label">Solde restant</td>
                <td class="value">{{ $fmt(max(0, $doc['restant'])) }} {{ $currency }}</td>
            </tr>
            @endif
        </table>
    </div>

    <div class="signatures">
        <table class="sign-table">
            <tr>
                <td>
                    <div class="sign-box">
                        <strong>Signature {{ $doc['source'] === 'client' ? 'client' : 'fournisseur' }}</strong>
                        Nom :<br><br>
                        Date :<br><br>
                        Signature :
                    </div>
                </td>
                <td>
                    <div class="sign-box">
                        <strong>Signature pour {{ $company->name }}</strong>
                        Nom :<br><br>
                        Date :<br><br>
                        Cachet / Signature :
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="footer">
        Ce reçu atteste du paiement indiqué et libère le débiteur à concurrence du montant versé.
        <br>Document généré par FIDUCIA ERP le {{ now()->format('d/m/Y à H:i') }}.
        @if(!empty($doc['trace_url']))<br>Traçabilité : {{ $doc['trace_url'] }}@endif
    </div>
</div>
</body>
</html>

