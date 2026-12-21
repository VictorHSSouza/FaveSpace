<?php

namespace Tests\Feature\Character;

use App\Contracts\CharacterProvider;
use App\DTOs\CharacterData;
use App\Models\Anime;
use App\Models\Character;
use App\Models\CharacterNickname;
use App\Models\User;
use App\Services\CharacterService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CharacterNicknameTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['services.anime.provider' => 'jikan']);
    }

    private function member(string $role = 'user'): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user, 'sanctum');

        return $user;
    }

    private function nickname(Character $character, string $nickname, array $extra = []): CharacterNickname
    {
        return CharacterNickname::create(['character_id' => $character->id, 'nickname' => $nickname, ...$extra]);
    }

    public function test_display_tira_so_o_japones_entre_parenteses_do_fim(): void
    {
        $this->assertSame('Deku', CharacterNickname::display('Deku (デク)'));
        $this->assertSame('8 Man', CharacterNickname::display('8 Man（エイトマン）'));
        $this->assertSame('Gon (kid)', CharacterNickname::display('Gon (kid)'));
        $this->assertSame('(デク)', CharacterNickname::display('(デク)'));
    }

    public function test_pagina_do_personagem_lista_os_apelidos_visiveis_sem_repetir(): void
    {
        $izuku = Character::factory()->create(['name' => 'Izuku Midoriya', 'source' => 'jikan']);
        $this->nickname($izuku, 'Deku (デク)');
        $this->nickname($izuku, 'Deku', ['origin' => CharacterNickname::STAFF]);
        $this->nickname($izuku, 'Izukun', ['hidden_at' => now()]);
        $this->member();

        $this->getJson("/api/v1/character/{$izuku->id}")->assertOk()->assertJsonPath('data.nicknames', ['Deku']);
    }

    public function test_busca_diz_qual_apelido_trouxe_o_personagem(): void
    {
        $lizardon = Character::factory()->create(['name' => 'Lizardon', 'favourites' => 900, 'source' => 'jikan']);
        $this->nickname($lizardon, 'Charizard (リザードン)');
        $fern = Character::factory()->create(['name' => 'Fern', 'favourites' => 800, 'source' => 'jikan']);
        $this->nickname($fern, 'Fern-chan');
        $this->member();

        $this->getJson('/api/v1/character/search?q=chariz')->assertOk()
            ->assertJsonPath('data.0.name', 'Lizardon')->assertJsonPath('data.0.matched_nickname', 'Charizard')
            ->assertJsonMissingPath('data.0.nicknames');
        $this->getJson('/api/v1/character/search?q=fern')->assertOk()
            ->assertJsonPath('data.0.name', 'Fern')->assertJsonPath('data.0.matched_nickname', null);
    }

    public function test_apelido_escondido_nao_conta_na_busca(): void
    {
        $red = Character::factory()->create(['name' => 'Red', 'source' => 'jikan']);
        $this->nickname($red, 'Satoshi-kun', ['hidden_at' => now()]);
        $this->member();

        $this->getJson('/api/v1/character/search?q=satoshi')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_equipe_acrescenta_esconde_e_reexibe_apelidos(): void
    {
        $izuku = Character::factory()->create(['name' => 'Izuku Midoriya', 'source' => 'jikan']);
        $imported = $this->nickname($izuku, 'Izukun');
        $this->member('editor');

        $added = $this->postJson("/api/v1/moderation/characters/{$izuku->id}/nicknames", ['nickname' => ' Deku '])
            ->assertCreated()->assertJsonPath('data.nickname', 'Deku')->assertJsonPath('data.origin', 'staff')->json('data.id');
        $this->postJson("/api/v1/moderation/characters/{$izuku->id}/nicknames", ['nickname' => 'deku'])
            ->assertUnprocessable()->assertJsonValidationErrors('nickname');

        $this->deleteJson("/api/v1/moderation/character-nicknames/{$imported->id}")->assertOk()->assertJsonPath('data.hidden', true);
        $this->getJson("/api/v1/moderation/characters/{$izuku->id}/nicknames")->assertOk()
            ->assertJsonPath('data.*.nickname', ['Izukun', 'Deku'])->assertJsonPath('data.*.hidden', [true, false]);
        $this->postJson("/api/v1/moderation/character-nicknames/{$imported->id}/restore")->assertOk()->assertJsonPath('data.hidden', false);

        // Um da equipe sai de vez.
        $this->deleteJson("/api/v1/moderation/character-nicknames/{$added}")->assertOk();
        $this->assertDatabaseMissing('character_nicknames', ['id' => $added]);
    }

    public function test_quem_nao_e_admin_nem_editor_nao_edita_apelidos(): void
    {
        $izuku = Character::factory()->create(['source' => 'jikan']);
        $nickname = $this->nickname($izuku, 'Deku');

        foreach (['user', 'moderator'] as $role) {
            $this->member($role);
            $this->getJson("/api/v1/moderation/characters/{$izuku->id}/nicknames")->assertForbidden();
            $this->postJson("/api/v1/moderation/characters/{$izuku->id}/nicknames", ['nickname' => 'Kacchan'])->assertForbidden();
            $this->deleteJson("/api/v1/moderation/character-nicknames/{$nickname->id}")->assertForbidden();
        }
    }

    public function test_importacao_nao_desfaz_o_que_a_equipe_fez(): void
    {
        $anime = Anime::factory()->create(['source' => 'jikan', 'external_id' => 31964]);
        $izuku = Character::factory()->create(['name' => 'Izuku Midoriya', 'source' => 'jikan', 'external_id' => 117909]);
        $this->nickname($izuku, 'Izukun', ['hidden_at' => now()]);
        $this->nickname($izuku, 'Deku', ['origin' => CharacterNickname::STAFF]);

        $this->app->instance(CharacterProvider::class, new class implements CharacterProvider
        {
            public string $name { get => 'jikan'; }

            public function getCharactersPage(int $externalId, int $page = 1): array
            {
                return ['has_next_page' => false, 'characters' => [new CharacterData(
                    externalId: 117909, malId: 117909, name: 'Izuku Midoriya', nameKanji: null, images: [], about: null,
                    nicknames: ['Izukun', 'DEKU', 'Midoriya-kun'], role: 'Main', voiceActors: [], source: 'jikan',
                )]];
            }
        });
        app(CharacterService::class)->importCharactersPage($anime->external_id);

        $this->assertSame(
            [['Izukun', 'provider', true], ['Deku', 'staff', false], ['Midoriya-kun', 'provider', false]],
            $izuku->characterNicknames()->orderBy('id')->get()->map(fn (CharacterNickname $nickname) => [$nickname->nickname, $nickname->origin, $nickname->hidden_at !== null])->all(),
        );
    }
}
