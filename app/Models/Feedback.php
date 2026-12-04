<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Feedback extends Model
{
    public const CATEGORY_BUG = 'bug';

    public const CATEGORY_SUGGESTION = 'suggestion';

    public const CATEGORY_OTHER = 'autre';

    public const CATEGORIES = [self::CATEGORY_BUG, self::CATEGORY_SUGGESTION, self::CATEGORY_OTHER];

    public const STATUS_NEW = 'new';

    public const STATUS_READ = 'read';

    public const STATUS_ARCHIVED = 'archived';

    public const STATUSES = [self::STATUS_NEW, self::STATUS_READ, self::STATUS_ARCHIVED];

    protected $table = 'feedback';

    protected $fillable = [
        'user_id',
        'company_id',
        'category',
        'rating',
        'message',
        'page_url',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
