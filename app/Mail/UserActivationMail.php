<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class UserActivationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $activationUrl,
        public string $invitedBy,
    ) {}

    public function build(): self
    {
        $roleLabels = [
            'admin' => 'Administrateur d’entreprise',
            'admin-company' => 'Administrateur d’entreprise',
            'accountant' => 'Comptable',
            'hr-manager' => 'Responsable RH',
            'payroll-manager' => 'Gestionnaire de paie',
            'tax-manager' => 'Fiscaliste',
            'commercial' => 'Commercial',
            'auditor' => 'Auditeur',
            'manager' => 'Manager',
            'employee' => 'Employé',
        ];
        $memberships = $this->user->companies()
            ->wherePivot('is_active', true)
            ->get()
            ->map(static function ($company) use ($roleLabels): array {
                $role = (string) ($company->pivot->role ?? 'employee');

                return [
                    'name' => $company->name,
                    'role' => $roleLabels[$role] ?? $role,
                ];
            });
        $moduleAccess = $this->user->modules()
            ->wherePivot('can_view', true)
            ->get()
            ->map(static function ($module): array {
                $actions = [
                    'can_view' => 'Voir',
                    'can_create' => 'Créer',
                    'can_edit' => 'Modifier',
                    'can_delete' => 'Supprimer',
                ];

                return [
                    'name' => $module->name,
                    'actions' => collect($actions)
                        ->filter(fn ($label, $permission) => (bool) $module->pivot->{$permission})
                        ->values()
                        ->all(),
                ];
            });

        return $this->subject('FIDUCIA AFRICA - Activez votre compte')
            ->view('emails.user-activation', [
                'memberships' => $memberships,
                'moduleAccess' => $moduleAccess,
                'loginUrl' => route('login'),
            ]);
    }
}
