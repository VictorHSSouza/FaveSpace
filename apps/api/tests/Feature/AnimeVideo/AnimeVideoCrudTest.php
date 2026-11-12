<?php

namespace Tests\Feature\AnimeVideo;

use App\Models\Anime;
use App\Models\AnimeVideo;
use App\Models\AnimeVideoSource;
use App\Models\AnimeVideoType;
use App\Models\User;
use Database\Seeders\AnimeVideoLookupsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnimeVideoCrudTest extends TestCase
{
    use RefreshDatabase;

    private AnimeVideoType $type;

    private AnimeVideoSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(AnimeVideoLookupsSeeder::class);
        config(['services.anime.provider' => 'jikan']);

        $this->type = AnimeVideoType::where('name', 'edit')->firstOrFail();
        $this->source = AnimeVideoSource::where('name', 'youtube')->firstOrFail();
    }

    public function test_store_cria_video_com_user_e_franchise(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $anime = Anime::factory()->create([
            'title' => 'Franchise Root',
            'external_id' => 1,
            'mal_id' => 1,
        ]);
        $franchiseId = $anime->fresh()->franchise_id;

        $payload = [
            'franchise_id' => $franchiseId,
            'anime_video_type_id' => $this->type->id,
            'anime_video_source_id' => $this->source->id,
            'title' => 'Cool Edit',
            'description' => 'A fan edit',
            'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'thumbnail_url' => 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg',
            'is_public' => true,
        ];

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/anime/videos', $payload);

        $response->assertStatus(201);
        $response->assertJsonPath('data.title', 'Cool Edit');
        $response->assertJsonPath('data.user_id', $user->id);
        $response->assertJsonPath('data.franchise_id', $franchiseId);
        $response->assertJsonPath('data.is_public', true);
        $response->assertJsonPath('data.type.name', 'edit');
        $response->assertJsonPath('data.source.name', 'youtube');
    }

    public function test_store_rejeita_franchise_invalida(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/anime/videos', [
                'franchise_id' => 99999,
                'anime_video_type_id' => $this->type->id,
                'anime_video_source_id' => $this->source->id,
                'title' => 'Invalid',
                'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['franchise_id']);
    }

    public function test_index_publico_nao_lista_privados_de_outros(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $viewer = User::factory()->create();
        $viewer->assignRole('user');

        $root = Anime::factory()->create(['external_id' => 10, 'mal_id' => 10]);
        $franchiseId = $root->fresh()->franchise_id;

        AnimeVideo::factory()->public()->create([
            'user_id' => $owner->id,
            'franchise_id' => $franchiseId,
            'anime_video_type_id' => $this->type->id,
            'anime_video_source_id' => $this->source->id,
            'title' => 'Public Video',
        ]);
        AnimeVideo::factory()->create([
            'user_id' => $owner->id,
            'franchise_id' => $franchiseId,
            'anime_video_type_id' => $this->type->id,
            'anime_video_source_id' => $this->source->id,
            'title' => 'Private Video',
            'is_public' => false,
        ]);

        $response = $this->actingAs($viewer, 'sanctum')
            ->getJson('/api/v1/anime/videos');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.title', 'Public Video');
    }

    public function test_dono_ve_privado_em_me_e_show(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $other = User::factory()->create();
        $other->assignRole('user');

        $root = Anime::factory()->create(['external_id' => 11, 'mal_id' => 11]);
        $franchiseId = $root->fresh()->franchise_id;

        $video = AnimeVideo::factory()->create([
            'user_id' => $owner->id,
            'franchise_id' => $franchiseId,
            'anime_video_type_id' => $this->type->id,
            'anime_video_source_id' => $this->source->id,
            'title' => 'My Private',
            'is_public' => false,
        ]);

        $this->actingAs($owner, 'sanctum')
            ->getJson('/api/v1/anime/videos/me')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'My Private');

        $this->actingAs($owner, 'sanctum')
            ->getJson("/api/v1/anime/videos/{$video->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'My Private');

        $this->actingAs($other, 'sanctum')
            ->getJson("/api/v1/anime/videos/{$video->id}")
            ->assertStatus(403);
    }

    public function test_update_e_delete_somente_dono(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $other = User::factory()->create();
        $other->assignRole('user');

        $root = Anime::factory()->create(['external_id' => 12, 'mal_id' => 12]);
        $franchiseId = $root->fresh()->franchise_id;

        $video = AnimeVideo::factory()->create([
            'user_id' => $owner->id,
            'franchise_id' => $franchiseId,
            'anime_video_type_id' => $this->type->id,
            'anime_video_source_id' => $this->source->id,
            'title' => 'Original',
            'is_public' => false,
        ]);

        $this->actingAs($other, 'sanctum')
            ->patchJson("/api/v1/anime/videos/{$video->id}", ['title' => 'Hacked'])
            ->assertStatus(403);

        $this->actingAs($owner, 'sanctum')
            ->patchJson("/api/v1/anime/videos/{$video->id}", [
                'title' => 'Updated',
                'is_public' => true,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'Updated')
            ->assertJsonPath('data.is_public', true);

        $this->actingAs($other, 'sanctum')
            ->deleteJson("/api/v1/anime/videos/{$video->id}")
            ->assertStatus(403);

        $this->actingAs($owner, 'sanctum')
            ->deleteJson("/api/v1/anime/videos/{$video->id}")
            ->assertStatus(200);

        $this->assertDatabaseMissing('anime_videos', ['id' => $video->id]);
    }

    public function test_lista_por_franquia_somente_publicos(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $root = Anime::factory()->create(['external_id' => 13, 'mal_id' => 13]);
        $otherRoot = Anime::factory()->create(['external_id' => 14, 'mal_id' => 14]);
        $franchiseId = $root->fresh()->franchise_id;
        $otherFranchiseId = $otherRoot->fresh()->franchise_id;

        AnimeVideo::factory()->public()->create([
            'user_id' => $user->id,
            'franchise_id' => $franchiseId,
            'anime_video_type_id' => $this->type->id,
            'anime_video_source_id' => $this->source->id,
            'title' => 'Root Public',
        ]);
        AnimeVideo::factory()->create([
            'user_id' => $user->id,
            'franchise_id' => $franchiseId,
            'anime_video_type_id' => $this->type->id,
            'anime_video_source_id' => $this->source->id,
            'title' => 'Root Private',
            'is_public' => false,
        ]);
        AnimeVideo::factory()->public()->create([
            'user_id' => $user->id,
            'franchise_id' => $otherFranchiseId,
            'anime_video_type_id' => $this->type->id,
            'anime_video_source_id' => $this->source->id,
            'title' => 'Other Franchise',
        ]);

        $visitor = User::factory()->create();
        $visitor->assignRole('user');
        $response = $this->actingAs($visitor, 'sanctum')
            ->getJson("/api/v1/anime/franchises/{$franchiseId}/videos");

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.title', 'Root Public');
    }

    public function test_lista_types_e_sources(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/videos/types')
            ->assertStatus(200)
            ->assertJsonFragment(['name' => 'edit']);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/anime/videos/sources')
            ->assertStatus(200)
            ->assertJsonFragment(['name' => 'youtube']);
    }
}
