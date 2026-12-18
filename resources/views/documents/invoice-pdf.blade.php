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
    $fdate = fn($d) => $d ? \Carbon\Carbon::parse($d)->format('d/m/Y') : '—';
    $currencyCode = $company->currency ?? 'XOF';
    $fmt = function ($value) use ($currencyCode) {
        $amount = (float) $value;
        $precision = strtoupper($currencyCode) === 'XOF' && abs($amount - round($amount)) < 0.005 ? 0 : 2;

        return number_format($amount, $precision, ',', ' ');
    };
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
                @if(!empty($doc['party']['code']))
                <tr>
                    <td class="label">Code tiers</td>
                    <td class="value">{{ $doc['party']['code'] }}</td>
                </tr>
                @endif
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
                @if(!empty($doc['party']['account_number']))
                <tr>
                    <td class="label">Compte tiers</td>
                    <td class="value">{{ $doc['party']['account_number'] }}</td>
                </tr>
                @endif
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
                    <td>
                        {{ $item['label'] }}
                        @if(!empty($item['code']) || !empty($item['warehouse']) || !empty($item['lot']))
                            <div style="margin-top:3px; font-size:8px; color:#64748b;">
                                @if(!empty($item['code'])) Réf. article : {{ $item['code'] }} @endif
                                @if(!empty($item['warehouse'])) · Entrepôt : {{ $item['warehouse'] }} @endif
                                @if(!empty($item['lot'])) · Lot : {{ $item['lot'] }} @endif
                            </div>
                        @endif
                    </td>
                    <td style="text-align:center;">{{ $item['qty'] }}</td>
                    <td style="text-align:right;">{{ $fmt($item['pu']) }}</td>
                    <td style="text-align:center;">{{ rtrim(rtrim(number_format((float) $item['tax'], 2, ',', ' '), '0'), ',') }}%</td>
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

    @if(!empty($doc['accounting_entry']) || !empty($doc['payments']) || !empty($doc['attachments']) || !empty($doc['credit_notes']) || !empty($doc['notes']))
    <div class="section" style="margin-top:10px;">
        <div class="section-title">Informations liées</div>
        <table class="card">
            @if(!empty($doc['accounting_entry']))
            <tr>
                <td class="label">Écriture comptable</td>
                <td class="value">{{ $doc['accounting_entry']['reference'] }} — {{ strtoupper($doc['accounting_entry']['status'] ?? '') }} — {{ $fdate($doc['accounting_entry']['entry_date']) }}</td>
            </tr>
            @endif
            @if(!empty($doc['approval_status']))
            <tr>
                <td class="label">État du workflow</td>
                <td class="value">{{ strtoupper($doc['approval_status']) }}@if(!empty($doc['validated_at'])) · validé le {{ $fdate($doc['validated_at']) }}@endif</td>
            </tr>
            @endif
            @foreach($doc['payments'] as $payment)
            <tr>
                <td class="label">Paiement {{ $payment['reference'] }}</td>
                <td class="value">{{ $fdate($payment['date']) }} · {{ $payment['method'] }} · {{ $fmt($payment['amount']) }} {{ $currency }} · {{ $payment['posted'] ? 'Comptabilisé' : 'Non comptabilisé' }}</td>
            </tr>
            @endforeach
            @foreach($doc['credit_notes'] as $credit)
            <tr>
                <td class="label">Avoir lié</td>
                <td class="value">{{ $credit['reference'] }} · {{ $fdate($credit['date']) }} · {{ $fmt($credit['amount']) }} {{ $currency }} · {{ strtoupper($credit['status']) }}</td>
            </tr>
            @endforeach
            @foreach($doc['attachments'] as $attachment)
            <tr>
                <td class="label">Pièce jointe</td>
                <td class="value">{{ $attachment['name'] }}{{ $attachment['type'] ? ' · ' . $attachment['type'] : '' }}</td>
            </tr>
            @endforeach
            @if(!empty($doc['notes']))
            <tr>
                <td class="label">Notes</td>
                <td class="value">{{ $doc['notes'] }}</td>
            </tr>
            @endif
        </table>
    </div>
    @endif

    @if(!empty($doc['notes']))
    <div class="section" style="margin-top:10px;">
        <div class="section-title">Notes et conditions</div>
        <table class="card"><tr><td class="value">{{ $doc['notes'] }}</td></tr></table>
    </div>
    @endif

    @if(!empty($doc['signature_name']) || !empty($doc['signed_at']))
    <div class="section" style="margin-top:10px;">
        <div class="section-title">Validation numérique</div>
        <table class="card">
            <tr><td class="label">Signataire</td><td class="value">{{ $doc['signature_name'] ?: '—' }}</td></tr>
            <tr><td class="label">Signé le</td><td class="value">{{ $doc['signed_at'] ? $fdate($doc['signed_at']) : '—' }}</td></tr>
            @if(!empty($doc['signature_data']))
            <tr><td class="label">Signature</td><td class="value"><img src="{{ $doc['signature_data'] }}" style="width:90mm; height:25mm; object-fit:contain;"></td></tr>
            @endif
        </table>
    </div>
    @endif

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
        @if(!empty($doc['trace_url']))<br>Traçabilité : {{ $doc['trace_url'] }}@endif
    </div>
</div>
</body>
</html>
