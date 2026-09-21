<?php

namespace Tests\Feature\Anime;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AnimeSearchTest extends TestCase
{

    use RefreshDatabase, WithFaker;

    public function test_usuario_pode_pesquisar_animes(): void
    {
        Http::fake([
            'https://api.jikan.moe/v4/anime*' => Http::response([
                'data' => [
                    [
                        'mal_id' => 21,
                        'title' => 'One Piece',
                        'title_english' => 'One Piece',
                        'title_japanese' => 'ONE PIECE',
                        'type' => 'TV',
                        'episodes' => 1000,
                        'status' => 'Currently Airing',
                        'score' => 8.72,
                        'synopsis' => 'A história de Monkey D. Luffy...',
                        'images' => [
                            'jpg' => [
                                'image_url' => 'https://example.com/one-piece.jpg',
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $user = User::factory()->create();

        $response = $this
            ->actingAs($user, 'sanctum')
            ->getJson('/api/anime/search?q=One%20Piece');

        // echo $response->getContent(); // Adicione esta linha para depuração

        $response
            ->assertStatus(200)
            ->assertJsonPath('data.mal_id', 21)
            ->assertJsonPath('data.title', 'One Piece')
            ->assertJsonPath('data.source', 'jikan');
    }
}
