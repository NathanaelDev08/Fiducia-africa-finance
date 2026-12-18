<?php

namespace App\Support;

use App\Models\RecordActivity;
use App\Models\User;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Accounting\Services\JournalEntryReversalService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DocumentWorkflowService
{
    private const TRANSITIONS = [
        'submit' => ['draft', 'pending'],
        'approve' => ['pending', 'validated'],
        'reject' => ['pending', 'draft'],
        'cancel' => ['draft', 'pending', 'validated', 'cancelled'],
    ];

    public function transition(Model $document, string $action, User $actor, string $entityType, ?string $reason = null): Model
    {
        if (! isset(self::TRANSITIONS[$action])) {
            throw new RuntimeException('Action de workflow invalide.');
        }

        return DB::transaction(function () use ($document, $action, $actor, $entityType, $reason): Model {
            $document = $document->newQuery()->lockForUpdate()->findOrFail($document->getKey());
            $current = (string) ($document->approval_status ?? $document->status ?? 'draft');

            if ($document->accounting_entry_id && in_array($action, ['submit', 'approve', 'reject', 'cancel'], true)) {
                if ($action === 'cancel') {
                    if ($document->status === 'cancelled' || $document->approval_status === 'cancelled') {
                        throw new RuntimeException('Ce document est déjà annulé.');
                    }
                } elseif ($action !== 'reject') {
                    throw new RuntimeException('Un document comptabilisé ne peut plus être soumis ou approuvé.');
                }
            }

            [$allowed, $next] = [self::TRANSITIONS[$action][0], self::TRANSITIONS[$action][1]];
            if (! in_array($current, array_slice(self::TRANSITIONS[$action], 0, -1), true)
                && $action !== 'cancel') {
                throw new RuntimeException("Transition « {$action} » impossible depuis l’état « {$current} ».");
            }
            if ($action === 'cancel' && in_array($current, ['cancelled'], true)) {
                throw new RuntimeException('Ce document est déjà annulé.');
            }
            if ($action === 'approve') {
                $this->assertApprovalRule($document, $actor, $entityType);
            }

            $timestamp = now();
            $updates = match ($action) {
                'submit' => [
                    'approval_status' => $next,
                    'submitted_at' => $timestamp,
                    'submitted_by' => $actor->id,
                ],
                'approve' => [
                    'approval_status' => $next,
                    'validated_at' => $timestamp,
                    'validated_by' => $actor->id,
                ],
                'reject' => [
                    'approval_status' => 'draft',
                ],
                'cancel' => [
                    'approval_status' => 'cancelled',
                    'status' => 'cancelled',
                    'cancelled_at' => $timestamp,
                    'cancelled_by' => $actor->id,
                ],
            };
            $document->fill($updates);
            $document->save();

            if ($action === 'cancel') {
                if ($document instanceof SalesInvoice && $document->creditNotes()->where('status', '!=', 'cancelled')->exists()) {
                    throw new RuntimeException('Annulation impossible : un avoir existe déjà pour cette facture.');
                }
                if ($document instanceof PurchaseInvoice && $document->creditNotes()->where('status', '!=', 'cancelled')->exists()) {
                    throw new RuntimeException('Annulation impossible : un avoir existe déjà pour cette facture.');
                }
                if ($document instanceof SalesInvoice && ($document->payments()->exists() || (float) $document->amount_paid > 0)) {
                    throw new RuntimeException('Annulation impossible : la facture a déjà reçu un paiement. Créez un avoir et remboursez le règlement.');
                }
                if ($document instanceof PurchaseInvoice && ($document->payments()->exists() || (float) $document->amount_paid > 0)) {
                    throw new RuntimeException('Annulation impossible : la facture a déjà été payée. Créez un avoir et traitez le remboursement.');
                }

                if ($document->accounting_entry_id) {
                    $entry = $document->accountingEntry;
                    if (! $entry || $entry->company_id !== $document->company_id) {
                        throw new RuntimeException('Écriture comptable de la facture introuvable.');
                    }
                    app(JournalEntryReversalService::class)->reverse(
                        $entry,
                        $reason ?: 'Annulation du document ' . $document->getKey()
                    );
                }

                if ($document instanceof SalesInvoice) {
                    $integration = app(ModuleIntegrationService::class);
                    if ($document->credit_note_of_id) {
                        $integration->reverseSalesCreditNote($document);
                    } else {
                        $integration->reverseSalesInvoice($document);
                    }
                }
                if ($document instanceof PurchaseInvoice) {
                    $integration = app(ModuleIntegrationService::class);
                    if ($document->credit_note_of_id) {
                        $integration->reversePurchaseCreditNote($document);
                    } else {
                        $integration->reversePurchaseInvoice($document);
                    }
                }
            }

            $body = match ($action) {
                'submit' => 'Document soumis pour validation.',
                'approve' => 'Document approuvé et validé.',
                'reject' => 'Document rejeté.' . ($reason ? ' Motif : ' . trim($reason) : ''),
                'cancel' => 'Document annulé.' . ($reason ? ' Motif : ' . trim($reason) : ''),
            };

            RecordActivity::create([
                'company_id' => $document->company_id,
                'user_id' => $actor->id,
                'entity_type' => $entityType,
                'record_id' => $document->getKey(),
                'body' => $body,
            ]);

            return $document->fresh();
        });
    }

    private function assertApprovalRule(Model $document, User $actor, string $entityType): void
    {
        $amount = (float) ($document->total_ttc ?? $document->amount ?? $document->net_salary ?? 0);
        $rules = DB::table('erp_approval_rules')
            ->where('company_id', $document->company_id)
            ->where('entity_type', $entityType)
            ->where('is_active', true)
            ->where('minimum_amount', '<=', $amount)
            ->orderByDesc('approval_level')
            ->get();
        if ($rules->isEmpty()) {
            return;
        }
        $rule = $rules->first();
        $allowedIds = collect([$rule->approver_user_id])->filter();
        $delegates = DB::table('erp_approval_delegations')
            ->where('company_id', $document->company_id)
            ->where('delegator_id', $rule->approver_user_id)
            ->where('is_active', true)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->pluck('delegate_id');
        $allowedIds = $allowedIds->concat($delegates)->unique();
        if ($allowedIds->isNotEmpty() && ! $allowedIds->contains($actor->id)) {
            throw new RuntimeException('Cette approbation est réservée à l’approbateur configuré ou son délégataire.');
        }
    }
}
