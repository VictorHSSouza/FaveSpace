<?php

namespace App\Models;

use App\Notifications\ResetAccountPassword;
use App\Notifications\VerifyAccountEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'username',
        'bio',
        'avatar',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function franchiseLists()
    {
        return $this->hasMany(FranchiseList::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull($query->getModel()->qualifyColumn('suspended_at'));
    }

    public function favoriteFolders(): HasMany
    {
        return $this->hasMany(FavoriteFolder::class);
    }

    public function notifications(): MorphMany
    {
        return $this->morphMany(SocialNotification::class, 'notifiable')->latest();
    }

    public function catalogFavorites(): HasMany
    {
        return $this->hasMany(CatalogFavorite::class);
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyAccountEmail);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetAccountPassword($token));
    }

    public function revokeAllAccess(): void
    {
        $this->forceFill(['remember_token' => Str::random(60)])->save();
        $this->tokens()->delete();
        DB::table(config('session.table', 'sessions'))->where('user_id', $this->id)->delete();
    }

    public function blockedUserIds(): Builder
    {
        return UserBlock::select('blocked_id')->where('blocker_id', $this->id)
            ->union(UserBlock::select('blocker_id')->where('blocked_id', $this->id));
    }

    public function hasBlockedInteractionWith(int $userId): bool
    {
        return UserBlock::where(fn ($query) => $query->where('blocker_id', $this->id)->where('blocked_id', $userId))
            ->orWhere(fn ($query) => $query->where('blocker_id', $userId)->where('blocked_id', $this->id))->exists();
    }

    public function animeLists()
    {
        return $this->hasManyThrough(AnimeList::class, FranchiseList::class);
    }

    public function followers()
    {
        return $this->belongsToMany(User::class, 'follows', 'following_id', 'follower_id')
            ->whereNull('suspended_at')->withTimestamps();
    }

    public function following()
    {
        return $this->belongsToMany(User::class, 'follows', 'follower_id', 'following_id')
            ->whereNull('suspended_at')->withTimestamps();
    }
}
