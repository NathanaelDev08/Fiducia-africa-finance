<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Cabinet extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'status', 'company_id'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function companies(): HasMany
    {
        return $this->hasMany(Company::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'cabinet_memberships')
            ->withPivot(['role', 'permissions', 'is_active'])
            ->withTimestamps();
    }

    public function companyAccess(): HasMany
    {
        return $this->hasMany(CabinetCompanyAccess::class);
    }
}
