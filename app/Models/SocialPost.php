<?php

namespace App\Models;

use App\Enums\PostStatus;
use App\Models\Core\File;
use App\Traits\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Builder;
class SocialPost extends Model
{
    use HasFactory;

    use HasFactory , Filterable;

    /**
     * Legacy status constants.
     *
     * @deprecated Use \App\Enums\PostStatus instead. The social_posts.status
     * column is an enum of PostStatus int labels ('0','1','2','3'); only
     * these exact strings hit the right labels (a raw int is interpreted by
     * MySQL as a 1-based enum position). The constants below keep the legacy
     * names but now carry the correct labels so any stale reference behaves.
     */
    const STATUS_PENDING = '0';   // PostStatus::PENDING
    const STATUS_SUCCESS = '1';   // PostStatus::SUCCESS
    const STATUS_FAILED = '2';    // PostStatus::FAILED
    const STATUS_SCHEDULED = '3'; // PostStatus::SCHEDULE

    protected $casts = [
        'platform_response' => 'object',
        'hashtags' => 'array',
        'tags' => 'array',
    ];


    protected $guarded = [];


    protected static function booted(){
        static::creating(function (Model $model) {
            $model->uid        = Str::uuid();
        });
    }



    /**
     * Get file
     *
     * @return MorphMany
     */
    public function file(): MorphMany{
        return $this->morphMany(File::class, 'fileable');
    }


    /**
     * Get user
     *
     * @return BelongsTo
     */
    public function user(): BelongsTo{
        return $this->belongsTo(User::class, 'user_id');
    }



    /**
     * Get admin
     *
     * @return BelongsTo
     */
    public function admin(): BelongsTo{
        return $this->belongsTo(Admin::class, 'admin_id');
    }




    /**
     * Get the account of the post
     *
     * @return BelongsTo
     */
    public function account() :BelongsTo{
        return $this->belongsTo(SocialAccount::class, 'account_id');
    }


    /**
     * Get the platform of the post
     *
     * @return BelongsTo
     */
    public function platform() :BelongsTo{
        return $this->belongsTo(MediaPlatform::class, 'platform_id');
    }

    public function postAnalytic()
    {
        return $this->hasOne(PostAnalytic::class, 'social_post_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    


    /**
     * Pending post
     *
     * @param Builder $q
     * @return Builder
     */
    public function scopePending(Builder $q):Builder {
        return $q->where('status',strval(PostStatus::PENDING->value));
    }


    



    /**
     * Success post
     *
     * @param Builder $q
     * @return Builder
     */
    public function scopeSuccess(Builder $q):Builder {
        return $q->where('status',strval(PostStatus::SUCCESS->value));
    }



    /**
     * Scheule post
     *
     * @param Builder $q
     * @return Builder
     */
    public function scopeSchedule(Builder $q):Builder {
        return $q->where('status',strval(PostStatus::SCHEDULE->value));
    }


    

    /**
     * Failed post
     *
     * @param Builder $q
     * @return Builder
     */
    public function scopeFailed(Builder $q):Builder {
        return $q->where('status',strval(PostStatus::FAILED->value));
    }



    /**
     * Postable post
     *
     * @param Builder $q
     * @return Builder
     */
    public function scopePostable(Builder $q):Builder {
        return $q->whereIn('status',[strval(PostStatus::value('PENDING',true)) ,strval(PostStatus::value('SCHEDULE',true))]);
    }


}
