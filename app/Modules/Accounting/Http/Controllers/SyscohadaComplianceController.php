<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\FiscalYear;
use App\Modules\Accounting\Services\SyscohadaComplianceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SyscohadaComplianceController extends Controller
{
    public function __construct(
        private readonly SyscohadaComplianceService $service,
    ) {
        $this->middleware('module:accounting');
    }

    public function index(Request $request)
    {
        $company = $this->currentCompany($request);
        $prefix = in_array($request->query('prefix'), ['401', '411'], true)
            ? (string) $request->query('prefix')
            : '411';
        $asOf = $request->validate(['as_of' => ['nullable', 'date']])['as_of'] ?? now()->toDateString();

        $fiscalYears = FiscalYear::query()
            ->where('company_id', $company->id)
            ->orderByDesc('start_date')
            ->get()
            ->map(fn (FiscalYear $fy) => [
                'id' => $fy->id,
                'name' => $fy->name,
                'start_date' => $fy->start_date->toDateString(),
                'end_date' => $fy->end_date->toDateString(),
                'status' => $fy->status,
            ]);

        return Inertia::render('Accounting/ComplianceHub', [
            'initialTab' => $request->query('tab', 'lettrage'),
            'prefix' => $prefix,
            'asOf' => $asOf,
            'thirdPartyItems' => $this->service->thirdPartyItems($company, $prefix),
            'agedBalance' => $this->service->agedBalance($company, $asOf),
            'fiscalYears' => $fiscalYears,
            'liasse' => $this->service->syscohadaLiasse($company),
            'costCenters' => $this->service->analyticSummary($company),
            'journalItemsForAnalytic' => DB::table('journal_items')
                ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
                ->join('accounts', 'journal_items.account_id', '=', 'accounts.id')
                ->where('journal_entries.company_id', $company->id)
                ->where('journal_entries.status', 'posted')
                ->whereIn('accounts.class_number', [6, 7])
                ->orderByDesc('journal_entries.entry_date')
                ->limit(100)
                ->get([
                    'journal_items.id',
                    'journal_entries.reference',
                    'accounts.number as account_number',
                    'journal_items.description',
                    'journal_items.debit',
                    'journal_items.credit',
                ]),
        ]);
    }

    public function letter(Request $request)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate([
            'item_ids' => ['required', 'array', 'min:2'],
            'item_ids.*' => ['integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:16'],
        ]);

        try {
            $result = $this->service->letterItems($company, $data['item_ids'], $data['code'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $status = $result['balanced'] ? 'lettrage équilibré' : "lettrage partiel (écart : {$result['difference']})";

        return back()->with('success', "Code {$result['code']} appliqué sur {$result['count']} lignes — {$status}.");
    }

    public function unletter(Request $request)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:32']]);

        $ids = DB::table('journal_items')
            ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
            ->where('journal_entries.company_id', $company->id)
            ->where('journal_items.lettering_code', $data['code'])
            ->pluck('journal_items.id');

        DB::table('journal_items')->whereIn('id', $ids)->update(['lettering_code' => null, 'updated_at' => now()]);

        return back()->with('success', "Délettrage effectué ({$ids->count()} ligne(s)).");
    }

    public function closeFiscalYear(Request $request, FiscalYear $fiscalYear)
    {
        $company = $this->currentCompany($request);
        try {
            $result = $this->service->closeFiscalYear(
                $company,
                $fiscalYear,
                (bool) $request->boolean('generate_opening', true),
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Exercice {$result['fiscal_year']} clôturé (résultat {$result['net_result']}, compte {$result['result_account']}). Journal AN : {$result['opening_entry_reference']}.");
    }

    public function storeCostCenter(Request $request)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:center,project,branch'],
        ]);

        DB::table('cost_centers')->updateOrInsert(
            ['company_id' => $company->id, 'code' => strtoupper(trim($data['code']))],
            [
                'name' => trim($data['name']),
                'type' => $data['type'],
                'is_active' => true,
                'updated_at' => now(),
                'created_at' => now(),
            ],
        );

        return back()->with('success', 'Axe analytique enregistré.');
    }

    public function allocateAnalytic(Request $request)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate([
            'journal_item_id' => ['required', 'integer', 'min:1'],
            'cost_center_id' => ['required', 'integer', 'min:1'],
            'percentage' => ['required', 'numeric', 'min:0.01', 'max:100'],
        ]);

        $item = DB::table('journal_items')
            ->join('journal_entries', 'journal_items.journal_entry_id', '=', 'journal_entries.id')
            ->where('journal_entries.company_id', $company->id)
            ->where('journal_items.id', $data['journal_item_id'])
            ->first(['journal_items.id', 'journal_items.debit', 'journal_items.credit']);
        abort_unless($item, 404, 'Ligne comptable introuvable.');

        $centerExists = DB::table('cost_centers')
            ->where('company_id', $company->id)
            ->where('id', $data['cost_center_id'])
            ->exists();
        abort_unless($centerExists, 404, 'Axe analytique introuvable.');

        $baseAmount = max((float) $item->debit, (float) $item->credit);
        $allocated = round($baseAmount * ((float) $data['percentage'] / 100), 2);

        DB::table('analytic_lines')->insert([
            'company_id' => $company->id,
            'journal_item_id' => $item->id,
            'cost_center_id' => $data['cost_center_id'],
            'amount' => $allocated,
            'percentage' => $data['percentage'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Ventilation analytique enregistrée.');
    }

    public function exportFec(Request $request): StreamedResponse
    {
        $company = $this->currentCompany($request);
        $filters = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $rows = $this->service->fecRows($company, $filters['date_from'] ?? null, $filters['date_to'] ?? null);
        $filename = 'FEC-' . preg_replace('/[^A-Za-z0-9]/', '', (string) $company->slug) . '-' . now()->format('Ymd') . '.txt';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            $header = [
                'JournalCode', 'JournalLib', 'EcritureNum', 'EcritureDate',
                'CompteNum', 'CompteLib', 'CompAuxNum', 'CompAuxLib',
                'PieceRef', 'PieceDate', 'EcritureLib', 'Debit', 'Credit',
                'EcritureLet', 'DateLet', 'ValidDate', 'Montantdevise', 'Idevise',
            ];
            fwrite($out, implode('|', $header) . "\r\n");

            foreach ($rows as $row) {
                $entryDate = str_replace('-', '', substr((string) $row->entry_date, 0, 10));
                $validDate = str_replace('-', '', substr((string) $row->validated_at, 0, 10));
                $line = [
                    $row->journal_code,
                    $row->journal_name,
                    $row->entry_id,
                    $entryDate,
                    $row->account_number,
                    $row->account_name,
                    '',
                    '',
                    $row->reference ?: ('EC-' . $row->entry_id),
                    $entryDate,
                    str_replace(['|', "\r", "\n"], ' ', (string) ($row->item_description ?: $row->entry_description)),
                    number_format((float) $row->debit, 2, ',', ''),
                    number_format((float) $row->credit, 2, ',', ''),
                    $row->lettering_code ?? '',
                    $row->lettering_code ? $validDate : '',
                    $validDate,
                    '',
                    '',
                ];
                fwrite($out, implode('|', $line) . "\r\n");
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    public function exportLiassePdf(Request $request)
    {
        $company = $this->currentCompany($request);
        $liasse = $this->service->syscohadaLiasse($company);
        $pdf = Pdf::loadView('documents.syscohada-liasse-pdf', [
            'company' => $company,
            'liasse' => $liasse,
        ])->setPaper('a4', 'portrait');

        return $pdf->download('liasse-syscohada-' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportLiasseExcel(Request $request): StreamedResponse
    {
        $company = $this->currentCompany($request);
        $liasse = $this->service->syscohadaLiasse($company);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Liasse SYSCOHADA');
        $sheet->fromArray([
            ['LIASSE FINANCIERE SYSCOHADA', $company->name],
            ['Devise', $liasse['notes_annexes']['devise']],
            ['Date', $liasse['notes_annexes']['date_generation']],
            [],
            ['BILAN - MASSES', 'Montant'],
            ['Actif immobilisé', $liasse['bilan']['actif_immobilise']],
            ['Actif circulant', $liasse['bilan']['actif_circulant']],
            ['Trésorerie Actif', $liasse['bilan']['tresorerie_actif']],
            ['TOTAL ACTIF', $liasse['bilan']['total_actif']],
            ['Capitaux propres', $liasse['bilan']['capitaux_propres']],
            ['Dettes financières', $liasse['bilan']['dettes_financieres']],
            ['Passif circulant', $liasse['bilan']['passif_circulant']],
            ['Trésorerie Passif', $liasse['bilan']['tresorerie_passif']],
            ['TOTAL PASSIF', $liasse['bilan']['total_passif']],
            [],
            ['COMPTE DE RESULTAT', 'Montant'],
            ['Total Produits (Cl. 7)', $liasse['compte_resultat']['total_produits']],
            ['Total Charges (Cl. 6)', $liasse['compte_resultat']['total_charges']],
            ['RESULTAT NET', $liasse['compte_resultat']['resultat_net']],
            [],
            ['TAFIRE / FLUX DE TRESORERIE', 'Montant'],
            ['Flux opérationnel', $liasse['tafire_flux']['flux_operationnel']],
            ['Flux investissement', $liasse['tafire_flux']['flux_investissement']],
            ['Flux financement', $liasse['tafire_flux']['flux_financement']],
            ['Variation nette', $liasse['tafire_flux']['variation_tresorerie']],
        ]);

        return response()->streamDownload(function () use ($spreadsheet): void {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 'liasse-syscohada-' . now()->format('Y-m-d') . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
