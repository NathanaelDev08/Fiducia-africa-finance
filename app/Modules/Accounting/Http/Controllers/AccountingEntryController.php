<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\AccountingEntry;
use App\Modules\Accounting\Services\EntryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountingEntryController extends Controller
{
    public function __construct(protected EntryService $entryService)
    {
        $this->middleware('module:accounting');
    }

    public function index(Request $request): JsonResponse
    {
        $company = $this->currentCompany($request);

        $entries = AccountingEntry::where('company_id', $company->id)
            ->with(['journal', 'period', 'lines.account', 'validatedBy'])
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json($entries);
    }

    public function store(Request $request): JsonResponse
    {
        $company = $this->currentCompany($request);
        $data = $request->validate([
            'journal_id' => ['required', Rule::exists('journals', 'id')->where('company_id', $company->id)],
            'period_id' => ['required', Rule::exists('periods', 'id')->where('company_id', $company->id)],
            'reference' => 'nullable|string|max:100',
            'entry_date' => 'required|date',
            'description' => 'required|string|max:500',
            'lines' => 'required|array|min:2',
            'lines.*.account_id' => ['required', Rule::exists('accounts', 'id')->where('company_id', $company->id)],
            'lines.*.description' => 'nullable|string|max:255',
            'lines.*.debit' => 'required|numeric|min:0',
            'lines.*.credit' => 'required|numeric|min:0',
        ]);

        $entry = $this->entryService->createDraft($company, $data, $data['lines']);

        return response()->json($entry->load('lines.account'), 201);
    }

    public function validate_entry(Request $request, AccountingEntry $entry): JsonResponse
    {
        $this->authorizeCompany($request, $entry);

        $validated = $this->entryService->validate($entry, $request->user());

        return response()->json($validated);
    }

    public function reverse(Request $request, AccountingEntry $entry): JsonResponse
    {
        $this->authorizeCompany($request, $entry);

        $data = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $reversal = $this->entryService->reverse($entry, $request->user(), $data['reason']);

        return response()->json([
            'message' => 'Écriture contre-passée avec succès.',
            'reversal' => $reversal->load('lines.account'),
        ]);
    }

    protected function authorizeCompany(Request $request, AccountingEntry $entry): void
    {
        $company = $this->currentCompany($request);

        if ($entry->company_id !== $company->id) {
            abort(403, 'Cette écriture n\'appartient pas à l\'entreprise active.');
        }
    }
}
