<?php

namespace App\Modules\Tax\Services;

use App\Models\Company;
use App\Modules\Payroll\Models\Payslip;
use Carbon\Carbon;

class ItsDeclarationPdfData
{
    public function formSections(): array
    {
        return [
            [
                'title' => '01 — Identification du contribuable',
                'rows' => [
                    ['label' => 'Identification', 'fields' => [
                        ['key' => 'company_name', 'label' => 'Raison sociale', 'type' => 'text'],
                        ['key' => 'ncc', 'label' => 'NCC', 'type' => 'text'],
                        ['key' => 'activity', 'label' => 'Objet ou activité', 'type' => 'text'],
                        ['key' => 'location', 'label' => 'Localisation', 'type' => 'text'],
                        ['key' => 'address', 'label' => 'Adresse', 'type' => 'text'],
                        ['key' => 'phone', 'label' => 'Téléphone', 'type' => 'text'],
                        ['key' => 'mobile', 'label' => 'Cellulaire', 'type' => 'text'],
                        ['key' => 'city', 'label' => 'Ville', 'type' => 'text'],
                        ['key' => 'acronym', 'label' => 'Sigle', 'type' => 'text'],
                        ['key' => 'cadastral_section', 'label' => 'Réf. cadastrales — Section', 'type' => 'text'],
                        ['key' => 'cadastral_plot', 'label' => 'Réf. cadastrales — Parcelle', 'type' => 'text'],
                        ['key' => 'tax_service', 'label' => 'Service d’assiette des impôts', 'type' => 'text'],
                    ]],
                ],
            ],
            [
                'title' => '02 — Détermination de l’assiette : revenus bruts',
                'rows' => [
                    ['label' => '1 — Rémunérations versées', 'fields' => [
                        ['key' => 'salary_amount', 'label' => 'Montant brut', 'type' => 'number'],
                        ['key' => 'salary_headcount', 'label' => 'Effectif', 'type' => 'number'],
                    ]],
                    ['label' => '2 — Avantages en nature (évaluation)', 'fields' => [
                        ['key' => 'benefits_amount', 'label' => 'Montant brut', 'type' => 'number'],
                        ['key' => 'benefits_headcount', 'label' => 'Effectif', 'type' => 'number'],
                    ]],
                    ['label' => '3 — Autres (à préciser)', 'fields' => [
                        ['key' => 'other_income_label', 'label' => 'Précision', 'type' => 'text'],
                        ['key' => 'other_income_amount', 'label' => 'Montant brut', 'type' => 'number'],
                        ['key' => 'other_income_headcount', 'label' => 'Effectif', 'type' => 'number'],
                    ]],
                    ['label' => '4 — BASE BRUTE', 'fields' => [
                        ['key' => 'gross_base', 'label' => 'Montant brut', 'type' => 'number'],
                    ]],
                ],
            ],
            [
                'title' => '02 — Revenus non imposables et rémunération imposable',
                'rows' => [
                    ['label' => '5 — Indemnités / Avantages non imposables', 'fields' => [
                        ['key' => 'non_taxable_allowances_its', 'label' => 'ITS', 'type' => 'number'],
                        ['key' => 'non_taxable_allowances_employer', 'label' => 'Contribution Employeur', 'type' => 'number'],
                    ]],
                    ['label' => '6 — Rémunérations versées dans le cadre de la création d’emploi', 'fields' => [
                        ['key' => 'job_creation_its', 'label' => 'ITS', 'type' => 'number'],
                        ['key' => 'job_creation_employer', 'label' => 'Contribution Employeur', 'type' => 'number'],
                    ]],
                    ['label' => '7 — Montant total des revenus non imposables', 'fields' => [
                        ['key' => 'non_taxable_total_its', 'label' => 'ITS', 'type' => 'number'],
                        ['key' => 'non_taxable_total_employer', 'label' => 'Contribution Employeur', 'type' => 'number'],
                    ]],
                    ['label' => '8 — Rémunération totale brute imposable', 'fields' => [
                        ['key' => 'taxable_total_its', 'label' => 'ITS', 'type' => 'number'],
                        ['key' => 'taxable_total_employer', 'label' => 'Contribution Employeur', 'type' => 'number'],
                    ]],
                ],
            ],
            [
                'title' => '03-1 — Impôts sur les traitements et salaires à la charge des salariés',
                'rows' => [
                    ['label' => '9 — Montant impôt brut', 'fields' => [
                        ['key' => 'gross_income_tax', 'label' => 'Montant', 'type' => 'number'],
                    ]],
                    ['label' => '10 — Retenue d’impôt pour charges de famille (RICF)', 'fields' => [
                        ['key' => 'family_tax_reduction', 'label' => 'Montant', 'type' => 'number'],
                    ]],
                    ['label' => '11 — Montant total de l’impôt net à payer', 'fields' => [
                        ['key' => 'net_income_tax', 'label' => 'Montant', 'type' => 'number'],
                    ]],
                ],
            ],
            [
                'title' => '03-2 — Contributions employeur',
                'rows' => [
                    ['label' => '12 — CE — Personnel local (Régime général)', 'fields' => [
                        ['key' => 'ce_local_headcount', 'label' => 'Effectifs', 'type' => 'number'],
                        ['key' => 'ce_local_base', 'label' => 'Revenu brut imposable', 'type' => 'number'],
                        ['key' => 'ce_local_rate', 'label' => 'Taux (%)', 'type' => 'number'],
                        ['key' => 'ce_local_amount', 'label' => 'Montant', 'type' => 'number'],
                    ]],
                    ['label' => '13 — CE — Personnel expatrié (Régime général)', 'fields' => [
                        ['key' => 'ce_expat_headcount', 'label' => 'Effectifs', 'type' => 'number'],
                        ['key' => 'ce_expat_base', 'label' => 'Revenu brut imposable', 'type' => 'number'],
                        ['key' => 'ce_expat_rate', 'label' => 'Taux (%)', 'type' => 'number', 'defaultValue' => 9.2],
                        ['key' => 'ce_expat_amount', 'label' => 'Montant', 'type' => 'number'],
                    ]],
                    ['label' => '14 — CE — Régime agricole', 'fields' => [
                        ['key' => 'ce_agricultural_headcount', 'label' => 'Effectifs', 'type' => 'number'],
                        ['key' => 'ce_agricultural_base', 'label' => 'Revenu brut imposable', 'type' => 'number'],
                        ['key' => 'ce_agricultural_rate', 'label' => 'Taux (%)', 'type' => 'number', 'defaultValue' => 2],
                        ['key' => 'ce_agricultural_amount', 'label' => 'Montant', 'type' => 'number'],
                    ]],
                    ['label' => '15 — CN — Personnel local (Régime général)', 'fields' => [
                        ['key' => 'cn_local_headcount', 'label' => 'Effectifs', 'type' => 'number'],
                        ['key' => 'cn_local_base', 'label' => 'Revenu brut imposable', 'type' => 'number'],
                        ['key' => 'cn_local_rate', 'label' => 'Taux (%)', 'type' => 'number', 'defaultValue' => 1.2],
                        ['key' => 'cn_local_amount', 'label' => 'Montant', 'type' => 'number'],
                    ]],
                    ['label' => '16 — CN — Personnel expatrié (Régime général)', 'fields' => [
                        ['key' => 'cn_expat_headcount', 'label' => 'Effectifs', 'type' => 'number'],
                        ['key' => 'cn_expat_base', 'label' => 'Revenu brut imposable', 'type' => 'number'],
                        ['key' => 'cn_expat_rate', 'label' => 'Taux (%)', 'type' => 'number', 'defaultValue' => 1.2],
                        ['key' => 'cn_expat_amount', 'label' => 'Montant', 'type' => 'number'],
                    ]],
                    ['label' => '17 — TOTAL DES CONTRIBUTIONS À LA CHARGE DE L’EMPLOYEUR', 'fields' => [
                        ['key' => 'employer_contributions_total', 'label' => 'Montant', 'type' => 'number'],
                    ]],
                ],
            ],
            [
                'title' => '03-3 — Retenue spécifique du régime forestier en cas de fermage',
                'rows' => [
                    ['label' => '18 — Retenue sur le revenu des exploitants forestiers à titre de fermage', 'fields' => [
                        ['key' => 'forest_income_base', 'label' => 'Revenu brut imposable', 'type' => 'number'],
                        ['key' => 'forest_rate', 'label' => 'Taux (%)', 'type' => 'number', 'defaultValue' => 35],
                        ['key' => 'forest_amount', 'label' => 'Montant', 'type' => 'number'],
                    ]],
                ],
            ],
            [
                'title' => '03-4 — E-Taxe d’apprentissage et taxe additionnelle à la formation professionnelle continue',
                'rows' => [
                    ['label' => '19 — Taxe d’apprentissage (TA)', 'fields' => [
                        ['key' => 'apprenticeship_base', 'label' => 'Rémunérations brutes totales', 'type' => 'number'],
                        ['key' => 'apprenticeship_rate', 'label' => 'Taux (%)', 'type' => 'number', 'defaultValue' => 0.4],
                        ['key' => 'apprenticeship_amount', 'label' => 'Montant mensuel', 'type' => 'number'],
                    ]],
                    ['label' => '20 — Taxe à la formation professionnelle continue (TFPC)', 'fields' => [
                        ['key' => 'training_base', 'label' => 'Rémunérations brutes totales', 'type' => 'number'],
                        ['key' => 'training_rate', 'label' => 'Taux (%)', 'type' => 'number', 'defaultValue' => 0],
                        ['key' => 'training_amount', 'label' => 'Montant mensuel', 'type' => 'number'],
                    ]],
                    ['label' => '21 — MONTANT TOTAL FDFP', 'fields' => [
                        ['key' => 'fdfp_total', 'label' => 'Montant', 'type' => 'number'],
                    ]],
                ],
            ],
            [
                'title' => '03-5 — Crédit d’impôt pour création d’emplois micro / TEE (Art. 111 - CGI)',
                'rows' => [
                    ['label' => '22 — Crédit d’impôt imputable (Contrat à durée déterminée)', 'fields' => [
                        ['key' => 'credit_cdd_jobs', 'label' => 'Nombre d’emplois créés', 'type' => 'number'],
                        ['key' => 'credit_cdd_amount', 'label' => 'Montant', 'type' => 'number'],
                    ]],
                    ['label' => '23 — Crédit d’impôt imputable (Contrat à durée indéterminée)', 'fields' => [
                        ['key' => 'credit_cdi_jobs', 'label' => 'Nombre d’emplois créés', 'type' => 'number'],
                        ['key' => 'credit_cdi_amount', 'label' => 'Montant', 'type' => 'number'],
                    ]],
                    ['label' => '24 — TOTAL CRÉDIT D’IMPÔT', 'fields' => [
                        ['key' => 'credit_total', 'label' => 'Montant', 'type' => 'number'],
                    ]],
                ],
            ],
            [
                'title' => '03-6 — Régularisation',
                'rows' => [
                    ['label' => '25 — Régularisation', 'fields' => [
                        ['key' => 'regularization_its', 'label' => 'Impôts sur les salaires des salariés (ITS salariés)', 'type' => 'number'],
                        ['key' => 'regularization_ce', 'label' => 'Contribution employeur (CE)', 'type' => 'number'],
                        ['key' => 'regularization_cn', 'label' => 'Contribution nationale à la charge de l’employeur (CN)', 'type' => 'number'],
                        ['key' => 'regularization_total', 'label' => 'Total régularisation', 'type' => 'number'],
                    ]],
                    ['label' => 'Totaux de la déclaration', 'fields' => [
                        ['key' => 'total_payable', 'label' => 'Montant total à payer', 'type' => 'number'],
                        ['key' => 'amount_to_carry_forward', 'label' => 'Montant à reporter', 'type' => 'number'],
                        ['key' => 'dgi_reference', 'label' => 'Référence DGI (après dépôt)', 'type' => 'text'],
                    ]],
                ],
            ],
            [
                'title' => 'Déclaration transmise par',
                'rows' => [
                    ['label' => 'Déclarant', 'fields' => [
                        ['key' => 'declarant_name', 'label' => 'Nom et prénoms', 'type' => 'text'],
                        ['key' => 'declarant_title', 'label' => 'Qualité', 'type' => 'text'],
                        ['key' => 'declaration_place', 'label' => 'Lieu', 'type' => 'text'],
                        ['key' => 'declaration_date', 'label' => 'Date', 'type' => 'text'],
                    ]],
                ],
            ],
        ];
    }

