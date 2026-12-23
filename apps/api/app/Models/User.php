<?php

namespace App\Models;

use App\Notifications\ResetAccountPassword;
use App\Notifications\VerifyAccountEmail;
use App\Services\AudienceAccess;
use App\Services\Avatars;
use App\Services\Realtime;
use App\Services\Usernames;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Hidden(['password', 'remember_token', 'pending_email'])]
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'username',
        'bio',
        'visibility', 'default_visibility', 'show_spoilers', 'message_privacy',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'push_preferences',
        'favorites_visibility',
        'last_login_at',
        'last_seen_at',
        'password_changed_at',
        'google_id',
    ];

    /**
     * A coluna guarda o caminho da foto enviada (ou um link antigo); quem lê recebe o endereço.
     * Gravar passa por App\Services\Avatars.
     *
     * @return Attribute<string|null, never>
     */
    protected function avatar(): Attribute
    {
        return Attribute::get(fn (?string $value) => Avatars::url($value));
    }

    /** Idioma dos e-mails de conta. As respostas da API continuam em inglês: a interface as traduz. */
    public function preferredLocale(): string
    {
        return 'pt_BR';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'onboarded_at' => 'datetime',
            'username_changed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'password' => 'hashed',
            'show_spoilers' => 'boolean',
            'push_preferences' => 'array',
        ];
    }

    /** Permissões que liberam telas de administração. */
    public const ADMIN_PERMISSIONS = ['users.manage', 'character.quotes.manage', 'character.nicknames.manage', 'challenges.manage', 'descriptions.manage', 'roles.manage', 'accounts.access'];

    /** Conta oficial do site, criada por `users:create-admin`. O nome é reservado a todas as outras. */
    public const OFFICIAL_USERNAME = 'favespace';

    /**
     * O que se digita para entrar, já normalizado: o e-mail em minúsculas ou o nome de usuário
     * sem o `@` e em minúsculas. Com `@` no meio é e-mail; só no começo, nome de usuário.
     *
     * @return array{field: 'email'|'username', value: string}
     */
    public static function loginIdentifier(string $login): array
    {
        $login = trim($login);

        return str_contains(ltrim($login, '@'), '@')
            ? ['field' => 'email', 'value' => Str::lower($login)]
            : ['field' => 'username', 'value' => Usernames::normalize($login)];
    }

    /** Conta de quem está entrando, pelo e-mail ou pelo nome de usuário atual, sem diferenciar maiúsculas. */
    public static function findForLogin(string $login): ?self
    {
        ['field' => $field, 'value' => $value] = self::loginIdentifier($login);

        return $value === '' ? null : self::query()->whereRaw("lower({$field}) = ?", [$value])->first();
    }

    /**
     * A própria pessoa, para a sessão dela: os dados da conta e o que ela pode administrar.
     *
     * @return array<string, mixed>
     */
    public function sessionData(): array
    {
        return [
            ...$this->attributesToArray(),
            // Termos novos (ou nunca aceitos): a interface pede o aceite antes de continuar.
            'terms_required' => $this->terms_version !== config('legal.version'),
            // Troca de e-mail esperando o link enviado ao endereço novo.
            'pending_email' => $this->pending_email,
            'permissions' => $this->getAllPermissions()->pluck('name')->intersect(self::ADMIN_PERMISSIONS)->sort()->values()->all(),
            'realtime_key' => Realtime::key(),
            // Conta criada pelo Google não tem senha própria até criar uma (ou usar "Esqueci a senha").
            'has_password' => $this->password_changed_at !== null,
            'google_linked' => $this->google_id !== null,
            // Animes cujas resenhas a interface esconde atrás de um aviso.
            'hidden_review_franchise_ids' => DB::table('hidden_review_franchises')->where('user_id', $this->id)->orderBy('id')->pluck('franchise_id')->all(),
        ];
    }

    public function franchiseLists()
    {
        return $this->hasMany(FranchiseList::class);
    }

    public function closeFriendMemberships(): HasMany
    {
        return $this->hasMany(CloseFriendMembership::class, 'owner_id');
    }

    public function scopeAudienceVisibleTo(Builder $query, User $viewer): Builder
    {
        return AudienceAccess::profile($query->active()->whereNotIn($query->qualifyColumn('id'), $viewer->blockedUserIds()), $viewer, $query->qualifyColumn('visibility'), $query->qualifyColumn('id'));
    }

    public function scopeWithAudienceState(Builder $query, User $viewer): Builder
    {
        $access = self::query()->from('users as audience_profiles')->selectRaw('1')
            ->whereColumn('audience_profiles.id', 'users.id')->whereNull('audience_profiles.suspended_at')
            ->whereNotIn('audience_profiles.id', $viewer->blockedUserIds());
        AudienceAccess::profile($access, $viewer, 'audience_profiles.visibility', 'audience_profiles.id');

        return $query->addSelect('users.*')->selectSub($access->limit(1), 'viewer_can_view_content')->withExists([
            'followers as viewer_follows' => fn ($users) => $users->where('follows.follower_id', $viewer->id),
            'followers as viewer_notify_activity' => fn ($users) => $users->where('follows.follower_id', $viewer->id)->where('follows.notify_activity', true),
            'following as follows_viewer' => fn ($users) => $users->where('follows.following_id', $viewer->id),
            'closeFriendMemberships as viewer_is_close_friend' => fn ($members) => $members->where('member_id', $viewer->id),
        ])->withExists(['followRequests as viewer_follow_requested' => fn ($requests) => $requests->where('requester_id', $viewer->id)])
            ->withMax(['followRequests as follow_request_id' => fn ($requests) => $requests->where('requester_id', $viewer->id)], 'id');
    }

    public function followRequests(): HasMany
    {
        return $this->hasMany(FollowRequest::class, 'target_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull($query->getModel()->qualifyColumn('suspended_at'));
    }

    /** Dias entre o pedido de exclusão e a conta ser apagada de vez. */
    public const DELETION_GRACE_DAYS = 30;

    /**
     * Pediu para excluir a conta e ainda está no prazo. O pedido esconde a conta pela mesma marca
     * da suspensão, com o mesmo horário: uma suspensão da moderação depois disso troca a marca.
     */
    public function isPendingDeletion(): bool
    {
        return $this->deletion_requested_at !== null && $this->suspended_at?->equalTo($this->deletion_requested_at) === true;
    }

    /** Contas com exclusão pedida e ainda no prazo. */
    public function scopePendingDeletion(Builder $query): Builder
    {
        return $query->whereNotNull($query->getModel()->qualifyColumn('deletion_requested_at'))
            ->whereColumn($query->getModel()->qualifyColumn('suspended_at'), $query->getModel()->qualifyColumn('deletion_requested_at'));
    }

    /** Pede a exclusão: some para os outros na hora e sai de todos os aparelhos. */
    public function requestDeletion(): void
    {
        $now = now()->startOfSecond();
        $this->forceFill(['suspended_at' => $now, 'deletion_requested_at' => $now])->save();
        $this->revokeAllAccess();
    }

    /** Aceita a versão atual dos Termos de uso e da Política de privacidade. */
    public function acceptTerms(): void
    {
        $this->forceFill(['terms_version' => config('legal.version'), 'terms_accepted_at' => now()])->save();
    }

    /** Voltar dentro do prazo cancela o pedido. */
    public function cancelDeletion(): void
    {
        $this->forceFill(['suspended_at' => null, 'deletion_requested_at' => null])->save();
    }

    /** Aparelhos que recebem notificações. */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function favoriteFolders(): HasMany
    {
        return $this->hasMany(FavoriteFolder::class);
    }

    /**
     * Audiência dos itens novos quando o pedido não diz qual (padrão antigo: privado).
     */
    public function defaultContentVisibility(): string
    {
        return $this->default_visibility ?? 'private';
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
        $this->pushSubscriptions()->delete();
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
