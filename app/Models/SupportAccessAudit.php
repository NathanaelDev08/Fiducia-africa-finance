<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportAccessAudit extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'support_access_request_id',
        'actor_user_id',
        'action',
        'http_method',
        'route_name',
        'response_status',
        'metadata',
        'created_at',
    ];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'created_at' => 'datetime'];
    }

    public function supportAccessRequest(): BelongsTo
    {
        return $this->belongsTo(SupportAccessRequest::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
