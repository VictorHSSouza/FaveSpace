<?php

namespace Tests\Feature;

use App\Models\AnimeVideoSource;
use App\Models\AnimeVideoType;
use App\Models\Franchise;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VideoUrlValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_video_rejeita_protocolo_e_dominio_incompativeis_com_fonte(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
        $user = User::factory()->create();
        $user->assignRole('user');
        $source = AnimeVideoSource::factory()->create(['name' => 'youtube']);
        $type = AnimeVideoType::factory()->create();
        $franchise = Franchise::factory()->create();
        $payload = ['franchise_id' => $franchise->id, 'anime_video_type_id' => $type->id, 'anime_video_source_id' => $source->id, 'title' => 'Test'];
        $this->actingAs($user, 'sanctum');
        foreach (['ftp://youtube.com/video', 'https://youtube.com.evil.example/video', 'https://tiktok.com/video'] as $url) {
            $this->postJson('/api/v1/anime/videos', $payload + ['url' => $url])->assertUnprocessable()->assertJsonValidationErrors('url');
        }
        $this->assertDatabaseCount('anime_videos', 0);
        $created = $this->postJson('/api/v1/anime/videos', $payload + ['url' => 'https://youtu.be/video'])->assertCreated();
        $tiktok = AnimeVideoSource::factory()->create(['name' => 'tiktok']);
        $this->patchJson('/api/v1/anime/videos/'.$created->json('data.id'), ['anime_video_source_id' => $tiktok->id])->assertUnprocessable()->assertJsonValidationErrors('url');
        $this->postJson('/api/v1/anime/videos', array_merge($payload, ['anime_video_source_id' => 'invalid', 'url' => 'https://youtube.com/video']))->assertUnprocessable();
        $this->getJson('/api/v1/anime/videos?type=unknown&source=youtube')->assertOk();
    }
}
