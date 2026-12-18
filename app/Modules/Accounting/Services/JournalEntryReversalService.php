<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Models\JournalItem;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class JournalEntryReversalService
{
    public function reverse(JournalEntry $entry, string $reason): JournalEntry
    {
        return DB::transaction(function () use ($entry, $reason): JournalEntry {
            $entry = JournalEntry::query()
                ->with('items')
                ->lockForUpdate()
                ->findOrFail($entry->id);

            if ($entry->status !== 'posted') {
                throw new RuntimeException('Seule une écriture comptabilisée peut être contre-passée.');
            }

            if ($entry->reversal()->exists()) {
                throw new RuntimeException('Cette écriture possède déjà une contre-passation.');
            }

            if ($entry->items->isEmpty()) {
                throw new RuntimeException('Impossible de contre-passer une écriture sans lignes.');
            }

            $reversal = JournalEntry::create([
                'company_id' => $entry->company_id,
                'journal_id' => $entry->journal_id,
                'entry_date' => now()->toDateString(),
                'reference' => 'EXT-' . $entry->id,
                'description' => 'Contre-passation de ' . ($entry->reference ?: $entry->id) . ': ' . trim($reason),
                'status' => 'draft',
                'source_type' => self::class,
                'source_id' => $entry->id,
                'reversal_of_id' => $entry->id,
            ]);

            foreach ($entry->items as $item) {
                JournalItem::create([
                    'journal_entry_id' => $reversal->id,
                    'account_id' => $item->account_id,
                    'debit' => $item->credit,
                    'credit' => $item->debit,
                    'description' => 'Extourne — ' . ($item->description ?? ''),
                ]);
            }

            $reversal->validateAndPost();

            return $reversal->fresh('items');
        });
    }
}
