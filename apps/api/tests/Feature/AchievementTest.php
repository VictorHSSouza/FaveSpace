<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\ChallengeEntry;
use App\Models\Character;
use App\Models\CharacterQuote;
use App\Models\FranchiseList;
use App\Models\User;
use App\Services\Achievements;
use App\Services\PushNotifier;
use App\Services\PushPreferences;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AchievementTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_progress_and_earned_achievements_come_from_what_already_exists(): void
    {
        $user = $this->user();
        $lists = FranchiseList::factory()->count(3)->create(['user_id' => $user->id]);
        $lists[0]->reviews()->create(['review' => 'Ótimo', 'visibility' => 'private']);
        $lists[0]->reviews()->create(['review' => 'Ótimo, versão 2', 'visibility' => 'private']);
        $challenge = Challenge::create(['slug' => 'melhor-vilao', 'title' => 'Melhor vilão', 'group_size' => 1, 'max_picks' => 5, 'status' => 'active']);
        ChallengeEntry::create(['challenge_id' => $challenge->id, 'user_id' => $user->id, 'visibility' => 'public']);
        CharacterQuote::create(['character_id' => Character::factory()->create()->id, 'text' => 'Frase', 'language' => 'pt-BR', 'is_spoiler' => false, 'status' => 'approved', 'submitted_by' => $user->id]);

        $response = $this->actingAs($user, 'sanctum')->getJson("/api/v1/users/{$user->id}/achievements")->assertOk()
            ->assertJsonPath('meta.total', count(Achievements::CATALOG))
            ->assertJsonPath('meta.earned', 4);
        $items = collect($response->json('data'))->keyBy('key');
        $this->assertNotNull($items['first_anime']['earned_at']);
        $this->assertNotNull($items['first_review']['earned_at']);
        $this->assertNotNull($items['first_challenge']['earned_at']);
        $this->assertNotNull($items['quote_approved']['earned_at']);
        $this->assertNull($items['library_10']['earned_at']);
        $this->assertSame(3, $items['library_10']['progress']);
        $this->assertSame(1, $items['reviews_10']['progress'], 'Versões da mesma resenha contam uma vez.');
    }

    public function test_own_achievements_stay_in_the_list_already_read(): void
    {
        $user = $this->user();
        FranchiseList::factory()->count(10)->create(['user_id' => $user->id]);
        $notices = fn () => $this->getJson('/api/v1/notifications')->assertOk()->json('data');
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/achievements/check')->assertOk()->assertJsonCount(2, 'data');
        $this->postJson('/api/v1/me/achievements/check')->assertOk()->assertJsonCount(0, 'data');

        $this->assertCount(1, $notices(), 'Ganhas juntas, um aviso só');
        $this->assertSame(['achievement', null, null, ['name' => 'Primeiro passo', 'icon' => 'list', 'count' => 2]], array_values(array_intersect_key($notices()[0], array_flip(['kind', 'actor', 'target', 'achievement']))));
        $this->assertNotNull($notices()[0]['read_at']);
        $this->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.unread', 0);
    }

    public function test_what_others_make_happen_is_announced_without_a_visit(): void
    {
        $user = $this->user();
        $fans = User::factory()->count(11)->create(['email_verified_at' => now()]);
        foreach ($fans as $index => $fan) {
            $fan->assignRole('user');
            $this->actingAs($fan, 'sanctum')->postJson("/api/v1/users/{$user->id}/follow")->assertOk();
            $this->assertSame($index < 9 ? 0 : 1, $user->notifications()->where('social_kind', 'achievement')->count());
        }
        $quote = CharacterQuote::create(['character_id' => Character::factory()->create(['source' => config('services.anime.provider')])->id, 'text' => 'Frase', 'language' => 'pt-BR', 'is_spoiler' => false, 'status' => 'pending', 'submitted_by' => $user->id]);
        $admin = User::factory()->create(['email_verified_at' => now()])->assignRole('admin');
        foreach (['approved', 'rejected', 'approved'] as $status) {
            $this->actingAs($admin, 'sanctum')->patchJson("/api/v1/moderation/character-quotes/{$quote->id}", ['status' => $status])->assertOk();
        }

        $unread = $user->notifications()->reorder()->where('social_kind', 'achievement')->whereNull('read_at')->orderBy('created_at')->get();
        $this->assertEqualsCanonicalizing([['followers_10'], ['quote_approved']], $unread->pluck('data.keys')->all());
        $push = app(PushNotifier::class)->social($user->fresh(), $unread->first()->id, false)['payload']['notification'];
        $this->assertStringStartsWith('Conquista desbloqueada: ', $push['title']);
        $this->assertStringEndsWith('/perfil#conquistas', $push['navigate']);
        PushPreferences::update($user, ['achievements' => false]);
        $this->assertNull(app(PushNotifier::class)->social($user->fresh(), $unread->first()->id, false));
    }

    public function test_a_failed_check_does_not_undo_or_break_the_follow(): void
    {
        [$user, $fan] = [$this->user(), $this->user()];
        Exceptions::fake([QueryException::class]);
        Schema::rename('user_achievements', 'user_achievements_off');
        $this->actingAs($fan, 'sanctum')->postJson("/api/v1/users/{$user->id}/follow")->assertOk();
        Schema::rename('user_achievements_off', 'user_achievements');

        $this->assertDatabaseHas('follows', ['follower_id' => $fan->id, 'following_id' => $user->id]);
        Exceptions::assertReported(QueryException::class);
    }

    public function test_tier_list_complete_needs_ten_animes_all_with_a_tier(): void
    {
        $user = $this->user();
        $lists = FranchiseList::factory()->count(10)->create(['user_id' => $user->id]);
        $this->actingAs($user, 'sanctum');
        $complete = fn () => collect($this->getJson("/api/v1/users/{$user->id}/achievements")->json('data'))->firstWhere('key', 'tier_complete')['earned_at'];

        $this->assertNull($complete());
        $tier = $this->getJson('/api/v1/me/tier-settings/franchise')->assertOk()->json('data.tiers.0.id');
        FranchiseList::whereKey($lists->pluck('id'))->update(['tier_id' => $tier]);
        $this->assertNotNull($complete());

        FranchiseList::whereKey($lists[0]->id)->update(['tier_id' => null]);
        $this->assertNotNull($complete(), 'Conquista ganha não se perde.');
    }

    public function test_new_achievements_are_reported_once(): void
    {
        $user = $this->user();
        FranchiseList::factory()->create(['user_id' => $user->id]);
        $this->actingAs($user, 'sanctum');

        $this->postJson('/api/v1/me/achievements/check')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.key', 'first_anime');
        $this->postJson('/api/v1/me/achievements/check')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_private_profiles_show_only_earned_achievements_to_strangers(): void
    {
        $owner = $this->user(['visibility' => 'private']);
        FranchiseList::factory()->create(['user_id' => $owner->id]);
        $stranger = $this->user();

        $response = $this->actingAs($stranger, 'sanctum')->getJson("/api/v1/users/{$owner->id}/achievements")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.key', 'first_anime');
        $this->assertArrayNotHasKey('progress', $response->json('data.0'));

        DB::table('user_blocks')->insert(['blocker_id' => $owner->id, 'blocked_id' => $stranger->id]);
        $this->getJson("/api/v1/users/{$owner->id}/achievements")->assertNotFound();
    }

    public function test_first_steps_trail_ends_with_its_own_achievement(): void
    {
        $user = $this->user(['created_at' => '2026-12-20 10:00:00']);
        $other = $this->user();
        $this->actingAs($user, 'sanctum');
        $trail = fn () => collect($this->getJson("/api/v1/users/{$user->id}/achievements")->assertOk()->json('data'))
            ->where('group', 'first_steps')->keyBy('key');

        $this->assertSame(Achievements::steps(), $trail()->keys()->reject(fn (string $key) => $key === 'first_steps_done')->values()->all());
        $this->assertSame(count(Achievements::steps()), Achievements::CATALOG['first_steps_done']['target']);
        $this->assertSame(0, $trail()['first_steps_done']['progress']);

        $tier = $this->getJson('/api/v1/me/tier-settings/franchise')->assertOk()->json('data.tiers.0.id');
        $list = FranchiseList::factory()->create(['user_id' => $user->id, 'score' => 8, 'tier_id' => $tier]);
        DB::table('character_lists')->insert(['user_id' => $user->id, 'character_id' => Character::factory()->create()->id, 'score' => 9, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('follows')->insert(['follower_id' => $user->id, 'following_id' => $other->id]);
        $list->reviews()->create(['review' => 'Ótimo', 'visibility' => 'private']);
        $challenge = Challenge::create(['slug' => 'melhor-heroi', 'title' => 'Melhor herói', 'group_size' => 1, 'max_picks' => 5, 'status' => 'active']);
        ChallengeEntry::create(['challenge_id' => $challenge->id, 'user_id' => $user->id, 'visibility' => 'public']);
        $this->assertSame(7, $trail()['first_steps_done']['progress']);
        $this->assertNull($trail()['first_steps_done']['earned_at']);

        $this->putJson('/api/v1/profile/me', ['bio' => 'Fã de shounen'])->assertOk();
        $this->assertNotNull($trail()['first_steps_done']['earned_at']);
        $this->assertSame(['profile_bio', 'first_steps_done'], collect($this->postJson('/api/v1/me/achievements/check')->json('data'))
            ->pluck('key')->intersect(['profile_bio', 'first_steps_done'])->values()->all(), 'Conta nova vê o toast.');
    }

    public function test_older_accounts_get_the_new_steps_without_a_toast(): void
    {
        $user = $this->user(['created_at' => '2026-10-01 10:00:00', 'bio' => 'Já tinha bio']);
        FranchiseList::factory()->create(['user_id' => $user->id, 'score' => 7]);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/achievements/check')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.key', 'first_anime');
        $this->assertDatabaseHas('user_achievements', ['user_id' => $user->id, 'key' => 'first_score']);
        $this->assertDatabaseHas('user_achievements', ['user_id' => $user->id, 'key' => 'profile_bio']);
        $notices = $user->notifications()->where('social_kind', 'achievement')->get();
        $this->assertSame([['first_anime']], $notices->pluck('data.keys')->all(), 'Os passos novos não viram aviso.');
    }

    private function user(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole('user');

        return $user;
    }
}
