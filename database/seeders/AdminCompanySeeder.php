<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminCompanySeeder extends Seeder
{
    /**
     * Ancien identifiant historique, conservé uniquement pour les bases
     * existantes. En production, l'email vient de ADMIN_EMAIL.
     */
    private const LEGACY_EMAIL = 'admin@fiducia-africa.local';

    public function run(): void
    {
        $company = Company::withTrashed()
            ->where('slug', 'fiducia-africa')
            ->first();

        if (! $company) {
            $company = Company::create([
                'name' => 'FIDUCIA AFRICA Conseil & Finance',
                'slug' => 'fiducia-africa',
                'short_name' => 'FIDUCIA AFRICA',
                'email' => 'contact@fiducia-africa.local',
                'currency' => 'XOF',
                'timezone' => 'Africa/Abidjan',
                'is_active' => true,
            ]);
        }

        $email = trim((string) env('ADMIN_EMAIL', '')) ?: self::LEGACY_EMAIL;
        $password = (string) env('ADMIN_PASSWORD', '');

        $user = User::where('email', $email)->first();

        // Aucun compte : on le crée. En production, on refuse le mot de passe
        // par défaut et on exige ADMIN_PASSWORD (12 caractères minimum).
        if (! $user) {
            if (app()->environment('production')) {
                if ($password === '' || Str::length($password) < 12) {
                    $this->command?->error(
                        'Compte admin non créé : définissez ADMIN_EMAIL et ADMIN_PASSWORD '
                        . '(12 caractères minimum) dans les variables d\'environnement, '
                        . 'puis redéployez. À défaut, utilisez ADMIN_RESET_PASSWORD.'
                    );

                    return;
                }
            } elseif ($password === '') {
                // Développement / tests locaux uniquement.
                $password = 'password';
            }

            $user = User::create([
                'name' => 'Administrateur FIDUCIA AFRICA',
                'email' => $email,
                'password' => Hash::make($password),
                'email_verified_at' => now(),
                'must_change_password' => true,
            ]);
        }

        if (! $user->companies()->where('companies.id', $company->id)->exists()) {
            $user->companies()->attach($company->id, [
                'role' => 'super-admin',
                'is_active' => true,
            ]);
        }

        $user->syncRoles(['super-admin']);
    }
}
