<?php

namespace Tests\Feature\Anime;

use App\Models\Anime;
use App\Models\AnimeImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImportAnimesTest extends TestCase
{
    use RefreshDatabase;

    public function test_importa_10_animes_do_jikan(): void
    {
        Http::fake([
            'https://api.jikan.moe/v4/anime*' => Http::response([
                'data' => $this->animeData(),
            ], 200),
        ]);

        $this->artisan('anime:import')
            ->assertExitCode(0);

        $this->assertDatabaseCount('animes', 10);

        $this->assertDatabaseHas('animes', [
            'external_id' => 1,
            'mal_id' => 1,
            'title' => 'Anime 1',
            'source' => 'jikan',
        ]);

        $this->assertDatabaseHas('animes', [
            'external_id' => 10,
            'mal_id' => 10,
            'title' => 'Anime 10',
            'source' => 'jikan',
        ]);

        $this->assertDatabaseHas('anime_imports', [
            'name' => 'jikan_animes',
            'last_page' => 1,
        ]);

        $this->assertDatabaseHas('anime_images', [
            'type' => 'cover',
            'image_url' => 'https://example.com/anime-1.jpg',
        ]);
    }

    private function animeData(): array
    {
        return collect(range(1, 10))
            ->map(fn (int $id) => [
                'mal_id' => $id,
                'title' => "Anime {$id}",
                'title_english' => "Anime English {$id}",
                'title_japanese' => "Anime Japanese {$id}",
                'type' => 'TV',
                'episodes' => 12,
                'status' => 'Finished Airing',
                'score' => 8.5,
                'synopsis' => "Sinopse do anime {$id}",
                'images' => [
                    'jpg' => [
                        'image_url' => "https://example.com/anime-{$id}.jpg",
                    ],
                ],
            ])
            ->toArray();
    }
}
