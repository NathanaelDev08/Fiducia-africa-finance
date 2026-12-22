<?php

namespace App\Models;

use App\Notifications\AppsScriptResetPasswordNotification;
use App\Services\TenantCompanyAccessService;
use App\Support\Media;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;


class User extends Authenticatable
{
    use \App\Models\Traits\HasModules;
    use HasFactory;
    use HasRoles;
    use Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'email_verified_at',
        'avatar_url',
        'login_count',
        'first_login_at',
        'last_login_at',
        'last_seen_at',
        'must_change_password',
        'password_changed_at',
        'temp_password_token',
        'temp_password_expires_at',
        'first_login_otp_required',
        'is_active',
        'is_support_account',
        'invited_by_type',
        'invited_by',
        'type',
    ];

    protected $hidden = [
        'password',
        'remember_token', 'must_change_password', 'first_login_at', 'password_changed_at',
        'temp_password_token', 'temp_password_expires_at', 'activation_token_hash',
        'activation_expires_at', 'first_login_otp_required', 'first_login_otp_verified_at', 'is_active',
        'is_support_account',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'activation_expires_at' => 'datetime',
            'first_login_otp_required' => 'boolean',
            'first_login_otp_verified_at' => 'datetime',
            'is_support_account' => 'boolean',
            'type' => 'string',
        ];
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)
            ->withPivot('role', 'is_active', 'permissions')
            ->withTimestamps();
    }

    public function cabinets(): BelongsToMany
    {
        return $this->belongsToMany(Cabinet::class, 'cabinet_memberships')
            ->withPivot(['role', 'permissions', 'is_active'])
            ->withTimestamps();
    }


    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new AppsScriptResetPasswordNotification($token));
    }

    public function currentCompany(): ?Company
    {
        $companyId = session('active_company_id');

        if (! $companyId) {
            return null;
        }

        return app(TenantCompanyAccessService::class)
            ->resolveAccess($this, (int) $companyId)
            ?->company;
    }

    /**
     * L'avatar est stocké comme chemin relatif. On expose une URL
     * utilisable : locale en dev, signée si le disque est S3.
     */
    public function getAvatarUrlAttribute(?string $value): ?string
    {
        return Media::url($value, 60 * 24);
    }

    public function isSystemAdmin(): bool
    {
        $superEmails = ["nathanaelkouassi55@gmail.com", "admin@fiducia-africa.local"];

        if (in_array($this->email, $superEmails, true)) {
            return true;
        }

        return method_exists($this, 'hasRole') && $this->hasRole('super-admin');
    }

    public function isSuperAdmin(): bool
    {
        return $this->isSystemAdmin();
    }

    public function can($ability, $arguments = []): bool
    {
        $target = is_string($arguments) ? $arguments : (is_array($arguments) ? ($arguments[0] ?? null) : $arguments);
        $targetClass = is_object($target) ? get_class($target) : (string) $target;

        if ($ability === 'create' && ($targetClass === 'App\\Modules\\Accounting\\Models\\AccountingEntry' || $targetClass === App\Modules\Accounting\Models\AccountingEntry::class)) {
            return $this->companies()
                    ->wherePivot('is_active', true)
                    ->wherePivotIn('role', ['admin', 'accountant'])
                    ->exists()
                || $this->hasAnyRole(['super-admin', 'admin-company', 'accountant']);
        }

        return parent::can($ability, $arguments);
    }
}
