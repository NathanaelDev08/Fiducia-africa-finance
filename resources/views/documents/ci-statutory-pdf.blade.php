<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>États sociaux &amp; fiscaux {{ $report['year'] }} — {{ $company->name }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; }
        h1 { color: #1a3a6a; font-size: 16px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #cbd5e1; padding: 5px; }
        th { background: #f1f5f9; }
        .right { text-align: right; font-family: monospace; }
    </style>
</head>
<body>
    <h1>DISA / CNPS · FDFP · État 301 / ITS — Exercice {{ $report['year'] }} ({{ $company->name }})</h1>
    <p>
        Masse salariale brute : <strong>{{ number_format($report['disa_cnps']['masse_salariale'], 0, ',', ' ') }}</strong> ·
        CNPS patronale : <strong>{{ number_format($report['disa_cnps']['cotisations_patronales'], 0, ',', ' ') }}</strong> ·
        FDFP (TA 0,4 % + FPC 1,2 %) : <strong>{{ number_format($report['fdfp']['total_fdfp'], 0, ',', ' ') }}</strong> ·
        ITS annuel (État 301) : <strong>{{ number_format($report['etat_301']['total_its'], 0, ',', ' ') }}</strong>
    </p>
    <table>
        <thead>
            <tr><th>Matricule</th><th>Nom &amp; Prénoms</th><th>N° CNPS</th><th class="right">Mois</th><th class="right">Brut annuel</th><th class="right">Imposable</th><th class="right">ITS</th><th class="right">CNPS Pat.</th><th class="right">Net annuel</th></tr>
        </thead>
        <tbody>
            @foreach ($report['employees'] as $emp)
                <tr>
                    <td>{{ $emp['matricule'] }}</td>
                    <td>{{ $emp['full_name'] }}</td>
                    <td>{{ $emp['cnps_number'] }}</td>
                    <td class="right">{{ $emp['months'] }}</td>
                    <td class="right">{{ number_format($emp['annual_gross'], 0, ',', ' ') }}</td>
                    <td class="right">{{ number_format($emp['annual_taxable'], 0, ',', ' ') }}</td>
                    <td class="right">{{ number_format($emp['annual_its'], 0, ',', ' ') }}</td>
                    <td class="right">{{ number_format($emp['annual_employer_cnps'], 0, ',', ' ') }}</td>
                    <td class="right">{{ number_format($emp['annual_net'], 0, ',', ' ') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
