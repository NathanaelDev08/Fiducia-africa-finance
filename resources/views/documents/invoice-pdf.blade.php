<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $doc['title'] }} {{ $doc['number'] }}</title>
    <style>
        * { margin:0; padding:0; box-sizing:border-box; }
        @page { size: A4; margin: 8mm; }
@include('documents.partials.pdf-brand-styles')
        html, body { background: #f4f6f8; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1d1d1d; padding: 0; }
        .page { background: #fff; min-height: 277mm; padding: 10mm; }
        table { border-collapse: collapse; width: 100%; }
        .section-title { font-size: 9.2px; font-weight: 700; color: #1a3a6a; margin-bottom: 6px; }
        .card { border: 1px solid #d1d5db; border-radius: 6px; overflow: hidden; }
        .card th, .card td { padding: 7px 8px; border: 1px solid #e5e7eb; }
        .card th { background: #f8fafc; font-weight: 700; }
        .card td.label { width: 32%; font-weight: 700; color: #1a3a6a; }
        .card td.value { color: #111827; }
        .highlight { background: #f3f6fa; font-weight: 700; color: #1a3a6a; }
        .summary-table td { padding: 7px 8px; border: 1px solid #e5e7eb; }
        .summary-table .label { font-weight: 700; }
        .summary-table .total { background: #1a3a6a; color: #fff; font-weight: 700; }
        .summary-table, .signatures { page-break-inside: avoid; }
        .signatures { width: 100%; margin-top: 10px; border-collapse: separate; border-spacing: 8px 0; }
        .signatures td { width: 50%; vertical-align: top; }
        .sign-box { min-height: 30mm; border: 1px solid #d1d5db; border-radius: 6px; padding: 8px; font-size: 9px; color: #475569; }
        .sign-box strong { display: block; margin-bottom: 6px; color: #111827; }
        .footer { margin-top: 12px; font-size: 8px; color: #64748b; text-align: center; line-height: 1.4; }
    </style>
</head>
<body>
@php
    $fmt = fn($v) => number_format((float)$v, 0, ',', ' ');
    $fdate = fn($d) => $d ? \Carbon\Carbon::parse($d)->format('d/m/Y') : '—';
    $currencyCode = $company->currency ?? 'XOF';
    $currency = $currencyCode === 'XOF' ? 'FCFA' : $currencyCode;
    $isQuote = $doc['title'] === 'DEVIS';
    $isPurchaseOrder = $doc['title'] === 'BON DE COMMANDE';
    $partyTitle = $isQuote ? 'Proposé à' : ($doc['kind'] === 'sale' ? 'Facturé à' : 'Fournisseur');
    $detailsTitle = $isQuote ? 'Détails du devis' : ($isPurchaseOrder ? 'Détails du bon de commande' : 'Détails de la facture');
    $subtitle = $isQuote ? 'Proposition commerciale' : ($isPurchaseOrder ? 'Document de commande fournisseur' : 'Document officiel de facturation');
    $statusLabels = [
        'paid' => 'PAYÉE',
        'pending' => 'EN ATTENTE',
        'overdue' => 'EN RETARD',
        'draft' => 'BROUILLON',
        'sent' => 'ENVOYÉ',
        'accepted' => 'ACCEPTÉ',
        'refused' => 'REFUSÉ',
        'invoiced' => 'FACTURÉ',
        'received' => 'REÇU',
    ];
    $documentMeta = [
        ['label' => 'Réf.', 'value' => $doc['number']],
        ['label' => 'Date', 'value' => $fdate($doc['date'])],
    ];
    if ($doc['due_date']) {
        $documentMeta[] = [
            'label' => $isQuote ? 'Valable jusqu’au' : 'Échéance',
            'value' => $fdate($doc['due_date']),
        ];
    }
    $documentMeta[] = [
        'value' => $statusLabels[$doc['status']] ?? strtoupper($doc['status']),
        'badge' => true,
    ];
@endphp

<div class="page">
    @include('documents.partials.brand-header', [
        'company' => $company,
        'brandLogo' => $brandLogo,
        'documentTitle' => $doc['title'],
        'documentSubtitle' => $subtitle,
        'documentMeta' => $documentMeta,
    ])

    <div class="section" style="margin-bottom:10px;">
        <div class="section-title">{{ $partyTitle }}</div>
        <table class="card">
            <tbody>
                <tr>
                    <td class="label">Nom</td>
                    <td class="value">{{ $doc['party']['name'] ?? '—' }}</td>
                </tr>
                <tr>
                    <td class="label">Adresse</td>
                    <td class="value">{{ $doc['party']['address'] ?? '—' }}</td>
                </tr>
                <tr>
                    <td class="label">Contact</td>
                    <td class="value">{{ $doc['party']['phone'] ?? '—' }}</td>
                </tr>
                <tr>
                    <td class="label">Email</td>
                    <td class="value">{{ $doc['party']['email'] ?? '—' }}</td>
                </tr>
                <tr>
                    <td class="label">N° Fiscal</td>
                    <td class="value">{{ $doc['party']['tax_number'] ?? '—' }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <div class="section" style="margin-bottom:10px;">
        <div class="section-title">{{ $detailsTitle }}</div>
        <table class="card">
            <thead>
                <tr>
                    <th style="width:6%;">#</th>
                    <th style="width:48%;">Désignation</th>
                    <th style="width:10%; text-align:center;">Qté</th>
                    <th style="width:14%; text-align:right;">P.U. HT</th>
                    <th style="width:8%; text-align:center;">TVA</th>
                    <th style="width:14%; text-align:right;">Total HT</th>
                </tr>
            </thead>
            <tbody>
                @foreach($doc['items'] as $i => $item)
                <tr>
                    <td style="text-align:center;">{{ $i + 1 }}</td>
                    <td>{{ $item['label'] }}</td>
                    <td style="text-align:center;">{{ $item['qty'] }}</td>
                    <td style="text-align:right;">{{ $fmt($item['pu']) }}</td>
                    <td style="text-align:center;">{{ number_format((float)$item['tax'], 0) }}%</td>
                    <td style="text-align:right;">{{ $fmt($item['total']) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="section" style="width:50%; margin-left:auto;">
        <table class="summary-table">
            <tr>
                <td class="label">Total HT</td>
                <td class="value" style="text-align:right;">{{ $fmt($doc['total_ht']) }} {{ $currency }}</td>
            </tr>
            <tr>
                <td class="label">TVA</td>
                <td class="value" style="text-align:right;">{{ $fmt($doc['total_tax']) }} {{ $currency }}</td>
            </tr>
            <tr>
                <td class="total">TOTAL TTC</td>
                <td class="total" style="text-align:right;">{{ $fmt($doc['total_ttc']) }} {{ $currency }}</td>
            </tr>
            @if($doc['amount_paid'] > 0)
            <tr>
                <td class="label" style="color:#1a3a6a;">Déjà payé</td>
                <td class="value" style="text-align:right; color:#1a3a6a;">- {{ $fmt($doc['amount_paid']) }} {{ $currency }}</td>
            </tr>
            <tr>
                <td class="label">Restant dû</td>
                <td class="value" style="text-align:right;">{{ $fmt($doc['total_ttc'] - $doc['amount_paid']) }} {{ $currency }}</td>
            </tr>
            @endif
        </table>
    </div>

    <table class="signatures">
        <tr>
            <td>
                <div class="sign-box">
                    <strong>Signature du client</strong>
                    Nom :<br><br>
                    Date :<br><br>
                    Signature :
                </div>
            </td>
            <td>
                <div class="sign-box">
                    <strong>Signature émetteur</strong>
                    Nom :<br><br>
                    Date :<br><br>
                    Cachet / Signature :
                </div>
            </td>
        </tr>
    </table>

    <div class="footer">
        Document généré par FIDUCIA ERP le {{ now()->format('d/m/Y à H:i') }}.
    </div>
</div>
</body>
</html>
