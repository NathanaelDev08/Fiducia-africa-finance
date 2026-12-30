<?php

namespace App\Modules\Tax\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Tax\Models\Tax;
use App\Modules\Tax\Models\TaxDeclaration;
use App\Modules\Tax\Models\TaxDeclarationDocument;
use App\Modules\Tax\Services\TaxDeclarationService;
use App\Modules\Tax\Services\FiscalCalendarService;
use App\Modules\Tax\Services\ItsDeclarationPdfData;
use App\Modules\Tax\Services\TaxRegimeService;
use App\Support\PdfBranding;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class TaxController extends Controller
{
    public function __construct(
        private TaxRegimeService $taxRegimes,
        private TaxDeclarationService $taxDeclarations,
    )
    {
        $this->middleware('module:tax');
    }

    protected function company(Request $request): Company
    {
        return $this->currentCompany($request);
    }

    protected function declarationsTable(): ?string
    {
        if (Schema::hasTable('tax_declarations')) return 'tax_declarations';
        if (Schema::hasTable('vat_declarations')) return 'vat_declarations';
        return null;
    }

    // ═══════════ PAGE PRINCIPALE (3 onglets) ═══════════
    public function index(Request $request)
    {
        $company = $this->company($request);
        $today = now()->toDateString();

        // ── Taxes + taux courant ──
        $taxes = collect();
        try {
            $taxes = Tax::where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $company->id))
                ->orderBy('code')->get()->map(function ($t) use ($today) {
                    $rates = collect();
                    try {
                        $rates = $t->rates()->orderByDesc('effective_from')->get();
                    } catch (\Throwable $e) {
                        Log::warning('Tax rates lookup failed', ['tax_id' => $t->id, 'exception' => $e->getMessage()]);
                    }
                    $current = $rates->first(fn ($r) => $r->effective_from <= $today && $r->is_active);
                    return [
                        'id' => $t->id,
                        'code' => $t->code,
                        'name' => $t->name,
                        'type' => $t->type,
                        'is_active' => (bool) $t->is_active,
                        'rate' => $current ? (float) $current->rate : null,
                        'effective_from' => isset($current) && $current->effective_from ? $current->effective_from->toDateString() : null,
                        'rates_count' => $rates->count(),
                    ];
                });
        } catch (\Throwable $e) {
            Log::warning('Tax list query failed', ['company_id' => $company->id, 'exception' => $e->getMessage()]);
        }
        $declarations = collect();
        $table = $this->declarationsTable();
        if ($table) {
            try {
                $query = DB::table($table)->where('company_id', $company->id);
                $columns = Schema::getColumnListing($table);

                if (in_array('year', $columns, true)) {
                    $query->orderByDesc('year');
                    if (in_array('month', $columns, true)) {
                        $query->orderByDesc('month');
                    }
                } elseif (in_array('period', $columns, true)) {
                    $query->orderByDesc('period');
                } elseif (in_array('period_start', $columns, true)) {
                    $query->orderByDesc('period_start');
                }

                $declarationRows = $query->limit(60)->get();
                $documentHistory = Schema::hasTable('tax_declaration_documents')
                    ? DB::table('tax_declaration_documents')
                        ->where('company_id', $company->id)
                            ->whereIn('tax_declaration_id', $declarationRows->pluck('id'))
                        ->orderByDesc('version')
                        ->get(['id', 'tax_declaration_id', 'file_name', 'version', 'created_at'])
                        ->groupBy('tax_declaration_id')
                    : collect();

                $declarations = $declarationRows->map(function ($d) use ($documentHistory) {
                    $year = $d->year ?? null;
                    $month = $d->month ?? null;
                    $period = (string) ($d->period ?? '');
                    if ((! $year || ! $month) && preg_match('/^(\d{4})-(\d{2})$/', (string) ($d->period ?? ''), $matches)) {
                        $year = (int) $matches[1];
                        $month = (int) $matches[2];
                    } elseif (! $year && preg_match('/^\d{4}$/', $period)) {
                        $year = (int) $period;
                    }

                    $declarationData = $d->declaration_data ?? null;
                    if (is_string($declarationData)) {
                        $declarationData = json_decode($declarationData, true) ?: [];
                    }
                    $isProvisional = (bool) ($d->is_provisional ?? false);
                    $estimatedTax = $isProvisional && is_array($declarationData)
                        ? ($declarationData['estimate']['estimated_tax'] ?? null)
                        : null;

                    return [
                        'id' => $d->id,
                        'type' => $d->type ?? null,
                        'period' => $period,
                        'tax_name' => $d->tax_name ?? ($d->name ?? match ($d->type ?? null) {
                            'vat' => 'Déclaration TVA',
                            'tax_on_salaries' => 'Impôt sur les traitements et salaires (ITS)',
                            'corporate_income_tax' => 'Impôt sur les sociétés',
                            'regime_tax' => 'Déclaration de préparation — ' . ($d->regime_code ?? 'régime fiscal'),
                            default => 'Déclaration',
                        }),
                        'year' => $year,
                        'month' => $month,
                        'base_amount' => (float) ($d->base_amount ?? $d->taxable_amount ?? 0),
                        'tax_amount' => $isProvisional && ($d->type ?? null) === 'regime_tax' && $estimatedTax === null
                            ? null
                            : (float) ($estimatedTax ?? $d->tax_amount ?? $d->vat_amount ?? $d->total_vat ?? $d->vat_due ?? 0),
                        'status' => $d->status ?? 'pending',
                        'regime_code' => $d->regime_code ?? null,
                        'is_provisional' => $isProvisional,
                        'declaration_data' => is_array($declarationData) ? $declarationData : [],
                        'documents' => ($documentHistory[$d->id] ?? collect())->map(fn ($document) => [
                            'id' => $document->id,
                            'file_name' => $document->file_name,
                            'version' => $document->version,
                            'created_at' => $document->created_at,
                        ])->values(),
                        'documents_count' => ($documentHistory[$d->id] ?? collect())->count(),
                        'provisional_confirmed_at' => $d->provisional_confirmed_at ?? null,
                        'its_data' => isset($d->its_data) && is_string($d->its_data)
                            ? (json_decode($d->its_data, true) ?: [])
                            : (is_array($d->its_data ?? null) ? $d->its_data : []),
                    ];
                });
            } catch (\Throwable $e) {
                Log::warning('Tax declarations query failed', ['company_id' => $company->id, 'exception' => $e->getMessage()]);
            }
        }

        // ── Échéances ──
        $deadlines = collect();
        if (Schema::hasTable('fiscal_deadlines')) {
            try {
                $query = DB::table('fiscal_deadlines')->where('company_id', $company->id);
                $deadlineColumns = Schema::getColumnListing('fiscal_deadlines');
                if (in_array('deadline_date', $deadlineColumns, true)) {
                    $query->orderBy('deadline_date');
                } elseif (in_array('due_date', $deadlineColumns, true)) {
                    $query->orderBy('due_date');
                }

                $deadlines = $query->limit(30)->get()->map(fn ($d) => [
                        'id' => $d->id,
                        'name' => $d->name,
                        'deadline_date' => $d->deadline_date ?? ($d->due_date ?? null),
                        'status' => $d->status ?? 'pending',
                        'is_provisional' => (bool) ($d->is_provisional ?? false),
                        'source' => $d->source ?? null,
                    ]);
            } catch (\Throwable $e) {
                Log::warning('Fiscal deadlines query failed', ['company_id' => $company->id, 'exception' => $e->getMessage()]);
            }
        }

        return Inertia::render('Tax/Index', [
            'taxes' => $taxes,
            'declarations' => $declarations,
            'deadlines' => $deadlines,
            'initialTab' => $request->query('tab', 'taxes'),
            'itsFormSections' => app(ItsDeclarationPdfData::class)->formSections(),
            'taxProfile' => [
                'regime' => $company->tax_regime,
                'regime_label' => config('ivorian_tax.regimes.' . $company->tax_regime . '.label', $company->tax_regime),
                'annual_turnover' => $company->annual_turnover,
                'currency' => $company->currency,
                'activity' => $company->tax_activity ?? 'other',
                'has_cga' => (bool) $company->has_approved_management_center,
                'service_center' => $company->tax_service_center ?? 'cdi',
                'suggestion' => $company->currency === 'XOF'
                    ? $this->taxRegimes->suggestRegime($company->annual_turnover === null ? null : (float) $company->annual_turnover)
                    : null,
                'obligations' => $this->taxRegimes->obligations((string) $company->tax_regime),
            ],
            'taxRegimes' => $this->taxRegimes->catalog(),
            'taxNotice' => config('ivorian_tax.notice'),
        ]);
    }

    // ═══════════ CRUD TAXES ═══════════
    public function storeTax(Request $request)
    {
        $company = $this->company($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', \Illuminate\Validation\Rule::unique('taxes')->where('company_id', $this->company($request)->id)],
            'name' => 'required|string|max:255',
            'type' => 'required|in:vat,withholding,income_tax,ts,other',
            'rate' => 'nullable|numeric|min:0|max:100',
            'effective_from' => 'nullable|date',
        ]);

        try {
            $tax = Tax::create([
                'company_id' => $company->id,
                'code' => $data['code'],
                'name' => $data['name'],
                'type' => $data['type'],
                'scope' => 'company',
                'is_active' => true,
            ]);

            try {
                $tax->rates()->create([
                    'effective_from' => $data['effective_from'] ?? '2020-01-01',
                    'rate' => $data['rate'] ?? 0,
                    'is_active' => true,
                ]);
            } catch (\Throwable $e) {
                if (Schema::hasTable('tax_rates')) {
                    DB::table('tax_rates')->insert([
                        'tax_id' => $tax->id,
                        'effective_from' => $data['effective_from'] ?? '2020-01-01',
                        'rate' => $data['rate'] ?? 0,
                        'is_active' => true,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            return back()->with('success', 'Taxe créée.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Erreur : ' . substr($e->getMessage(), 0, 120));
        }
    }

    public function updateTax(Request $request, Tax $tax)
    {
        if ($tax->company_id && $tax->company_id !== $this->company($request)->id) abort(403);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:vat,withholding,income_tax,ts,other',
            'is_active' => 'nullable|boolean',
        ]);
        $tax->update([
            'name' => $data['name'],
            'type' => $data['type'],
            'is_active' => $data['is_active'] ?? true,
        ]);
        return back()->with('success', 'Taxe modifiée.');
    }

    public function destroyTax(Request $request, Tax $tax)
    {
        if ($tax->company_id && $tax->company_id !== $this->company($request)->id) abort(403);
        $tax->delete();
        return back()->with('success', 'Taxe supprimée.');
    }

    public function storeRate(Request $request, Tax $tax)
    {
        if ($tax->company_id && $tax->company_id !== $this->company($request)->id) abort(403);
        $data = $request->validate([
            'rate' => 'required|numeric|min:0|max:100',
            'effective_from' => 'required|date',
        ]);
        try {
            $tax->rates()->create($data + ['is_active' => true]);
        } catch (\Throwable $e) {
            if (Schema::hasTable('tax_rates')) {
                DB::table('tax_rates')->insert($data + ['tax_id' => $tax->id, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        return back()->with('success', 'Nouveau taux ajouté (versionné avec date d\'effet).');
    }

    // ═══════════ DÉCLARATIONS ═══════════
    protected function sumAccountClass(Company $company, string $class, $start, $end): float
    {
        foreach (['journal_items', 'journal_entry_lines'] as $linesTable) {
            if (!Schema::hasTable($linesTable) || !Schema::hasTable('journal_entries')) continue;
            $cols = Schema::getColumnListing($linesTable);
            $fk = in_array('entry_id', $cols) ? 'entry_id' : (in_array('journal_entry_id', $cols) ? 'journal_entry_id' : null);
            if (!$fk || !in_array('account_number', $cols)) continue;
            try {
                return (float) DB::table($linesTable)
                    ->join('journal_entries', $linesTable . '.' . $fk, '=', 'journal_entries.id')
                    ->where('journal_entries.company_id', $company->id)
                    ->whereBetween('journal_entries.entry_date', [$start->toDateString(), $end->toDateString()])
                    ->where($linesTable . '.account_number', 'like', $class . '%')
                    ->sum(DB::raw($linesTable . '.credit - ' . $linesTable . '.debit'));
            } catch (\Throwable $e) {
                Log::warning('Tax account class sum failed', ['company_id' => $company->id, 'table' => $linesTable, 'class' => $class, 'exception' => $e->getMessage()]);
            }
        }
        try {
            return (float) DB::table('sales_invoices')->where('company_id', $company->id)
                ->whereBetween('invoice_date', [$start->toDateString(), $end->toDateString()])
                ->sum('total_ht');
        } catch (\Throwable $e) { return 0; }
    }

    public function generate(Request $request)
    {
        $company = $this->company($request);
        $data = $request->validate([
            'year' => 'required|integer|min:2000|max:2100',
            'month' => 'required|integer|min:1|max:12',
        ]);

        $table = $this->declarationsTable();
        if (!$table) return back()->with('error', 'Table des déclarations introuvable.');

        $start = \Carbon\Carbon::create($data['year'], $data['month'], 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $regime = config('ivorian_tax.regimes.' . $company->tax_regime, []);

        $revenue = $this->sumAccountClass($company, '7', $start, $end);
        $payroll = 0;
        try {
            $payroll = (float) DB::table('payslips')->where('company_id', $company->id)
                ->whereBetween('period_start', [$start->toDateString(), $end->toDateString()])
                ->sum('gross_salary');
        } catch (\Throwable $e) {
            Log::warning('Tax payroll gross sum failed', ['company_id' => $company->id, 'exception' => $e->getMessage()]);
        }

        $today = now()->toDateString();
        $created = 0;

        foreach (Tax::where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $company->id))->where('is_active', true)->get() as $tax) {
            $rate = null;
            try {
                $rate = $tax->rates()->where('effective_from', '<=', $today)->where('is_active', true)->orderByDesc('effective_from')->first();
            } catch (\Throwable $e) {
                Log::warning('Tax active rate lookup failed', ['tax_id' => $tax->id, 'exception' => $e->getMessage()]);
            }
            $rateValue = $rate ? (float) $rate->rate : 0;

            $base = 0;
            if ($tax->type === 'vat') {
                if (! ($regime['vat_applicable'] ?? false)) {
                    continue;
                }
                $base = $revenue;
            }
            elseif (in_array($tax->type, ['ts', 'payroll']) || str_contains(strtoupper((string) $tax->code), 'TS')) $base = $payroll;
            else continue;

            $amount = round($base * $rateValue / 100);

            // Idempotence : ne pas recréer si déjà générée
            try {
                $cols = Schema::getColumnListing($table);
                $q = DB::table($table)->where('company_id', $company->id);
                if (in_array('year', $cols)) $q->where('year', $data['year']);
                if (in_array('month', $cols)) $q->where('month', $data['month']);
                if (in_array('tax_id', $cols)) $q->where('tax_id', $tax->id);
                if ($q->exists()) continue;
            } catch (\Throwable $e) { continue; }

            $row = [
                'company_id' => $company->id,
                'tax_id' => $tax->id,
                'tax_name' => $tax->name,
                'name' => $tax->name . ' ' . $start->format('m/Y'),
                'type' => $tax->type,
                'year' => $data['year'],
                'month' => $data['month'],
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'base_amount' => $base,
                'taxable_amount' => $base,
                'tax_amount' => $amount,
                'vat_amount' => $amount,
                'total_vat' => $amount,
                'vat_due' => $amount,
                'status' => 'pending',
            ];

            $cols = Schema::getColumnListing($table);
            $insert = array_intersect_key($row, array_flip($cols));
            $insert['created_at'] = now();
            $insert['updated_at'] = now();

            try {
                DB::table($table)->insert($insert);
                $created++;
            } catch (\Throwable $e) {
                Log::warning('Tax declaration insert failed', ['company_id' => $company->id, 'tax_id' => $tax->id, 'exception' => $e->getMessage()]);
            }
        }

        if (
            $table === 'tax_declarations'
            && Schema::hasTable('payslips')
            && Schema::hasColumn($table, 'type')
            && Schema::hasColumn($table, 'period')
            && Schema::hasColumn($table, 'base_amount')
            && Schema::hasColumn($table, 'tax_amount')
        ) {
            $period = $start->format('Y-m');
            $payrollSummary = DB::table('payslips')
                ->where('company_id', $company->id)
                ->whereBetween('period_start', [$start->toDateString(), $end->toDateString()])
                ->selectRaw('COUNT(*) as payslip_count, SUM(COALESCE(taxable_income, 0)) as taxable_income, SUM(COALESCE(income_tax, 0)) as income_tax')
                ->first();

            if ((int) $payrollSummary->payslip_count > 0) {
                $dueDay = ($company->tax_service_center ?? 'cdi') === 'cdi' ? 15 : 10;
                $row = [
                    'company_id' => $company->id,
                    'type' => 'tax_on_salaries',
                    'reference' => 'ITS-' . str_replace('-', '', $period),
                    'period' => $period,
                    'due_date' => $start->copy()->addMonthNoOverflow()->day($dueDay)->toDateString(),
                    'status' => 'pending',
                    'base_amount' => (float) $payrollSummary->taxable_income,
                    'tax_amount' => (float) $payrollSummary->income_tax,
                    'notes' => 'Montant ITS calculé à partir des bulletins de paie; règles et échéance à confirmer auprès du centre des impôts.',
                    'is_provisional' => true,
                    'regime_code' => $company->tax_regime,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                $columns = Schema::getColumnListing($table);
                $row = array_intersect_key($row, array_flip($columns));
                $existing = DB::table($table)
                    ->where('company_id', $company->id)
                    ->where('type', 'tax_on_salaries')
                    ->where('period', $period)
                    ->first();

                if (! $existing) {
                    DB::table($table)->insert($row);
                    $created++;
                } elseif ($existing->status === 'pending') {
                    unset($row['created_at']);
                    DB::table($table)
                        ->where('id', $existing->id)
                        ->update($row);
                    $created++;
                }
            }
        }

        return back()->with('success', $created > 0
            ? "{$created} déclaration(s) générée(s) pour " . $start->format('m/Y') . '.'
            : 'Aucune nouvelle déclaration (déjà générées ou aucune base imposable).');
    }

    public function generateRegimeDeclaration(Request $request)
    {
        $company = $this->company($request);
        $data = $request->validate(['year' => 'required|integer|min:2000|max:2100']);
        if (! in_array($company->tax_regime, Company::TAX_REGIMES, true)) {
            throw ValidationException::withMessages([
                'tax_regime' => 'Sélectionnez un régime fiscal dans Paramètres > Entreprise avant de générer une fiche.',
            ]);
        }
        if ($company->currency !== 'XOF') {
            $request->validate([
                'confirm_xof_turnover' => ['required', 'accepted'],
            ], [
                'confirm_xof_turnover.required' => 'Confirmez que le chiffre d’affaires saisi est en FCFA/XOF avant de créer une estimation.',
                'confirm_xof_turnover.accepted' => 'Confirmez que le chiffre d’affaires saisi est en FCFA/XOF avant de créer une estimation.',
            ]);
        }

        abort_unless(Schema::hasTable('tax_declarations'), 503, 'Le stockage des déclarations fiscales n’est pas disponible.');

        $declaration = $this->taxDeclarations->generateRegimeDraft($company, (int) $data['year']);

        return back()->with('success', "La fiche de préparation {$declaration->reference} a été créée en brouillon provisoire.");
    }

    public function generateRegimeDeadlines(Request $request, FiscalCalendarService $calendar)
    {
        $company = $this->company($request);
        $created = $calendar->generateForCompany($company);

        return back()->with(
            'success',
            $created > 0
                ? "{$created} échéance(s) indicative(s) ont été ajoutées. Vérifiez chaque date auprès du centre des impôts."
                : 'Aucune échéance datée n’a été générée pour ce régime; les obligations restent à vérifier auprès du centre des impôts.'
        );
    }

    public function updateRegimeDeclaration(Request $request, int $id)
    {
        $company = $this->company($request);
        $declaration = TaxDeclaration::query()
            ->where('company_id', $company->id)
            ->where('type', 'regime_tax')
            ->where('status', 'pending')
            ->findOrFail($id);

        $data = $request->validate([
            'turnover' => 'required|numeric|min:0|max:9999999999999999',
            'taxable_profit' => 'nullable|numeric|min:0|max:9999999999999999',
            'activity' => 'required|in:commerce,other,telecommunications_tic',
            'has_cga' => 'required|boolean',
            'notes' => 'nullable|string|max:5000',
        ]);

        $this->taxDeclarations->updateRegimeDraft($declaration, $data);

        return back()->with('success', 'La fiche provisoire a été mise à jour et recalculée.');
    }

    public function downloadRegimeDeclarationPdf(Request $request, int $id)
    {
        $company = $this->company($request);
        $declaration = TaxDeclaration::query()
            ->where('company_id', $company->id)
            ->where('type', 'regime_tax')
            ->findOrFail($id);

        $pdf = Pdf::loadView('tax.regime-preparation-pdf', [
            'company' => $company,
            'declaration' => $declaration,
            'profile' => $declaration->declaration_data['profile'] ?? [],
            'estimate' => $declaration->declaration_data['estimate'] ?? [],
            'notice' => config('ivorian_tax.notice'),
            'source' => config('ivorian_tax.source'),
            'generatedAt' => now(),
        ])->setPaper('a4', 'portrait');

        $nextVersion = ((int) TaxDeclarationDocument::query()
            ->where('company_id', $company->id)
            ->where('tax_declaration_id', $declaration->id)
            ->max('version')) + 1;
        $fileName = sprintf('preparation-fiscale-%s-%s-v%d.pdf', $declaration->regime_code, $declaration->period, $nextVersion);
        $path = sprintf('companies/%d/tax-declarations/%d/%s', $company->id, $declaration->id, $fileName);

        if (! Storage::disk('local')->put($path, $pdf->output())) {
            abort(500, 'Impossible d’archiver le PDF de préparation fiscale.');
        }

        TaxDeclarationDocument::create([
            'company_id' => $company->id,
            'tax_declaration_id' => $declaration->id,
            'generated_by' => $request->user()?->id,
            'file_name' => $fileName,
            'storage_path' => $path,
            'version' => $nextVersion,
        ]);

        return Storage::disk('local')->download($path, $fileName);
    }

    public function downloadDeclarationDocument(Request $request, int $documentId)
    {
        $company = $this->company($request);
        $document = TaxDeclarationDocument::query()
            ->where('company_id', $company->id)
            ->findOrFail($documentId);

        abort_unless(Storage::disk('local')->exists($document->storage_path), 404, 'Le PDF archivé est introuvable.');

        return Storage::disk('local')->download($document->storage_path, $document->file_name);
    }

    public function printItsDeclaration(Request $request, int $id, ItsDeclarationPdfData $pdfData)
    {
        [$pdf, $filename] = $this->itsDeclarationPdf($request, $id, $pdfData);

        return $pdf->download($filename);
    }

    public function viewItsDeclaration(Request $request, int $id, ItsDeclarationPdfData $pdfData)
    {
        [$pdf, $filename] = $this->itsDeclarationPdf($request, $id, $pdfData);

        return $pdf->stream($filename);
    }

    private function itsDeclarationPdf(Request $request, int $id, ItsDeclarationPdfData $pdfData): array
    {
        $company = $this->company($request);
        $table = $this->declarationsTable();
        abort_unless($table && Schema::hasColumn($table, 'type'), 404);

        $declaration = DB::table($table)
            ->where('id', $id)
            ->where('company_id', $company->id)
            ->first();

        abort_unless($declaration, 404);

        $type = strtolower((string) ($declaration->type ?? ''));
        $label = mb_strtolower((string) ($declaration->tax_name ?? $declaration->name ?? ''));
        abort_unless(
            in_array($type, ['ts', 'payroll', 'tax_on_salaries'], true)
                || str_contains($label, 'its')
                || str_contains($label, 'salaire'),
            404
        );

        $period = (string) ($declaration->period ?? '');
        if (preg_match('/^(\d{4})-(\d{2})$/', $period, $matches)) {
            $year = (int) $matches[1];
            $month = (int) $matches[2];
        } else {
            $year = (int) ($declaration->year ?? 0);
            $month = (int) ($declaration->month ?? 0);
        }

        abort_unless($year >= 2000 && $year <= 2100 && $month >= 1 && $month <= 12, 404);

        $data = $pdfData->build($company, $year, $month, $this->itsDeclarationFields($declaration));
        $pdf = Pdf::loadView('tax.its-declaration-pdf', [
            'company' => $company,
            'brandLogo' => PdfBranding::logo($company),
            'declaration' => $declaration,
            ...$data,
        ])->setPaper('a4', 'portrait');

        return [$pdf, sprintf('declaration-its-%04d-%02d.pdf', $year, $month)];
    }

    public function updateItsDeclaration(Request $request, int $id, ItsDeclarationPdfData $pdfData)
    {
        $company = $this->company($request);
        $table = $this->declarationsTable();
        abort_unless($table && Schema::hasColumn($table, 'type') && Schema::hasColumn($table, 'its_data'), 404);

        $declaration = DB::table($table)
            ->where('id', $id)
            ->where('company_id', $company->id)
            ->first();
        abort_unless($declaration, 404);

        $this->assertItsDeclaration($declaration);
        $fields = $request->validate($pdfData->validationRules());
        $fields = array_map(static fn ($value) => $value === '' ? null : $value, $fields);
        $storedFields = $this->itsDeclarationFields($declaration) ?? [];
        foreach ($fields as $key => $value) {
            if ($value === null) {
                unset($storedFields[$key]);
            } else {
                $storedFields[$key] = $value;
            }
        }

        DB::table($table)
            ->where('id', $id)
            ->where('company_id', $company->id)
            ->update(['its_data' => json_encode($storedFields, JSON_THROW_ON_ERROR), 'updated_at' => now()]);

        return back()->with('success', 'Informations de la déclaration ITS enregistrées.');
    }

    private function itsDeclarationFields(object $declaration): ?array
    {
        $stored = $declaration->its_data ?? null;
        if (is_string($stored)) {
            $stored = json_decode($stored, true);
        }

        return is_array($stored) ? $stored : null;
    }

    private function assertItsDeclaration(object $declaration): void
    {
        $type = strtolower((string) ($declaration->type ?? ''));
        $label = mb_strtolower((string) ($declaration->tax_name ?? $declaration->name ?? ''));
        abort_unless(
            in_array($type, ['ts', 'payroll', 'tax_on_salaries'], true)
                || str_contains($label, 'its')
                || str_contains($label, 'salaire'),
            404
        );
    }

    public function updateStatus(Request $request, int $id)
    {
        $company = $this->company($request);
        $data = $request->validate(['status' => 'required|in:pending,filed,paid,late']);

        $table = $this->declarationsTable();
        if (!$table) return back()->with('error', 'Table introuvable.');

        $declaration = DB::table($table)
            ->where('id', $id)
            ->where('company_id', $company->id)
            ->first();
        abort_unless($declaration, 404);

        $confirmProvisional = false;
        if (
            (bool) ($declaration->is_provisional ?? false)
            && in_array($data['status'], ['filed', 'paid'], true)
            && empty($declaration->provisional_confirmed_at)
        ) {
            $request->validate([
                'confirm_provisional' => ['required', 'accepted'],
            ], [
                'confirm_provisional.required' => 'Confirmez les paramètres provisoires avant de marquer la déclaration comme déposée ou payée.',
                'confirm_provisional.accepted' => 'Confirmez les paramètres provisoires avant de marquer la déclaration comme déposée ou payée.',
            ]);
            $confirmProvisional = true;
        }

        try {
            $update = ['status' => $data['status'], 'updated_at' => now()];
            if (in_array($data['status'], ['filed', 'paid'])) $update['filed_at'] = now();
            if ($confirmProvisional) $update['provisional_confirmed_at'] = now();
            DB::table($table)->where('id', $id)->where('company_id', $company->id)->update($update);
        } catch (\Throwable $e) {
            try {
                DB::table($table)->where('id', $id)->where('company_id', $company->id)->update(['status' => $data['status']]);
            } catch (\Throwable $e2) {
                Log::error('Tax declaration status fallback update failed', ['company_id' => $company->id, 'declaration_id' => $id, 'exception' => $e2->getMessage()]);
            }
        }

        return back()->with('success', 'Statut de la déclaration mis à jour.');
    }

    // ═══════════ ÉCHÉANCES ═══════════
    public function storeDeadline(Request $request)
    {
        $company = $this->company($request);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'deadline_date' => 'required|date',
        ]);

        if (Schema::hasTable('fiscal_deadlines')) {
            $cols = Schema::getColumnListing('fiscal_deadlines');
            $row = array_intersect_key([
                'company_id' => $company->id,
                'name' => $data['name'],
                'deadline_date' => $data['deadline_date'],
                'due_date' => $data['deadline_date'],
                'status' => 'pending',
            ], array_flip($cols));
            $row['created_at'] = now();
            $row['updated_at'] = now();
            try {
                DB::table('fiscal_deadlines')->insert($row);
            } catch (\Throwable $e) {
                Log::warning('Fiscal deadline insert failed', ['company_id' => $company->id, 'exception' => $e->getMessage()]);
            }
        }

        return back()->with('success', 'Échéance ajoutée.');
    }

    public function updateDeadline(Request $request, int $id)
    {
        $company = $this->company($request);
        $data = $request->validate(['status' => 'required|in:pending,done']);

        if (Schema::hasTable('fiscal_deadlines')) {
            try {
                DB::table('fiscal_deadlines')->where('id', $id)->where('company_id', $company->id)
                    ->update(['status' => $data['status'], 'updated_at' => now()]);
            } catch (\Throwable $e) {
                Log::warning('Fiscal deadline update failed', ['company_id' => $company->id, 'deadline_id' => $id, 'exception' => $e->getMessage()]);
            }
        }

        return back()->with('success', 'Échéance mise à jour.');
    }
}
