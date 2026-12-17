<?php

namespace Tests\Feature;

use App\Jobs\NotifyFollowedActivity;
use App\Jobs\SendPush;
use App\Models\AnimeList;
use App\Models\FeedEvent;
use App\Models\FranchiseList;
use App\Models\PushSubscription;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\PushNotifier;
use App\Services\PushPreferences;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FollowNoticesTest extends TestCase
{
    use RefreshDatabase;

    private int $worked = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
        // O aviso roda na fila, depois da transação: aqui, quando `work` é chamado.
        Queue::fake([NotifyFollowedActivity::class]);
        $this->travelTo('2026-12-15 12:00:00');
    }

    public function test_a_new_follower_is_announced_once_with_what_follow_back_needs(): void
    {
        [$ana, $bia] = [$this->user('Ana'), $this->user('Bia')];
        $this->follow($ana, $bia);
        $notice = $this->notices($bia)[0];
        $this->assertSame(['new_follower', $ana->id, ['type' => 'profile', 'id' => $ana->id, 'owner_id' => null]], [$notice['kind'], $notice['actor']['id'], $notice['target']]);
        $this->assertSame(['visibility' => 'public', 'viewer_follows' => false, 'viewer_follow_requested' => false], $notice['follow_state']);

        $this->follow($bia, $ana);
        $this->assertTrue($this->notices($bia)[0]['follow_state']['viewer_follows']);

        // Deixou de seguir: o aviso some. Seguiu de novo: volta como estava, sem contar como novo.
        $this->actingAs($bia, 'sanctum')->postJson('/api/v1/notifications/read-all')->assertOk();
        $this->actingAs($ana, 'sanctum')->deleteJson("/api/v1/users/{$bia->id}/follow")->assertOk();
        $this->assertSame([], $this->notices($bia));
        $this->follow($ana, $bia);
        $this->assertCount(1, $this->notices($bia));
        $this->assertNotNull($this->notices($bia)[0]['read_at']);

        UserBlock::create(['blocker_id' => $bia->id, 'blocked_id' => $ana->id]);
        $this->assertSame([], $this->notices($bia->fresh()));
    }

    public function test_a_private_profile_gets_the_request_and_not_a_new_follower(): void
    {
        [$ana, $bia] = [$this->user('Ana'), $this->user('Bia')];
        $bia->forceFill(['visibility' => 'private'])->save();
        $request = $this->actingAs($ana, 'sanctum')->postJson("/api/v1/users/{$bia->id}/follow")->assertStatus(202)->json('data.follow_request_id');
        $this->actingAs($bia, 'sanctum')->patchJson("/api/v1/follow-requests/{$request}", ['decision' => 'accepted'])->assertOk();
        $this->assertSame(0, $bia->notifications()->where('social_kind', 'new_follower')->count());
    }

    public function test_the_bell_is_only_for_people_i_follow_and_shows_in_the_profile(): void
    {
        [$ana, $bia] = [$this->user('Ana'), $this->user('Bia')];
        $bell = fn (mixed $on) => $this->actingAs($bia, 'sanctum')->patchJson("/api/v1/users/{$ana->id}/follow", ['notify_activity' => $on]);
        $bell(true)->assertNotFound();
        $this->follow($bia, $ana);
        $bell('talvez')->assertJsonValidationErrors('notify_activity');
        $profile = fn () => $this->getJson("/api/v1/profile/{$ana->id}")->assertOk()->json('data.viewer_notify_activity');
        $this->assertFalse($profile());
        $bell(true)->assertOk()->assertJsonPath('data.notify_activity', true);
        $this->assertTrue($profile());
        // O sininho de cada um é só dele.
        $this->assertFalse($this->actingAs($this->user('Caio'), 'sanctum')->getJson("/api/v1/profile/{$ana->id}")->json('data.viewer_notify_activity'));

        // Deixar de seguir desliga.
        $this->actingAs($bia, 'sanctum')->deleteJson("/api/v1/users/{$ana->id}/follow")->assertOk();
        $this->follow($bia, $ana);
        $this->assertFalse($this->actingAs($bia, 'sanctum')->getJson("/api/v1/profile/{$ana->id}")->json('data.viewer_notify_activity'));
    }

    public function test_review_and_completion_are_announced_only_with_the_bell_on(): void
    {
        [$ana, $bia] = [$this->user('Ana'), $this->user('Bia')];
        $this->follow($bia, $ana);
        $this->list($ana)->reviews()->create(['review' => 'Antes do sininho', 'visibility' => 'public']);
        $this->assertSame([], $this->notices($bia));

        $this->travel(1)->minutes();
        $this->bell($bia, $ana);
        $list = $this->list($ana, 'Frieren');
        $list->update(['score' => 9]);
        $this->assertSame([], $this->notices($bia), 'Nota não avisa');
        $review = $list->reviews()->create(['review' => 'Segredo do final', 'visibility' => 'public']);
        [$notice] = $this->notices($bia);
        $this->assertSame(['followed_activity', $ana->id, ['kind' => 'franchise', 'id' => $review->id], null], [$notice['kind'], $notice['actor']['id'], $notice['review'], $notice['excerpt']]);
        $this->assertSame(['kind' => 'reviewed', 'title' => 'Frieren', 'title_english' => null, 'more' => 0], $notice['activity']);
        $this->assertStringNotContainsString('Segredo', json_encode($notice));

        // Corrigir a resenha não avisa de novo, e o aviso acompanha a versão nova.
        $fixed = $list->reviews()->create(['review' => 'Corrigida', 'visibility' => 'public']);
        $this->assertSame([$fixed->id], array_column(array_column($this->notices($bia), 'review'), 'id'));

        // Passado o intervalo, a conclusão de uma temporada gera outro aviso, que leva à biblioteca dela.
        $this->travel(7)->hours();
        $season = AnimeList::factory()->create(['franchise_list_id' => $list->id]);
        $season->anime->forceFill(['title' => 'Frieren 2', 'title_english' => null])->save();
        $this->complete($season, now());
        [$notice] = $this->notices($bia);
        $this->assertSame(['completed', 'Frieren 2', ['type' => 'entry', 'id' => $list->id, 'owner_id' => $ana->id, 'franchise_id' => $list->franchise_id], null],
            [$notice['activity']['kind'], $notice['activity']['title'], $notice['target'], $notice['anime']]);
    }

    public function test_many_activities_become_one_notice_that_counts_only_what_is_visible(): void
    {
        [$ana, $bia] = [$this->user('Ana'), $this->user('Bia')];
        $this->follow($bia, $ana);
        $this->bell($bia, $ana);
        $first = $this->list($ana, 'Primeiro');
        $this->complete($first, now());
        $this->work();
        $this->travel(1)->hours();
        $first->reviews()->create(['review' => 'Mesmo anime', 'visibility' => 'public']);
        $this->complete($this->list($ana), now());
        $this->list($ana)->reviews()->create(['review' => 'Outro', 'visibility' => 'public']);
        $hidden = $this->list($ana);
        $hidden->forceFill(['visibility' => 'private'])->save();
        $this->complete($hidden, now());
        $secret = $this->list($ana);
        $secret->reviews()->create(['review' => 'Só minha', 'visibility' => 'private']);

        $notices = $this->notices($bia);
        $this->assertCount(1, $notices);
        $this->assertSame(['completed', 'Primeiro', 2], [$notices[0]['activity']['kind'], $notices[0]['activity']['title'], $notices[0]['activity']['more']]);

        // Se a pessoa esconder o anime depois, o aviso some.
        $first->forceFill(['visibility' => 'private'])->save();
        $this->assertSame([], $this->notices($bia));
    }

    public function test_what_the_reader_cannot_see_does_not_use_the_turn(): void
    {
        [$ana, $bia] = [$this->user('Ana'), $this->user('Bia')];
        $this->follow($bia, $ana);
        $this->bell($bia, $ana);
        $this->list($ana)->reviews()->create(['review' => 'Só minha', 'visibility' => 'private']);
        $this->work();
        $this->assertSame(0, $bia->notifications()->count());
        $this->list($ana)->reviews()->create(['review' => 'Pública', 'visibility' => 'public']);
        $this->assertCount(1, $this->notices($bia));
    }

    public function test_the_job_waits_and_checks_again_before_sending(): void
    {
        [$ana, $bia] = [$this->user('Ana'), $this->user('Bia')];
        $this->follow($bia, $ana);
        $this->complete($this->list($ana), now());
        Queue::assertNothingPushed();

        $this->bell($bia, $ana);
        $list = $this->list($ana);
        $this->complete($list, now());
        $job = Queue::pushed(NotifyFollowedActivity::class)[0];
        $this->assertEquals(now()->addMinutes(5), $job->delay);
        // Desmarcou nesses minutos: não é mais novidade.
        $this->complete($list, null);
        $this->work();
        $this->assertSame(0, $bia->notifications()->count());

        // Concluiu e escreveu logo depois: um aviso só, da resenha.
        $this->complete($list, now());
        $list->reviews()->create(['review' => 'Boa', 'visibility' => 'public']);
        $this->assertSame(['reviewed'], array_map(fn ($notice) => $notice['activity']['kind'], $this->notices($bia)));

        // Importar resenhas antigas não é novidade.
        $count = Queue::pushed(NotifyFollowedActivity::class)->count();
        $old = $this->list($ana)->reviews()->make(['review' => 'Antiga', 'visibility' => 'public']);
        $old->created_at = now()->subYear();
        $old->save();
        $this->assertTrue(FeedEvent::where('occurred_at', '<', now()->subMonth())->exists());
        $this->assertCount($count, Queue::pushed(NotifyFollowedActivity::class));
    }

    public function test_a_page_of_notices_does_not_query_per_item(): void
    {
        [$bia, $queries] = [$this->user('Bia'), []];
        foreach ([1, 4] as $people) {
            for ($i = 0; $i < $people; $i++) {
                $ana = $this->user('Ana');
                $this->follow($ana, $bia);
                $this->follow($bia, $ana);
                $this->bell($bia, $ana);
                $this->list($ana)->reviews()->create(['review' => 'Boa', 'visibility' => 'public']);
            }
            // A primeira leitura também carrega as permissões, que ficam guardadas.
            $this->notices($bia);
            DB::enableQueryLog();
            $this->notices($bia);
            $queries[] = count(DB::getQueryLog());
            DB::flushQueryLog();
            DB::disableQueryLog();
        }
        $this->assertSame($queries[0], $queries[1]);
    }

    public function test_push_texts_links_and_preferences(): void
    {
        config(['push.public_key' => 'publica', 'push.private_key' => 'privada', 'services.frontend_url' => 'https://favespace.test']);
        Queue::fake([SendPush::class, NotifyFollowedActivity::class]);
        [$ana, $caio, $bia] = [$this->user('Ana Maria'), $this->user('Caio'), $this->user('Bia')];
        PushSubscription::create(['user_id' => $bia->id, 'endpoint' => 'https://fcm.googleapis.com/fcm/send/a', 'endpoint_hash' => PushSubscription::hash('https://fcm.googleapis.com/fcm/send/a'), 'public_key' => 'p', 'auth_token' => 'a']);
        $push = function (int $index) use ($bia): ?array {
            $content = app(PushNotifier::class)->social($bia->fresh(), Queue::pushed(SendPush::class)[$index]->reference, false);

            return $content ? [$content['payload']['notification']['title'], $content['payload']['notification']['navigate']] : null;
        };
        $this->follow($ana, $bia);
        $this->follow($caio, $bia);
        $this->assertSame(['Ana Maria começou a seguir você', "https://favespace.test/perfil/{$ana->id}"], $push(0));
        $this->assertNull($push(1), 'Seguidores novos tocam uma vez por hora');

        $this->follow($bia, $ana);
        $this->bell($bia, $ana);
        $list = $this->list($ana, 'Frieren');
        $this->complete($list, now());
        $this->work();
        $this->travel(7)->hours();
        $review = $list->reviews()->create(['review' => 'Segredo', 'visibility' => 'public']);
        $this->work();
        $this->assertSame(['Ana Maria concluiu Frieren', "https://favespace.test/perfil/{$ana->id}/biblioteca/{$list->id}"], $push(2));
        $this->assertSame(['Ana Maria publicou uma resenha de Frieren', "https://favespace.test/resenha/anime/{$review->id}"], $push(3));
        PushPreferences::update($bia, ['hide_names' => true]);
        $this->assertSame('Alguém que você acompanha publicou uma resenha de Frieren', $push(3)[0]);
        PushPreferences::update($bia, ['activity' => false]);
        $this->assertNull($push(3));
    }

    public function test_migration_goes_back_and_forth(): void
    {
        $migration = require database_path('migrations/2026_12_19_100000_add_activity_notices_to_follows.php');
        [$ana, $bia] = [$this->user('Ana'), $this->user('Bia')];
        $this->follow($ana, $bia);
        $migration->down();
        $this->assertFalse(Schema::hasColumns('follows', ['notify_activity']));
        $migration->up();
        $this->assertEquals(0, DB::table('follows')->value('notify_activity'));
    }

    /** @return list<array<string, mixed>> */
    private function notices(User $user): array
    {
        $this->work();

        return $this->actingAs($user, 'sanctum')->getJson('/api/v1/notifications')->assertOk()->json('data');
    }

    private function complete(FranchiseList|AnimeList $entry, mixed $at): void
    {
        $entry->forceFill(['completed_at' => $at])->save();
    }

    /** Roda os jobs que ainda não rodaram, como o worker faria. */
    private function work(): void
    {
        $jobs = Queue::pushed(NotifyFollowedActivity::class)->values();
        foreach ($jobs->slice($this->worked) as $job) {
            app()->call([$job, 'handle']);
        }
        $this->worked = $jobs->count();
    }

    private function follow(User $follower, User $target): void
    {
        $this->actingAs($follower, 'sanctum')->postJson("/api/v1/users/{$target->id}/follow")->assertOk();
    }

    private function bell(User $follower, User $target): void
    {
        $this->actingAs($follower, 'sanctum')->patchJson("/api/v1/users/{$target->id}/follow", ['notify_activity' => true])->assertOk();
    }

    private function list(User $owner, string $title = 'Anime'): FranchiseList
    {
        $list = FranchiseList::factory()->public()->create(['user_id' => $owner->id, 'completed_at' => null]);
        $list->franchise->forceFill(['title' => $title, 'title_english' => null])->save();

        return $list;
    }

    private function user(string $name): User
    {
        $user = User::factory()->create(['name' => $name, 'email_verified_at' => now()]);
        $user->assignRole('user');

        return $user;
    }
}
