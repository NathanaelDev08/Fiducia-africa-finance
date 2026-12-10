<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Déclaration ITS {{ $periodLabel }}</title>
    <style>
        @page { size: A4 portrait; margin: 8mm 9mm; }
        * { box-sizing: border-box; }
        @include('documents.partials.pdf-brand-styles')
        body { margin: 0; color: #24221d; font-family: Helvetica, Arial, sans-serif; font-size: 7px; line-height: 1.16; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .gov-header { margin: 2px 0 4px; }
        .gov-header td { border: 0; vertical-align: middle; }
        .gov-logo { text-align: left; }
        .dgi-logo { display: block; width: 82px; height: 83px; object-fit: contain; }
        .gov { text-align: center; font-size: 7px; line-height: 1.1; }
        .gov strong { display: block; font-size: 8px; }
        .brand-row { margin-bottom: 4px; border-bottom: 1px solid #1a3a6a; }
        .brand-row td { padding: 2px 3px; border: 0; vertical-align: middle; }
        .brand-logo { width: 23px; height: 23px; object-fit: contain; }
        .brand-name { color: #1a3a6a; font-size: 7px; font-weight: bold; }
        .brand-note { color: #666; text-align: right; font-size: 6px; }
        .title { margin: 7px 0 2px; color: #1a3a6a; text-align: center; font-size: 11px; font-weight: bold; }
        .legal { margin-bottom: 6px; color: #555; text-align: center; font-size: 6.5px; }
        .period td { padding: 3px 4px; border: 1px solid #aaa; }
        .section { margin: 5px 0 2px; padding: 3px 4px; background: #f28c00; color: #fff; font-size: 8px; font-weight: bold; }
        .subsection { margin: 4px 0 2px; padding: 3px 4px; background: #c4e8d0; color: #15291c; font-size: 7.5px; font-weight: bold; }
        th, td { padding: 2.5px 3px; border: 1px solid #999; vertical-align: middle; }
        th { background: #f3f5f8; font-weight: bold; text-align: center; }
        .identity td { height: 23px; vertical-align: top; }
        .field-label { display: block; color: #555; font-size: 6px; }
        .field-value { display: block; min-height: 8px; margin-top: 2px; font-weight: bold; }
        .num { width: 6%; text-align: center; }
        .amount { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .total td { font-weight: bold; }
        .notes { margin-top: 3px; font-size: 6px; line-height: 1.2; }
        .notes div { margin: 1px 0; }
        .page-break { page-break-before: always; }
        .page-title { margin: 0 0 4px; padding-bottom: 3px; border-bottom: 1px solid #999; color: #1a3a6a; font-size: 8px; font-weight: bold; }
        .total-due { margin-top: 6px; font-size: 9px; }
        .declaration { margin-top: 8px; }
        .signatures td { height: 35px; vertical-align: bottom; }
        .footer { margin-top: 6px; color: #555; text-align: center; font-size: 6px; }
    </style>
</head>
<body>
@php
    $field = fn ($key) => $itsFields[$key] ?? null;
    $amount = fn ($key) => $field($key) === null || $field($key) === '' ? '0' : number_format((float) $field($key), 0, ',', ' ');
    $text = fn ($key) => $field($key) ?? '';
    $percentage = function ($key) use ($field) {
        if ($field($key) === null || $field($key) === '') {
            return '0%';
        }

        if ($key === 'training_rate' && (float) $field($key) === 0.0) {
            return '00%';
        }

        $precision = in_array($key, ['ce_agricultural_rate', 'forest_rate'], true) ? 0 : 2;

        return number_format((float) $field($key), $precision, ',', ' ') . '%';
    };
    $currency = ($company->currency ?? 'XOF') === 'XOF' ? 'FCFA' : ($company->currency ?? 'XOF');
@endphp

<table class="brand-row">
    <tr>
        <td style="width: 28px">
            @if ($brandLogo)
                <img class="brand-logo" src="{{ $brandLogo }}" alt="Logo {{ $company->name }}">
            @else
                <span class="brand-name">{{ mb_strtoupper(mb_substr($company->name, 0, 2)) }}</span>
            @endif
        </td>
        <td class="brand-name">{{ $company->name }}</td>
        <td class="brand-note">Document préparatoire généré par FIDUCIA Africa</td>
    </tr>
</table>
<table class="gov-header">
    <tr>
        <td class="gov-logo" style="width: 18%">
            <img class="dgi-logo" src="{{ public_path('images/dgi-logo.png') }}" alt="Logo de la Direction Générale des Impôts">
        </td>
        <td class="gov" style="width: 64%">
            <strong>RÉPUBLIQUE DE CÔTE D’IVOIRE</strong>
            Union – Discipline – Travail<br>
            MINISTÈRE DE L’ÉCONOMIE,<br>DES FINANCES ET DU BUDGET<br>
            DIRECTION GÉNÉRALE DES IMPÔTS
        </td>
        <td style="width: 18%"></td>
    </tr>
</table>
<h1 class="title">DÉCLARATION DES IMPÔTS SUR LES TRAITEMENTS,<br>SALAIRES ET CONTRIBUTIONS ANNEXES</h1>
<div class="legal">(Article 115 et suivants du CGI ; ordonnance n° 2023-719 du 13 septembre 2023)</div>
<table class="period">
    <tr>
        <td style="width: 50%"><strong>Période d’imposition :</strong> {{ $periodLabel }}</td>
        <td style="width: 50%"><strong>Service d’assiette des impôts :</strong> {{ $text('tax_service') }}</td>
    </tr>
</table>

<div class="section">01 — IDENTIFICATION DU CONTRIBUABLE</div>
<table class="identity">
    <tr><td colspan="3"><span class="field-label">Raison sociale :</span><span class="field-value">{{ $text('company_name') }}</span></td></tr>
    <tr>
        <td style="width: 28%"><span class="field-label">NCC :</span><span class="field-value">{{ $text('ncc') }}</span></td>
        <td colspan="2"><span class="field-label">Objet ou activité :</span><span class="field-value">{{ $text('activity') }}</span></td>
    </tr>
    <tr>
        <td colspan="2"><span class="field-label">Localisation :</span><span class="field-value">{{ $text('location') }}</span></td>
        <td style="width: 28%"><span class="field-label">Téléphone :</span><span class="field-value">{{ $text('phone') }}</span></td>
    </tr>
    <tr>
        <td colspan="2"><span class="field-label">Adresse :</span><span class="field-value">{{ $text('address') }}</span></td>
        <td><span class="field-label">Cellulaire :</span><span class="field-value">{{ $text('mobile') }}</span></td>
    </tr>
    <tr>
        <td colspan="2"><span class="field-label">Ville :</span><span class="field-value">{{ $text('city') }}</span></td>
        <td><span class="field-label">Sigle :</span><span class="field-value">{{ $text('acronym') }}</span></td>
    </tr>
    <tr>
        <td colspan="2"><span class="field-label">Réf. cadastrales — Section :</span><span class="field-value">{{ $text('cadastral_section') }}</span></td>
        <td><span class="field-label">Parcelle :</span><span class="field-value">{{ $text('cadastral_plot') }}</span></td>
    </tr>
</table>

<div class="section">02 — DÉTERMINATION DE L’ASSIETTE</div>
<table>
    <thead><tr><th class="num">N°</th><th>Revenus bruts</th><th>Montant brut ({{ $currency }})</th><th>Effectif</th></tr></thead>
    <tbody>
        <tr><td class="num">1</td><td>Rémunérations versées</td><td class="amount">{{ $amount('salary_amount') }}</td><td class="amount">{{ $amount('salary_headcount') }}</td></tr>
        <tr><td class="num">2</td><td>Avantages en nature (évaluation)</td><td class="amount">{{ $amount('benefits_amount') }}</td><td class="amount">{{ $amount('benefits_headcount') }}</td></tr>
        <tr><td class="num">3</td><td>Autres (à préciser) : {{ $text('other_income_label') }}</td><td class="amount">{{ $amount('other_income_amount') }}</td><td class="amount">{{ $amount('other_income_headcount') }}</td></tr>
        <tr class="total"><td class="num">4</td><td>BASE BRUTE<sup>1</sup></td><td class="amount">{{ $amount('gross_base') }}</td><td></td></tr>
    </tbody>
</table>
<table style="margin-top: 3px">
    <thead><tr><th class="num">N°</th><th>Revenus non imposables</th><th>ITS<sup>4</sup> ({{ $currency }})</th><th>Contribution Employeur<sup>5</sup> ({{ $currency }})</th></tr></thead>
    <tbody>
        <tr><td class="num">5</td><td>Indemnités / Avantages non imposables<sup>2</sup></td><td class="amount">{{ $amount('non_taxable_allowances_its') }}</td><td class="amount">{{ $amount('non_taxable_allowances_employer') }}</td></tr>
        <tr><td class="num">6</td><td>Rémunérations versées dans le cadre de la création d’emploi<sup>3</sup></td><td class="amount">{{ $amount('job_creation_its') }}</td><td class="amount">{{ $amount('job_creation_employer') }}</td></tr>
        <tr class="total"><td class="num">7</td><td>Montant total des revenus non imposables</td><td class="amount">{{ $amount('non_taxable_total_its') }}</td><td class="amount">{{ $amount('non_taxable_total_employer') }}</td></tr>
        <tr class="total"><td class="num">8</td><td>RÉMUNÉRATION TOTALE BRUTE IMPOSABLE (8)=(4)-(7)</td><td class="amount">{{ $amount('taxable_total_its') }}</td><td class="amount">{{ $amount('taxable_total_employer') }}</td></tr>
    </tbody>
</table>
<div class="notes">
    <div>(1) Coût de revient des salariés. (2) Revenus non imposables notamment les indemnités de départ, de stage (Art. 116 du CGI), etc.</div>
    <div>(3) Revenus versés dans le cadre de la création d’emploi (Art. 136 du CGI). (4) Art. 115 du CGI. (5) Art. 134 du CGI.</div>
    <div>NB : Les salariés des entreprises agricoles, agro-industrielles et assimilées prévus par l’article 147 du Code général des Impôts sont exonérés de l’impôt sur les traitements et salaires.</div>
</div>

<div class="section">03 — DÉTERMINATION DES IMPÔTS ET TAXES</div>
<div class="subsection">03-1 — IMPÔTS SUR LES TRAITEMENTS ET SALAIRES À LA CHARGE DES SALARIÉS</div>
<table>
    <thead><tr><th class="num">N°</th><th>Nature des impôts</th><th>Montant ({{ $currency }})</th></tr></thead>
    <tbody>
        <tr><td class="num">9</td><td>Montant impôt brut<sup>6</sup></td><td class="amount">{{ $amount('gross_income_tax') }}</td></tr>
        <tr><td class="num">10</td><td>Retenue d’impôt pour charges de famille<sup>7</sup> (RICF)</td><td class="amount">{{ $amount('family_tax_reduction') }}</td></tr>
        <tr class="total"><td class="num">11</td><td>Montant total de l’impôt net à payer<sup>8</sup> (11)=(9)-(10)</td><td class="amount">{{ $amount('net_income_tax') }}</td></tr>
    </tbody>
</table>
<div class="notes">
    <div>(6) Après application du barème d’imposition progressive par tranche de salaires, joint en annexe. (7) Après application de la Réduction d’Impôt pour Charges de Famille (RICF), suivant le barème joint en annexe.</div>
    <div>(8) Le montant de l’impôt sur les traitements et salaires correspond au cumul des retenues effectuées sur chaque traitement et/ou salaire conformément aux barèmes progressifs et RICF joints en annexe.</div>
    <div>N.B. : Pour la main-d’œuvre occasionnelle, application des barèmes journaliers joints en annexe. Les salariés des entreprises agricoles, agro-industrielles et assimilées prévues par l’article 147 du CGI sont exonérés.</div>
</div>
<div class="footer">Document préparatoire FIDUCIA Africa — les champs non renseignés restent vides et doivent être vérifiés avant dépôt.</div>

<div class="subsection">03-2 — CONTRIBUTIONS EMPLOYEUR</div>
<table>
    <thead><tr><th class="num">N°</th><th>Nature des impôts</th><th>Catégorie de salariés</th><th>Effectifs</th><th>Revenu brut imposable ({{ $currency }})</th><th>Taux</th><th>Montant ({{ $currency }})</th></tr></thead>
    <tbody>
        <tr><td class="num">12</td><td rowspan="3">Contribution Employeur (CE)</td><td>Personnel local (Régime général)</td><td class="amount">{{ $amount('ce_local_headcount') }}</td><td class="amount">{{ $amount('ce_local_base') }}</td><td class="amount">{{ $percentage('ce_local_rate') }}</td><td class="amount">{{ $amount('ce_local_amount') }}</td></tr>
        <tr><td class="num">13</td><td>Personnel expatrié (Régime général)</td><td class="amount">{{ $amount('ce_expat_headcount') }}</td><td class="amount">{{ $amount('ce_expat_base') }}</td><td class="amount">{{ $percentage('ce_expat_rate') }}</td><td class="amount">{{ $amount('ce_expat_amount') }}</td></tr>
        <tr><td class="num">14</td><td>Régime agricole<sup>9</sup></td><td class="amount">{{ $amount('ce_agricultural_headcount') }}</td><td class="amount">{{ $amount('ce_agricultural_base') }}</td><td class="amount">{{ $percentage('ce_agricultural_rate') }}</td><td class="amount">{{ $amount('ce_agricultural_amount') }}</td></tr>
        <tr><td class="num">15</td><td rowspan="2">CN<sup>10</sup></td><td>Personnel local (Régime général)</td><td class="amount">{{ $amount('cn_local_headcount') }}</td><td class="amount">{{ $amount('cn_local_base') }}</td><td class="amount">{{ $percentage('cn_local_rate') }}</td><td class="amount">{{ $amount('cn_local_amount') }}</td></tr>
        <tr><td class="num">16</td><td>Personnel expatrié (Régime général)</td><td class="amount">{{ $amount('cn_expat_headcount') }}</td><td class="amount">{{ $amount('cn_expat_base') }}</td><td class="amount">{{ $percentage('cn_expat_rate') }}</td><td class="amount">{{ $amount('cn_expat_amount') }}</td></tr>
        <tr class="total"><td class="num">17</td><td colspan="5">TOTAL DES CONTRIBUTIONS À LA CHARGE DE L’EMPLOYEUR<sup>11</sup></td><td class="amount">{{ $amount('employer_contributions_total') }}</td></tr>
    </tbody>
</table>
<div class="notes">
    <div>(9) Entreprises agricoles, agro-industrielles et assimilées (Art. 147 du Code général des Impôts).</div>
    <div>(10) Contribution nationale pour le développement économique, culturel et social de la nation (Art. 146 CGI).</div>
    <div>(11) Pour le calcul de la contribution employeur, taux de 2,8 % appliqué à la base brute imposable à l’ITS.</div>
    <div>N.B. : La déclaration de la taxe d’apprentissage et de la taxe additionnelle à la formation continue doit être jointe.</div>
</div>

<div class="page-break">
    <h2 class="page-title">DÉCLARATION ITS — {{ $periodLabel }}</h2>
    <div class="subsection">03-3 — RETENUE SPÉCIFIQUE DU RÉGIME FORESTIER EN CAS DE FERMAGE</div>
    <table>
        <thead><tr><th class="num">N°</th><th>Nature de l’impôt</th><th>Revenu brut imposable ({{ $currency }})</th><th>Taux</th><th>Montant ({{ $currency }})</th></tr></thead>
        <tbody><tr><td class="num">18</td><td>Retenue sur le revenu des exploitants forestiers à titre de fermage</td><td class="amount">{{ $amount('forest_income_base') }}</td><td class="amount">{{ $percentage('forest_rate') }}</td><td class="amount">{{ $amount('forest_amount') }}</td></tr></tbody>
    </table>

    <div class="subsection">03-4 — E-TAXE D’APPRENTISSAGE ET TAXE ADDITIONNELLE À LA FORMATION PROFESSIONNELLE CONTINUE</div>
    <table>
        <thead><tr><th class="num">N°</th><th>Nature des taxes</th><th>Rémunérations brutes totales ({{ $currency }})</th><th>Taux</th><th>Montant mensuel ({{ $currency }})</th></tr></thead>
        <tbody>
            <tr><td class="num">19</td><td>Taxe d’apprentissage (TA)<sup>12</sup></td><td class="amount">{{ $amount('apprenticeship_base') }}</td><td class="amount">{{ $percentage('apprenticeship_rate') }}</td><td class="amount">{{ $amount('apprenticeship_amount') }}</td></tr>
            <tr><td class="num">20</td><td>Taxe à la formation professionnelle continue (TFPC)<sup>13</sup></td><td class="amount">{{ $amount('training_base') }}</td><td class="amount">{{ $percentage('training_rate') }}</td><td class="amount">{{ $amount('training_amount') }}</td></tr>
            <tr class="total"><td class="num">21</td><td colspan="3">MONTANT TOTAL FDFP</td><td class="amount">{{ $amount('fdfp_total') }}</td></tr>
        </tbody>
    </table>
    <div class="notes">
        <div>(12) Le taux de la TA est de 0,5 %. Il est appliqué à ce taux un abattement de 20 %.</div>
        <div>(13) Le taux annuel de la TFPC est de 1,5 %. Il est appliqué à ce taux un abattement de 20 %. La moitié de ce taux peut être utilisée pour les déclarations mensuelles avec une régularisation en fin d’exercice.</div>
    </div>

    <div class="subsection">03-5 — CRÉDIT D’IMPÔT POUR CRÉATION D’EMPLOIS MICRO / TEE (Art. 111 - CGI)</div>
    <table>
        <thead><tr><th class="num">N°</th><th>Catégorie de salariés</th><th>Nombre d’emploi créé</th><th>Montant ({{ $currency }})</th></tr></thead>
        <tbody>
            <tr><td class="num">22</td><td>Crédit d’impôt imputable (Contrat à durée déterminée)<sup>14</sup></td><td class="amount">{{ $amount('credit_cdd_jobs') }}</td><td class="amount">{{ $amount('credit_cdd_amount') }}</td></tr>
            <tr><td class="num">23</td><td>Crédit d’impôt imputable (Contrat à durée indéterminée)<sup>14</sup></td><td class="amount">{{ $amount('credit_cdi_jobs') }}</td><td class="amount">{{ $amount('credit_cdi_amount') }}</td></tr>
            <tr class="total"><td class="num">24</td><td colspan="2">TOTAL CRÉDIT D’IMPÔT</td><td class="amount">{{ $amount('credit_total') }}</td></tr>
        </tbody>
    </table>
    <div class="notes">(14) Crédit d’impôt imputable à justifier.</div>

    <div class="subsection">03-6 — RÉGULARISATION</div>
    <table>
        <thead><tr><th class="num">N°</th><th>Impôts sur les salaires des salariés (ITS salariés)</th><th>Contribution employeur (CE)</th><th>Contribution nationale à la charge de l’employeur (CN)</th><th>Total régularisation</th></tr></thead>
        <tbody><tr><td class="num">25</td><td class="amount">{{ $amount('regularization_its') }}</td><td class="amount">{{ $amount('regularization_ce') }}</td><td class="amount">{{ $amount('regularization_cn') }}</td><td class="amount">{{ $amount('regularization_total') }}</td></tr></tbody>
    </table>

    <table class="total-due">
        <tr class="total"><td>MONTANT TOTAL À PAYER</td><td class="amount" style="width: 30%">{{ $amount('total_payable') }}</td></tr>
        <tr class="total"><td>MONTANT À REPORTER</td><td class="amount">{{ $amount('amount_to_carry_forward') }}</td></tr>
    </table>
    <div class="declaration">Déclaration transmise par :</div>
    <table class="signatures">
        <tr>
            <td style="width: 50%">Nom et prénoms : {{ $text('declarant_name') }}<br>Qualité : {{ $text('declarant_title') }}<br>Fait à : {{ $text('declaration_place') }} — Date : {{ $text('declaration_date') }}</td>
            <td style="width: 50%">Signature et cachet du déclarant</td>
        </tr>
    </table>
    <div class="notes">Référence DGI (après dépôt) : {{ $text('dgi_reference') }}</div>
    <div class="footer">Document préparatoire généré par FIDUCIA Africa — vérifier les valeurs et références avant tout dépôt officiel.</div>
</div>
</body>
</html>
