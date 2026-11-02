<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentPlanItem extends Model
{
    protected $fillable = [
        'content_plan_id',
        'scheduled_date',
        'theme',
        'platform',
        'content_id',
        'status',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ContentPlan::class, 'content_plan_id');
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }
}
