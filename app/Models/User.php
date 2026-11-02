<?php

namespace App\Models;

use App\Enums\StatusEnum;
use App\Models\Admin\Template;
use App\Models\Core\File;
use App\Models\Core\Otp;
use App\Traits\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use Filterable, HasApiTokens, HasFactory ,Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'password',
        'user_name',
        'created_by',
        'updated_by',
        'phone',
        'custom_data',
        'status',
        'kyc_verified',
        'notification_settings',
        'settings',
        'address',
        'muted_admin',
        'last_login',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'settings' => 'object',
        'notification_settings' => 'object',
        'address' => 'object',
        'custom_data' => 'object',
    ];

    protected static function booted()
    {

        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
            $model->created_by = request()->routeIs('admin.*') ? auth_user('admin')?->id : null;
            $model->status = StatusEnum::true->status();

        });

        static::updating(function (Model $model) {
            $model->updated_by = request()->routeIs('admin.*') ? auth_user('admin')?->id : null;
        });

        static::saved(function (Model $model) {
            Cache::forget('system_users');
        });

        static::deleted(function (Model $model) {
            Cache::forget('system_users');
        });
    }

    /**
     * Get the admin who crate the record
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by', 'id')->withDefault([
            'name' => translate('System'),
            'username' => translate('System'),
        ]);
    }

    /**
     * Get the admin who updated a record
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by', 'id')->withDefault([
            'name' => translate('System'),
            'username' => translate('System'),
        ]);
    }

    /**
     * get user files
     */
    public function file(): MorphOne
    {
        return $this->morphOne(File::class, 'fileable');
    }

    /**
     * Get referral user
     */
    public function referral(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referral_id', 'id');
    }

    /**
     * Get all affiliate users
     */
    public function affilateUser(): HasMany
    {
        return $this->hasMany(User::class, 'referral_id', 'id');
    }

    /**
     * Get user OTP
     */
    public function otp(): MorphMany
    {
        return $this->morphMany(Otp::class, 'otpable');
    }

    /**
     * Get all notifications
     */
    public function notifications(): MorphMany
    {
        return $this->morphMany(Notification::class, 'notificationable');
    }

    /**
     * Get all tickets
     */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'user_id')->latest();
    }

    /**
     * Get all subscriptions
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'user_id')->latest();
    }

    /**
     * Get running subscription
     */
    public function runningSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class, 'user_id')->running();
    }

    /**
     * Get all transactions
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class, 'user_id')->latest();
    }

    /**
     * Get all payment logs
     */
    public function paymentLogs(): HasMany
    {
        return $this->hasMany(PaymentLog::class, 'user_id')->latest();
    }

    /**
     * Get withdraw logs
     */
    public function withdraws(): HasMany
    {
        return $this->hasMany(WithdrawLog::class, 'user_id')->latest();
    }

    /**
     * Get pending withdraws
     */
    public function pendingWithdraws(): HasMany
    {
        return $this->withdraws()->pending();
    }

    /**
     * Get active users
     */
    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', StatusEnum::true->status());
    }

    /**
     * Get banned users
     */
    public function scopeBanned(Builder $q): Builder
    {
        return $q->where('status', StatusEnum::false->status());
    }

    /**
     * Get KYC verified users
     */
    public function scopeKycverified(Builder $q): Builder
    {
        return $q->where('is_kyc_verified', StatusEnum::true->status());
    }

    /**
     * Get KYC banned user
     */
    public function scopeKycbanned(Builder $q): Builder
    {
        return $q->where('is_kyc_verified', StatusEnum::false->status());
    }

    /**
     * Get all of the templates for the User
     */
    public function templates(): HasMany
    {
        return $this->hasMany(AiTemplate::class, 'user_id', 'id');
    }

    /**
     * Get all of the template usages for the AiTemplate
     */
    public function templateUsages(): HasMany
    {
        return $this->hasMany(TemplateUsage::class, 'user_id');
    }

    /**
     * Get all of the kyc logs
     */
    public function kycLogs(): HasMany
    {
        return $this->hasMany(KycLog::class, 'user_id');
    }

    /**
     * Get all of credit logs
     */
    public function creditLogs(): HasMany
    {
        return $this->hasMany(CreditLog::class, 'user_id');
    }

    /**
     * Get all of social accounts
     */
    public function accounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class, 'user_id');
    }

    /**
     * Get all of social post
     */
    public function posts(): HasMany
    {
        return $this->hasMany(SocialPost::class, 'user_id');
    }

    /**
     * Get all of social wevhook logs
     */
    public function webhookLogs(): HasMany
    {
        return $this->hasMany(PostWebhookLog::class, 'user_id');
    }

    /**
     * Get all of credit logs
     *
     * @return HasMany
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function affiliates(): HasMany
    {
        return $this->hasMany(AffiliateLog::class, 'user_id');
    }

    public function communities(): BelongsToMany
    {
        return $this->belongsToMany(Community::class, 'community_members', 'user_id', 'community_id')
            ->withPivot('role', 'status', 'approved_at')
            ->withTimestamps();
    }

    public function communityProfile(): HasOne
    {
        return $this->hasOne(CommunityMemberProfile::class);
    }

    public function communityPosts(): HasMany
    {
        return $this->hasMany(CommunityPost::class);
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'community_follows', 'following_id', 'follower_id')
            ->withTimestamps();
    }

    public function following(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'community_follows', 'follower_id', 'following_id')
            ->withTimestamps();
    }

    public function blockedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'community_blocks', 'blocker_id', 'blocked_id')
            ->withTimestamps();
    }


    public function hasPushNotificationsEnabled(): bool
    {
        return ($this->notification_settings ?? [])['push_notifications'] ?? true;
    }

    /**
     * Get the country that user bleongs to
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_id')->withDefault([
            'name' => '-',
        ]);
    }

    /**
     * Scope route filter
     */
    public function scopeRoutefilter(Builder $q): Builder
    {

        return $q->when(request()->routeIs('admin.user.banned'), fn (Builder $query): Builder => $query->banned())
            ->when(request()->routeIs('admin.user.active'), fn (Builder $query): Builder => $query->active())
            ->when(request()->routeIs('admin.user.kyc.verfied'), fn (Builder $query): Builder => $query->kycverified())
            ->when(request()->routeIs('admin.user.kyc.banned'), fn (Builder $query): Builder => $query->kycbanned())
            ->when(request()->routeIs('admin.user.banned'), fn (Builder $query): Builder => $query->kycbanned());
    }
}
