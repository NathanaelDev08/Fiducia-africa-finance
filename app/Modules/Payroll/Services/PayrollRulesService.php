<?php

namespace App\Modules\Payroll\Services;

use App\Models\Company;
use App\Models\Setting;
use Illuminate\Validation\ValidationException;
use JsonException;
use UnexpectedValueException;

class PayrollRulesService
{
    public function defaults(): array
    {
        $rules = config('ivorian_payroll');
        if (is_array($rules)) {
            return $rules;
        }

        $configPath = config_path('ivorian_payroll.php');
        if (! is_file($configPath)) {
            throw new UnexpectedValueException('Le fichier de configuration des règles de paie est introuvable.');
        }

        $rules = require $configPath;
        if (! is_array($rules)) {
            throw new UnexpectedValueException('Le fichier de configuration des règles de paie doit retourner un tableau.');
        }

        return $rules;
    }

    public function forCompany(Company $company): array
    {
        $stored = Setting::query()
            ->where('company_id', $company->id)
            ->where('key', 'payroll_rules')
            ->value('value');

        if ($stored === null || $stored === '') {
            return $this->defaults();
        }

        try {
            $overrides = json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new UnexpectedValueException('Les paramètres de paie enregistrés sont illisibles.', previous: $exception);
        }

        if (! is_array($overrides)) {
            throw new UnexpectedValueException('Les paramètres de paie enregistrés ont un format invalide.');
        }

        return array_replace_recursive($this->defaults(), $overrides);
    }

    public function saveForCompany(Company $company, array $rules): array
    {
        $this->assertValidBrackets($rules['its']['brackets'] ?? []);

        $merged = array_replace_recursive($this->defaults(), $rules);
        Setting::updateOrCreate(
            ['company_id' => $company->id, 'key' => 'payroll_rules'],
            [
                'value' => json_encode($rules, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'group' => 'payroll',
            ]
        );

        return $merged;
    }

    private function assertValidBrackets(array $brackets): void
    {
        if (count($brackets) !== 6) {
            throw ValidationException::withMessages([
                'payroll_rules.its.brackets' => 'Le barème ITS doit contenir exactement six tranches.',
            ]);
        }

        $previousUpper = null;
        $previousRate = -1;

        foreach (array_values($brackets) as $index => $bracket) {
            $lower = (float) ($bracket['lower'] ?? -1);
            $upper = $bracket['upper'] ?? null;
            $rate = (float) ($bracket['marginal_rate'] ?? -1);

            if (
                $lower < 0
                || $rate < 0
                || $rate > 100
                || ($index === 0 && $lower !== 0.0)
                || ($index > 0 && $lower !== (float) $previousUpper)
                || $rate < $previousRate
            ) {
                throw ValidationException::withMessages([
                    "payroll_rules.its.brackets.{$index}" => 'Les seuils doivent être continus et les taux marginaux croissants ou égaux.',
                ]);
            }

            if ($index === count($brackets) - 1) {
                if ($upper !== null) {
                    throw ValidationException::withMessages([
                        "payroll_rules.its.brackets.{$index}.upper" => 'La dernière tranche doit rester sans plafond.',
                    ]);
                }
            } elseif (! is_numeric($upper) || (float) $upper <= $lower) {
                throw ValidationException::withMessages([
                    "payroll_rules.its.brackets.{$index}.upper" => 'Le plafond doit être supérieur à la borne inférieure.',
                ]);
            }

            $previousUpper = $upper;
            $previousRate = $rate;
        }
    }
}
