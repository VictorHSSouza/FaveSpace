<?php

namespace Tests\Feature;

use App\Models\Anime;
use App\Models\Franchise;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ListaAnimesMatchTest extends TestCase
{
    use LazilyRefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'listaanimes-match-'.uniqid();
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_matches_by_mal_id_and_exact_name_and_leaves_the_rest_for_review(): void
    {
        $byMal = $this->anime('Hagane no Renkinjutsushi', ['mal_id' => 5114]);
        $byName = $this->anime('Kanojo, Okarishimasu', ['title_english' => 'Rent-a-Girlfriend']);
        $this->anime('Kanojo, Okarishimasu 2nd Season', ['franchise_id' => $byName->franchise_id]);
        $this->anime('Tate no Yuusha no Nariagari', ['title_english' => 'The Rising of the Shield Hero']);
        $this->anime('Tate no Yuusha no Nariagari Season 2');
        $movie = $this->anime('Hagane no Renkinjutsushi: Milos no Seinaru Hoshi', ['franchise_id' => $byMal->franchise_id, 'type' => 'MOVIE']);
        $this->anime('BORUTO', ['title_japanese' => 'NARUTO -ナルト- 疾風伝']);

        $out = $this->matchFile([
            ['ordem' => 1, 'nome' => 'Fullmetal', 'mal_id' => 5114, 'extra_entries' => [['nome' => 'Hagane no Renkinjutsushi - Milos no Seinaru Hoshi']]],
            ['ordem' => 2, 'nome' => 'RENT A GIRLFRIEND', 'mal_id' => null],
            ['ordem' => 3, 'nome' => 'The Rising of Shield Hero', 'mal_id' => null],
            ['ordem' => 4, 'nome' => 'Naruto', 'mal_id' => null],
            ['ordem' => 5, 'nome' => 'Ganhei um Poder Apelão', 'mal_id' => 999999],
        ]);

        [$fma, $rent, $shield, $naruto, $missing] = $out['entries'];
        $this->assertSame(['mal_id', $byMal->id, $byMal->franchise_id, $byMal->source, $byMal->external_id], [$fma['method'], $fma['anime_id'], $fma['franchise_id'], $fma['source'], $fma['external_id']]);
        $this->assertSame(['name_exact', $movie->id], [$fma['extra_entries'][0]['method'], $fma['extra_entries'][0]['anime_id']]);
        $this->assertSame(['name_exact', $byName->id], [$rent['method'], $rent['anime_id']]);

        // Parecido não basta: fica sem escolha, com o melhor candidato primeiro.
        $this->assertNull($shield['anime_id']);
        $this->assertSame('Tate no Yuusha no Nariagari', $shield['candidates'][0]['title']);
        $this->assertLessThan(1, $shield['candidates'][0]['similarity']);

        // Título japonês reduzido a "NARUTO" ao perder a escrita original não conta como idêntico.
        $this->assertNull($naruto['anime_id']);
        $this->assertSame([], $naruto['candidates']);

        // mal_id fora do catálogo cai na busca por nome.
        $this->assertSame([null, 999999], [$missing['anime_id'], $missing['mal_id']]);
        $this->assertSame([], $out['same_franchise']);
    }

    public function test_reports_entries_that_fall_in_the_same_franchise(): void
    {
        $first = $this->anime('Shingeki no Kyojin', ['mal_id' => 16498]);
        $this->anime('Shingeki no Kyojin Season 2', ['mal_id' => 25777, 'franchise_id' => $first->franchise_id]);

        $out = $this->matchFile([
            ['ordem' => 7, 'nome' => 'Attack on Titan', 'mal_id' => 16498],
            ['ordem' => 9, 'nome' => 'Attack on Titan 2', 'mal_id' => 25777],
        ]);

        $this->assertSame([['franchise_id' => $first->franchise_id, 'ordens' => [7, 9]]], $out['same_franchise']);
    }

    public function test_keeps_an_existing_output_unless_forced_and_rejects_invalid_input(): void
    {
        $this->anime('Witch Watch', ['mal_id' => 59970]);
        $input = $this->input([['ordem' => 1, 'nome' => 'Witch Watch', 'mal_id' => 59970]]);
        $out = $this->dir.DIRECTORY_SEPARATOR.'listaanimes-correspondencias.json';
        File::put($out, '{"escolha":"feita à mão"}');

        $this->artisan('listaanimes:match', ['file' => $input])->assertFailed();
        $this->assertSame('{"escolha":"feita à mão"}', File::get($out));

        $this->artisan('listaanimes:match', ['file' => $input, '--force' => true])->assertSuccessful();
        $this->assertSame('mal_id', json_decode(File::get($out), true)['entries'][0]['method']);

        File::put($this->dir.DIRECTORY_SEPARATOR.'invalido.json', '{"entries":[{"nome":"sem ordem"}]}');
        $this->artisan('listaanimes:match', ['file' => $this->dir.DIRECTORY_SEPARATOR.'invalido.json', '--out' => $this->dir.DIRECTORY_SEPARATOR.'x.json'])->assertFailed();
        $this->artisan('listaanimes:match', ['file' => $this->dir.DIRECTORY_SEPARATOR.'nao-existe.json'])->assertFailed();
        $this->assertFileDoesNotExist($this->dir.DIRECTORY_SEPARATOR.'x.json');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function anime(string $title, array $attributes = []): Anime
    {
        return Anime::factory()->create($attributes + ['title' => $title, 'franchise_id' => Franchise::factory()]);
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     */
    private function input(array $entries): string
    {
        $path = $this->dir.DIRECTORY_SEPARATOR.'listaanimes-importacao.json';
        File::put($path, json_encode(['timezone' => 'America/Sao_Paulo', 'entries' => $entries], JSON_UNESCAPED_UNICODE));

        return $path;
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return array{entries: list<array<string, mixed>>, same_franchise: list<array<string, mixed>>}
     */
    private function matchFile(array $entries): array
    {
        $out = $this->dir.DIRECTORY_SEPARATOR.'saida.json';
        $this->artisan('listaanimes:match', ['file' => $this->input($entries), '--out' => $out])->assertSuccessful();

        return json_decode(File::get($out), true);
    }
}
