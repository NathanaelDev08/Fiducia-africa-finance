<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class FinancialAttachmentController extends Controller
{
    private const TARGETS = [
        'sale_invoice' => ['table' => 'sales_invoices', 'module' => 'sales'],
        'purchase_invoice' => ['table' => 'purchase_invoices', 'module' => 'purchasing'],
        'customer_payment' => ['table' => 'customer_payments', 'module' => 'sales'],
        'supplier_payment' => ['table' => 'supplier_payments', 'module' => 'purchasing'],
        'tax_declaration' => ['table' => 'tax_declarations', 'module' => 'tax'],
        'sales_order' => ['table' => 'sales_orders', 'module' => 'sales'],
        'delivery_note' => ['table' => 'stock_movements', 'module' => 'inventory'],
    ];

    public function store(Request $request)
    {
        $company = $this->currentCompany($request);
        $data = $request->validate([
            'entity_type' => ['required', Rule::in(array_keys(self::TARGETS))],
            'record_id' => ['required', 'integer', 'min:1'],
            'file' => ['required', 'file', 'mimes:pdf,png,jpg,jpeg,doc,docx,xls,xlsx', 'max:10240'],
            'document_type' => ['nullable', 'string', 'max:40'],
            'is_mandatory' => ['nullable', 'boolean'],
        ]);
        $target = self::TARGETS[$data['entity_type']];
        $target['table'] = $this->resolvedTable($data['entity_type'], $target['table']);
        abort_unless($request->user()->hasModulePermission($target['module'], 'can_create'), 403);
        $this->assertRecordBelongsToCompany($company, $target['table'], (int) $data['record_id']);

        $file = $data['file'];
        $disk = Storage::disk('financial_documents');
        $path = $file->store("financial-attachments/{$company->id}", 'financial_documents');
        try {
            $attachmentId = DB::table('financial_attachments')->insertGetId([
                'company_id' => $company->id,
                'entity_type' => $data['entity_type'],
                'record_id' => $data['record_id'],
                'file_path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'file_size' => $file->getSize(),
                'uploaded_by' => $request->user()->id,
                'document_type' => $data['document_type'] ?? null,
                'is_mandatory' => $request->boolean('is_mandatory'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }

        activity()->causedBy($request->user())->withProperties([
            'company_id' => $company->id,
            'attachment_id' => $attachmentId,
            'entity_type' => $data['entity_type'],
            'record_id' => $data['record_id'],
            'file_name' => $file->getClientOriginalName(),
        ])->log('Ajout d’une pièce justificative');

        return back()->with('success', 'Pièce justificative ajoutée.');
    }

    public function download(Request $request, int $attachmentId)
    {
        $company = $this->currentCompany($request);
        $attachment = DB::table('financial_attachments')
            ->where('id', $attachmentId)
            ->where('company_id', $company->id)
            ->first();

        abort_unless($attachment, 404);
        $target = self::TARGETS[$attachment->entity_type] ?? abort(404);
        $target['table'] = $this->resolvedTable($attachment->entity_type, $target['table']);
        abort_unless($request->user()->hasModulePermission($target['module'], 'can_view'), 403);
        $this->assertRecordBelongsToCompany($company, $target['table'], (int) $attachment->record_id);
        $disk = Storage::disk('financial_documents');
        abort_unless($disk->exists($attachment->file_path), 404, 'Fichier justificatif introuvable.');

        return $disk->download($attachment->file_path, $attachment->original_name);
    }

    private function assertRecordBelongsToCompany(Company $company, string $table, int $recordId): void
    {
        abort_unless(
            DB::table($table)->where('id', $recordId)->where('company_id', $company->id)->exists(),
            404,
            'Élément introuvable dans cette entreprise.',
        );
    }

    private function resolvedTable(string $entityType, string $default): string
    {
        if ($entityType === 'supplier_payment' && ! Schema::hasTable($default) && Schema::hasTable('purchasing_payments')) {
            return 'purchasing_payments';
        }

        abort_unless(Schema::hasTable($default), 404, 'Type de pièce justificative indisponible.');

        return $default;
    }
}
