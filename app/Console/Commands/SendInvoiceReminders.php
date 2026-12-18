<?php

namespace App\Console\Commands;

use App\Modules\Sales\Models\SalesInvoice;
use App\Notifications\SystemAlertNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class SendInvoiceReminders extends Command
{
    protected $signature = 'erp:send-invoice-reminders';
    protected $description = 'Send due and overdue customer invoice reminders';

    public function handle(): int
    {
        $sent = 0;

        SalesInvoice::query()
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->whereNotNull('due_date')
            ->whereBetween('due_date', [now()->subDays(30)->toDateString(), now()->addDays(7)->toDateString()])
            ->with(['company.users', 'client'])
            ->get()
            ->each(function (SalesInvoice $invoice) use (&$sent): void {
                $overdue = $invoice->due_date->lt(now()->startOfDay());
                $sevenDaysBefore = $invoice->due_date->diffInDays(now()->startOfDay()) === 7;
                if (! $overdue && ! $sevenDaysBefore) {
                    return;
                }
                if ($invoice->reminder_sent_at && $invoice->reminder_sent_at->isToday()) {
                    return;
                }

                foreach ($invoice->company->users()->wherePivot('is_active', true)->get() as $user) {
                    $alert = [
                        'type' => 'customer',
                        'severity' => $overdue ? 'high' : 'medium',
                        'key' => 'invoice-reminder-' . $invoice->id . '-' . now()->toDateString(),
                        'message' => 'Facture client ' . $invoice->reference . ' ' .
                            ($overdue ? 'en retard' : 'à régler dans 7 jours') .
                            ' : ' . number_format($invoice->remainingAmount(), 0, ',', ' ') . ' FCFA',
                        'link' => route('sales.index', ['tab' => 'invoices']),
                    ];
                    $user->notify(new SystemAlertNotification($alert));

                    $emailSetting = DB::table('erp_notification_settings')
                        ->where('company_id', $invoice->company_id)
                        ->where('user_id', $user->id)
                        ->where('channel', 'email')
                        ->first();
                    if ($emailSetting && (bool) $emailSetting->enabled && filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
                        try {
                            Mail::raw($alert['message'], function ($mail) use ($user): void {
                                $mail->to($user->email)->subject('Rappel de facture - FIDUCIA');
                            });
                        } catch (\Throwable) {
                        }
                    }

                    $whatsappSetting = DB::table('erp_notification_settings')
                        ->where('company_id', $invoice->company_id)
                        ->where('user_id', $user->id)
                        ->where('channel', 'whatsapp')
                        ->first();
                    $whatsappUrl = (string) env('WHATSAPP_API_URL', '');
                    $phone = trim((string) ($invoice->client->phone ?? ''));
                    if ($whatsappSetting && (bool) $whatsappSetting->enabled && $whatsappUrl !== '' && $phone !== '') {
                        try {
                            Http::acceptJson()->timeout(10)->withToken((string) env('WHATSAPP_API_TOKEN', ''))
                                ->post($whatsappUrl, [
                                    'to' => $phone,
                                    'message' => $alert['message'],
                                ]);
                        } catch (\Throwable) {
                        }
                    }
                }

                $invoice->update(['reminder_sent_at' => now()]);
                $sent++;
            });

        $this->info("{$sent} rappel(s) de facture envoyé(s).");
        return self::SUCCESS;
    }
}