    public function validationRules(): array
    {
        $rules = [];
        foreach ($this->formSections() as $section) {
            foreach ($section['rows'] as $row) {
                foreach ($row['fields'] as $field) {
                    $rules[$field['key']] = $field['type'] === 'number'
                        ? ['nullable', 'numeric', 'min:0', 'max:99999999999999']
                        : ['nullable', 'string', 'max:255'];
                }
            }
        }

        return $rules;
    }

    public function build(Company $company, int $year, int $month, ?array $savedFields = null): array
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $payslips = Payslip::query()
            ->where('company_id', $company->id)
            ->whereBetween('period_start', [$start->toDateString(), $end->toDateString()])
            ->with('items')
            ->get();

        $incomeTax = (float) $payslips->sum('income_tax');
        if ($incomeTax <= 0) {
            $incomeTax = (float) $payslips
                ->flatMap(fn (Payslip $payslip) => $payslip->items)
                ->filter(function ($item): bool {
                    $name = mb_strtolower((string) $item->name);

                    return $item->type === 'tax'
                        || str_contains($name, 'its')
                        || (str_contains($name, 'impôt') && str_contains($name, 'salaire'));
                })
                ->sum('amount');
        }
        $familyTaxReduction = (float) $payslips
            ->flatMap(fn (Payslip $payslip) => $payslip->items)
            ->filter(function ($item): bool {
                $name = mb_strtolower((string) $item->name);

                return $item->type === 'tax_credit'
                    || str_contains($name, 'ricf')
                    || str_contains($name, 'charges de famille');
            })
            ->sum('amount');

