<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Bulletin de paie</title>
    <style>
        @page { size: A4 portrait; margin: 9mm; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            color: #24221d;
            font-family: Helvetica, Arial, sans-serif;
            font-size: 9.5px;
            line-height: 1.35;
        }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td, th { vertical-align: middle; }
        .right { text-align: right; }
        .muted { color: #716e66; }
        .header td { vertical-align: top; }
        .logo-cell { width: 48px; padding-right: 10px; }
        .logo { width: 40px; height: 40px; object-fit: contain; }
        .company-cell { width: 64%; }
        .company-name { font-size: 14px; font-weight: bold; }
        .company-details { margin-top: 4px; color: #68655e; font-size: 8px; line-height: 1.5; }
        .title-cell { text-align: right; }
        .document-title { font-size: 14px; font-weight: bold; white-space: nowrap; }
        .period { display: inline-block; margin-top: 4px; padding: 3px 8px; border-radius: 9px; background: #f0eee8; color: #655f50; font-size: 8px; text-transform: uppercase; }
        .header-rule { margin: 8px 0; border-top: 2px solid #25231e; }
        .employee-card { margin-bottom: 9px; border: 1px solid #ddd9ce; border-radius: 7px; padding: 2px 6px; }
        .employee-card td { padding: 5px 4px; border-bottom: 1px solid #eeece6; }
        .employee-card tr:last-child td { border-bottom: 0; }
        .employee-card .field-label { width: 18%; color: #77736a; font-size: 8px; }
        .employee-card .field-value { width: 32%; font-size: 9px; font-weight: bold; text-align: right; }
        .salary-table { margin-top: 8px; }
        .salary-table th {
            padding: 6px 6px;
            background: #24221d;
            color: #fff;
            font-size: 7.5px;
            text-align: left;
            text-transform: uppercase;
        }
        .salary-table th:nth-child(n+2) { text-align: right; }
        .salary-table td { padding: 3px 6px; border-bottom: 1px solid #eceae4; }
        .salary-table .section td { padding: 5px 6px; background: #f2f0ea; font-size: 8px; font-weight: bold; text-transform: uppercase; }
        .salary-table .amount { text-align: right; font-family: "DejaVu Sans Mono", monospace; font-size: 8.5px; }
        .salary-table .total td { border-top: 1.5px solid #302d26; border-bottom: 1px solid #bcb8ae; font-weight: bold; }
        .leave-card { margin-top: 9px; padding: 8px 9px; border: 1px solid #e7d4a9; border-radius: 8px; background: #fbf5e7; }
        .leave-grid td { width: 25%; text-align: center; }
        .leave-label { color: #9b8351; font-size: 7px; font-weight: bold; text-transform: uppercase; }
        .leave-value { margin-top: 2px; color: #5e4d2c; font-size: 11px; font-weight: bold; }
        .summary-row { margin-top: 9px; }
        .summary-row td { width: 50%; vertical-align: top; }
        .summary-row td:first-child { padding-right: 5px; }
        .summary-row td:last-child { padding-left: 5px; }
        .panel { border: 1px solid #ddd9ce; border-radius: 7px; overflow: hidden; }
        .panel-title { padding: 6px 7px; background: #f2f0ea; font-size: 8px; font-weight: bold; text-transform: uppercase; }
        .panel table td { padding: 5px 7px; border-bottom: 1px solid #eeece6; }
        .panel table tr:last-child td { border-bottom: 0; }
        .panel .panel-amount { text-align: right; font-family: "DejaVu Sans Mono", monospace; font-size: 8px; }
        .employer-panel { margin-top: 9px; }
        .employer-table td { padding: 4px 7px; border-bottom: 1px solid #eeece6; }
        .employer-table td:nth-child(even) { text-align: right; font-family: "DejaVu Sans Mono", monospace; font-size: 8px; }
        .net-box { margin-top: 9px; padding: 11px 12px; border: 2px solid #302d26; border-radius: 10px; }
        .net-box td:first-child { font-size: 12px; font-weight: bold; letter-spacing: 1px; }
        .net-amount { text-align: right; font-size: 20px; font-weight: bold; white-space: nowrap; }
        .net-currency { font-size: 11px; }
        .signatures { margin-top: 13px; }
        .signatures td { width: 50%; height: 50px; vertical-align: bottom; }
        .signature-right { text-align: right; }
        .signature-rule { margin-top: 12px; border-top: 1px solid #d5d2c9; }
        .footer { margin-top: 6px; color: #77736a; font-size: 7.5px; text-align: center; font-style: italic; }
    </style>
</head>
<body>
@php
    $fmt = fn ($value) => number_format((float) $value, 0, ',', ' ');
    $fmtRate = fn ($value) => $value === null ? '—' : number_format((float) $value, 2, ',', ' ') . '%';
    $fmtDays = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, ',', ' '), '0'), ',');
    $fdate = fn ($date) => $date ? \Carbon\Carbon::parse($date)->format('d/m/Y') : '—';
    $currency = $company->currency ?? 'XOF';
    $currencyLabel = $currency === 'XOF' ? 'FCFA' : $currency;
    $periodLabel = $payRun?->period_end
        ? mb_strtoupper(\Carbon\Carbon::parse($payRun->period_end)->locale('fr')->translatedFormat('F Y'))
        : 'PÉRIODE DE PAIE';
    $paymentMethods = [
        'bank' => 'Virement bancaire',
        'mobile_money' => 'Mobile money',
        'cash' => 'Espèces',
        'check' => 'Chèque',
    ];
    $paymentLabel = $paymentMethods[$employee->payment_method ?? ''] ?? ($employee->payment_method ?: '—');
    $civilities = [
        'single' => 'Célibataire',
        'married' => 'Marié(e)',
        'divorced' => 'Divorcé(e)',
        'widowed' => 'Veuf(ve)',
    ];
    $civility = $civilities[$employee->marital_status ?? ''] ?? '—';
    $seniorityLabel = $seniority
        ? $seniority['years'] . ' an(s) et ' . $seniority['months'] . ' mois'
        : '—';
    $taxPartsLabel = rtrim(rtrim(number_format((float) $taxParts, 1, ',', ' '), '0'), ',');
    $earnings = $payslip->items->where('type', 'earning')->sortBy('display_order');
    $employeeLines = $payslip->items
        ->whereIn('type', ['employee_contribution', 'tax', 'deduction'])
        ->sortBy('display_order');
    $employerLines = $payslip->items->where('type', 'employer_contribution')->sortBy('display_order');
    $hasBaseSalaryItem = $earnings->contains(
        fn ($item) => $item->payItem?->base_type === 'base_salary'
            || (
                (float) $item->amount === (float) $payslip->base_salary
                && str_contains(mb_strtolower($item->name), 'salaire de base')
            )
    );
    $categorySalary = $contract?->salaire_categoriel;
    $sursalaire = $contract?->sursalaire;
    $hasValidSalarySplit = ! $hasBaseSalaryItem
        && ($categorySalary !== null || $sursalaire !== null)
        && abs((float) $categorySalary + (float) $sursalaire - (float) $payslip->base_salary) < 0.01;
    $earningRows = [];
    if (! $hasBaseSalaryItem && (float) $payslip->base_salary > 0) {
        if ($hasValidSalarySplit) {
            if ((float) $categorySalary > 0) {
                $earningRows[] = ['label' => 'Salaire catégoriel', 'base' => null, 'rate' => null, 'amount' => $categorySalary];
            }
            if ((float) $sursalaire > 0) {
                $earningRows[] = ['label' => 'Sursalaire', 'base' => null, 'rate' => null, 'amount' => $sursalaire];
            }
        } else {
            $earningRows[] = ['label' => 'Salaire de base', 'base' => null, 'rate' => null, 'amount' => $payslip->base_salary];
        }
    }
    foreach ($earnings as $item) {
        $earningRows[] = [
            'label' => $item->name,
            'base' => $item->rate !== null ? $item->base_amount : null,
            'rate' => $item->rate,
            'amount' => $item->amount,
        ];
    }
    $nonTaxableEarnings = $earnings
        ->filter(fn ($item) => $item->payItem && ! $item->payItem->is_taxable)
        ->sum('amount');
    $employerRows = $employerLines->values()->chunk(2);
@endphp

<table class="header">
    <tr>
        @if ($companyLogo)
            <td class="logo-cell"><img class="logo" src="{{ $companyLogo }}" alt="Logo"></td>
        @endif
        <td class="company-cell">
            <div class="company-name">{{ mb_strtoupper($company->name) }}</div>
            <div class="company-details">
                @if ($company->social_id) N° CNPS employeur : {{ $company->social_id }} @endif
                @if ($company->ncc) &middot; NCC : {{ $company->ncc }} @endif
                @if ($company->phone) &middot; Tél. : {{ $company->phone }} @endif
                @if ($company->address) <br>{{ $company->address }} @endif
                @if ($company->rccm) <br>RCCM : {{ $company->rccm }} @endif
            </div>
        </td>
        <td class="title-cell">
            <div class="document-title">BULLETIN DE PAIE</div>
            <span class="period">{{ $periodLabel }}</span>
        </td>
    </tr>
</table>

<div class="header-rule"></div>

<table class="employee-card">
    <tr>
        <td class="field-label">Nom &amp; prénoms</td>
        <td class="field-value">{{ mb_strtoupper($employee->last_name . ' ' . $employee->first_name) }}</td>
        <td class="field-label">Matricule</td>
        <td class="field-value">{{ $employee->matricule ?: '—' }}</td>
    </tr>
    <tr>
        <td class="field-label">Fonction</td>
        <td class="field-value">{{ mb_strtoupper($employee->position?->name ?? '—') }}</td>
        <td class="field-label">N° CNPS salarié</td>
        <td class="field-value">{{ $employee->cnps_number ?: '—' }}</td>
    </tr>
    <tr>
        <td class="field-label">Catégorie</td>
        <td class="field-value">{{ $employee->professional_category ?: '—' }}</td>
        <td class="field-label">Date d'entrée</td>
        <td class="field-value">{{ $fdate($employee->hire_date) }}</td>
    </tr>
    <tr>
        <td class="field-label">Ancienneté / expérience</td>
        <td class="field-value">{{ $seniorityLabel }}</td>
        <td class="field-label">Situation / parts</td>
        <td class="field-value">{{ mb_strtoupper($civility) }} · {{ $taxPartsLabel }} part(s)</td>
    </tr>
    <tr>
        <td class="field-label">Mode de règlement</td>
        <td class="field-value">{{ mb_strtoupper($paymentLabel) }}</td>
        <td class="field-label">Contrat</td>
        <td class="field-value">{{ $contract?->contractType?->name ?? '—' }}</td>
    </tr>
</table>

<table class="salary-table">
    <colgroup>
        <col style="width: 52%">
        <col style="width: 17%">
        <col style="width: 11%">
        <col style="width: 20%">
    </colgroup>
    <thead>
        <tr>
            <th>Libellé</th>
            <th class="right">Base</th>
            <th class="right">Taux</th>
            <th class="right">Montant</th>
        </tr>
    </thead>
    <tbody>
        <tr class="section"><td colspan="4">Éléments de rémunération</td></tr>
        @forelse ($earningRows as $row)
            <tr>
                <td>{{ $row['label'] }}</td>
                <td class="amount">{{ $row['base'] !== null ? $fmt($row['base']) : '' }}</td>
                <td class="amount">{{ $row['rate'] !== null ? $fmtRate($row['rate']) : '' }}</td>
                <td class="amount">{{ $fmt($row['amount']) }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="muted">Aucun élément de rémunération enregistré.</td></tr>
        @endforelse
        <tr class="total">
            <td colspan="3">Total brut</td>
            <td class="amount">{{ $fmt($payslip->gross_salary) }}</td>
        </tr>
        <tr class="section"><td colspan="4">Retenues salariales</td></tr>
        @forelse ($employeeLines as $item)
            <tr>
                <td>{{ $item->name }}</td>
                <td class="amount">{{ $item->base_amount !== null ? $fmt($item->base_amount) : '' }}</td>
                <td class="amount">{{ $item->rate !== null ? $fmtRate($item->rate) : '' }}</td>
                <td class="amount">{{ $fmt($item->amount) }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="muted">Aucune retenue salariale enregistrée.</td></tr>
        @endforelse
        <tr class="total">
            <td colspan="3">Total des retenues</td>
            <td class="amount">{{ $fmt($payslip->total_deductions) }}</td>
        </tr>
    </tbody>
</table>

<div class="leave-card">
    <div class="leave-label">Congés payés — état actualisé au {{ $periodLabel }}</div>
    <table class="leave-grid">
        <tr>
            <td><div class="leave-value">{{ $fmtDays($leaveAccrued) }} j</div><div class="leave-label">Acquis année</div></td>
            <td><div class="leave-value">{{ $fmtDays($leaveTakenThisYear) }} {{ (float) $leaveTakenThisYear === 0.0 ? 'jour' : 'j' }}</div><div class="leave-label">Pris année</div></td>
            <td><div class="leave-value">{{ $fmtDays($leaveRemaining) }} j</div><div class="leave-label">Solde disponible</div></td>
            <td><div class="leave-value">{{ $fmtDays($leaveAccrualRate) }} j</div><div class="leave-label">Droit mensuel</div></td>
        </tr>
    </table>
</div>

<table class="summary-row">
    <tr>
        <td>
            <div class="panel">
                <div class="panel-title">Gains non imposables</div>
                <table>
                    <tr><td>Total non imposable</td><td class="panel-amount">{{ $fmt($nonTaxableEarnings) }} {{ $currencyLabel }}</td></tr>
                </table>
            </div>
        </td>
        <td>
            <div class="panel">
                <div class="panel-title">Récapitulatif</div>
                <table>
                    <tr><td>Salaire brut</td><td class="panel-amount">{{ $fmt($payslip->gross_salary) }}</td></tr>
                    <tr><td>Total retenues</td><td class="panel-amount">{{ $fmt($payslip->total_deductions) }}</td></tr>
                    <tr><td>Heures supplémentaires</td><td class="panel-amount">{{ number_format($overtimeHours, 0, ',', ' ') }} h</td></tr>
                </table>
            </div>
        </td>
    </tr>
</table>

<div class="panel employer-panel">
    <div class="panel-title">Charges patronales (employeur)</div>
    <table class="employer-table">
        <colgroup>
            <col style="width: 36%">
            <col style="width: 14%">
            <col style="width: 36%">
            <col style="width: 14%">
        </colgroup>
        <tbody>
            @forelse ($employerRows as $pair)
                <tr>
                    <td>{{ $pair[0]->name }}</td>
                    <td>{{ $fmt($pair[0]->amount) }}</td>
                    @if ($pair->count() > 1)
                        <td>{{ $pair[1]->name }}</td>
                        <td>{{ $fmt($pair[1]->amount) }}</td>
                    @else
                        <td></td>
                        <td></td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="4" class="muted">Aucune charge patronale enregistrée.</td></tr>
            @endforelse
            <tr>
                <td colspan="3"><strong>Total charges patronales</strong></td>
                <td><strong>{{ $fmt($payslip->employer_contributions) }}</strong></td>
            </tr>
        </tbody>
    </table>
</div>

<table class="net-box">
    <tr>
        <td>NET À PAYER</td>
        <td class="net-amount">{{ $fmt($payslip->net_salary) }} <span class="net-currency">{{ $currencyLabel }}</span></td>
    </tr>
</table>

<table class="signatures">
    <tr>
        <td>
            <strong>Signature du salarié</strong><br>
            <span class="muted">Reçu la somme nette de {{ $fmt($payslip->net_salary) }} {{ $currencyLabel }} (lu et approuvé)</span>
        </td>
        <td class="signature-right">
            <span class="muted">Fait le {{ $fdate($payRun?->payment_date) }}</span><br>
            <strong>Signature de l'employeur</strong>
        </td>
    </tr>
</table>

<div class="signature-rule"></div>
<div class="footer">
    Pour faire valoir vos droits, conservez ce bulletin sans limitation de durée.
    — {{ $company->name }}@if($company->rccm) · RCCM {{ $company->rccm }}@endif
</div>
</body>
</html>
