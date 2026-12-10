<?php

namespace App\Modules\Tax\Services;

use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class FiscalCalendarService
{
    public function generateForCompany(Company $company): int
    {
        $regime = (string) $company->tax_regime;
        if (! in_array($regime, Company::TAX_REGIMES, true)) {
            return 0;
        }

        $firstMonth = CarbonImmutable::now()->addMonth()->startOfMonth();
        $windowEnd = $firstMonth->addMonths(12);
        $periods = collect(range(0, 11))->map(fn (int $offset) => $firstMonth->addMonths($offset));
        $events = [];
        $source = (string) config('ivorian_tax.source');

        $add = function (string $key, string $type, string $name, CarbonImmutable $date, string $period, string $note = '') use (&$events, $company, $source): void {
            $events[] = [
                'company_id' => $company->id,
                'rule_key' => $key,
                'type' => $type,
                'name' => $name,
                'due_date' => $date->toDateString(),
                'status' => 'pending',
                'period' => $period,
                'source' => $source,
                'is_provisional' => true,
                'notes' => $note,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        };

        if ($regime === 'tee') {
            foreach ($periods as $month) {
                $due = $month->day(10);
                $add('tee-monthly-' . $month->format('Y-m'), 'tee', 'Acompte mensuel TEE', $due, $month->format('Y-m'));
            }
            $annualDate = CarbonImmutable::create((int) $firstMonth->format('Y'), 1, 15);
            while ($annualDate->lessThan($firstMonth)) {
                $annualDate = $annualDate->addYear();
            }
            while ($annualDate->lessThan($windowEnd)) {
                $add('tee-annual-' . $annualDate->format('Y'), 'tee', 'Déclaration annuelle TEE', $annualDate, $annualDate->format('Y'));
                $annualDate = $annualDate->addYear();
            }
        } elseif ($regime === 'micro_entreprise') {
            foreach ($periods as $month) {
                $due = $month->day(15);
                $add(
                    'rme-monthly-' . $month->format('Y-m'),
                    'rme',
                    'Déclaration / paiement RME (date à confirmer)',
                    $due,
                    $month->format('Y-m'),
                    'Le classeur indique une échéance autour du 15; date provisoire à confirmer auprès du CDI.'
                );
            }
        } elseif (in_array($regime, ['reel_simplifie', 'reel_normal'], true)) {
            $day = $company->tax_service_center === 'cdi' ? 15 : 10;
            foreach ($periods as $month) {
                $due = $month->day($day);
                $add(
                    $regime . '-its-' . $month->format('Y-m'),
                    'payroll_tax',
                    'ITS / contribution employeur (date indicative)',
                    $due,
                    $month->format('Y-m'),
                    'Le classeur mentionne le 10 pour certaines entreprises DGE et le 15 dans les autres cas; les variantes DME/DGE sont à confirmer selon le dossier.'
                );

                if ($regime === 'reel_normal') {
                    $add(
                        'rni-vat-' . $month->format('Y-m'),
                        'vat',
                        'TVA mensuelle (date indicative)',
                        $due,
                        $month->format('Y-m'),
                        'Date à confirmer selon le centre de rattachement DGE/DME/CDI.'
                    );
                }
            }

            if ($regime === 'reel_simplifie') {
                foreach ($periods as $month) {
                    if (in_array((int) $month->format('n'), [1, 4, 7, 10], true)) {
                        $add(
                            'rsi-vat-' . $month->format('Y-m'),
                            'vat',
                            'TVA trimestrielle (périodicité à confirmer)',
                            $month->day(15),
                            $month->format('Y-m'),
                            'Le classeur indique aussi une périodicité semestrielle; confirmer la périodicité applicable.'
                        );
                    }
                }
            }

            foreach ([4, 6, 9] as $monthNumber) {
                $date = CarbonImmutable::create((int) $firstMonth->format('Y'), $monthNumber, 15);
                while ($date->lessThan($firstMonth)) {
                    $date = $date->addYear();
                }
                while ($date->lessThan($windowEnd)) {
                    $add(
                        $regime . '-bic-' . $date->format('Y-m'),
                        'corporate_tax',
                        'Acompte BIC (date indicative)',
                        $date,
                        $date->format('Y'),
                        'Échéance issue du classeur; vérifier l’activité et le centre de rattachement.'
                    );
                    $date = $date->addYear();
                }
            }
        }

        $inserted = 0;
        foreach ($events as $event) {
            $inserted += DB::table('fiscal_deadlines')->insertOrIgnore($event);
        }

        return $inserted;
    }
}