        $defaults = array_fill_keys(array_keys($this->validationRules()), null);
        $defaults['company_name'] = $company->name;
        $defaults['ncc'] = $company->ncc ?: $company->tax_id;
        $defaults['address'] = $company->address;
        $defaults['phone'] = $company->phone;
        foreach ($this->formSections() as $section) {
            foreach ($section['rows'] as $row) {
                foreach ($row['fields'] as $field) {
                    if (array_key_exists('defaultValue', $field)) {
                        $defaults[$field['key']] = $field['defaultValue'];
                    }
                }
            }
        }
        if ($payslips->isNotEmpty()) {
            $defaults['salary_amount'] = $payslips->sum('gross_salary');
            $defaults['salary_headcount'] = $payslips->pluck('employee_id')->unique()->count();
            $defaults['taxable_total_its'] = $payslips->sum('taxable_income');
            $defaults['gross_income_tax'] = $incomeTax + $familyTaxReduction;
            $defaults['family_tax_reduction'] = $familyTaxReduction;
            $defaults['net_income_tax'] = $incomeTax;
        }
        $itsFields = $savedFields === null ? $defaults : array_replace($defaults, $savedFields);

        return [
            'year' => $year,
            'month' => $month,
            'periodLabel' => mb_strtoupper($start->locale('fr')->translatedFormat('F Y')),
            'payrollCount' => $payslips->count(),
            'employeeCount' => $payslips->pluck('employee_id')->unique()->count(),
            'grossPayroll' => (float) $payslips->sum('gross_salary'),
            'taxablePayroll' => (float) $payslips->sum('taxable_income'),
            'incomeTax' => $incomeTax,
            'itsFields' => $itsFields,
        ];
    }
}
