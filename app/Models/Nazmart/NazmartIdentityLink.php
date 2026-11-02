<?php

namespace App\Models\Nazmart;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * GrowthBoost-side identity mapping: growthboost user -> nazmart user.
 */
class NazmartIdentityLink extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROVISIONING = 'provisioning';
    public const STATUS_LINKED = 'linked';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'uid',
        'user_id',
        'nazmart_user_id',
        'status',
        'attempts',
        'last_error',
    ];

    protected $casts = [
        'attempts' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $model->uid = $model->uid ?? (string) Str::uuid();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isLinked(): bool
    {
        return $this->status === self::STATUS_LINKED && $this->nazmart_user_id !== null;
    }
}
