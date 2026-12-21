<?php

namespace App\Services;

use App\Contracts\CharacterProvider;
use App\DTOs\CharacterData;
use App\Models\Anime;
use App\Models\Character;
use App\Models\CharacterImage;
use App\Models\CharacterNickname;
use App\Models\VoiceActor;
use Illuminate\Support\Facades\DB;

class CharacterService
{
    public function __construct(
        private readonly CharacterProvider $characterProvider,
        private readonly DescriptionService $descriptions,
    ) {}

    /**
     * Import a single page of characters for an anime.
     *
     * @return array{imported: int, has_next_page: bool}|array{imported: -1, has_next_page: false}
     */
    public function importCharactersPage(int $externalId, int $page = 1): array
    {
        $source = config('services.anime.provider');

        $anime = Anime::where('source', $source)
            ->where('external_id', $externalId)
            ->first();

        if (! $anime) {
            return [
                'imported' => -1,
                'has_next_page' => false,
            ];
        }

        $result = $this->characterProvider->getCharactersPage($externalId, $page);
        $characters = $result['characters'];
        $hasNextPage = (bool) $result['has_next_page'];

        $importados = 0;

        foreach ($characters as $character) {
            $this->persistCharacter($character, $anime);
            $importados++;
        }

        return [
            'imported' => $importados,
            'has_next_page' => $hasNextPage,
        ];
    }

    /**
     * Import all character pages for an anime (API / one-shot use).
     */
    public function importCharacters(int $externalId): int
    {
        $page = 1;
        $total = 0;

        do {
            $result = $this->importCharactersPage($externalId, $page);

            if ($result['imported'] === -1) {
                return -1;
            }

            $total += $result['imported'];
            $hasNext = $result['has_next_page'];
            $page++;

            if ($hasNext) {
                usleep(750_000);
            }
        } while ($hasNext);

        return $total;
    }

    private function persistCharacter(CharacterData $character, Anime $anime): void
    {
        DB::transaction(fn () => $this->persistCharacterWithRelations($character, $anime));
    }

    private function persistCharacterWithRelations(CharacterData $character, Anime $anime): void
    {
        $payload = [
            'external_id' => $character->externalId,
            'mal_id' => $character->malId,
            'source' => $character->source,
            'name' => $character->name,
            'name_kanji' => $character->nameKanji,
            'birth_date' => $character->birthDate,
            'gender' => $character->gender,
            'age' => $character->age,
            'blood_type' => $character->bloodType,
            'favourites' => $character->favourites,
            'url' => $character->url,
        ];

        $characterModel = Character::query()->updateOrCreate(
            ['source' => $character->source, 'external_id' => $character->externalId],
            $payload,
        );

        $this->descriptions->syncProviderText($characterModel, $character->about, $character->source);
        $this->syncRelations($characterModel, $character, $anime);
        Character::refreshAdultOnly([$characterModel->id]);
        FilterOptions::forget();
    }

    private function syncRelations(Character $characterModel, CharacterData $character, Anime $anime): void
    {
        foreach ($character->images as $image) {
            CharacterImage::firstOrCreate([
                'character_id' => $characterModel->id,
                'image_url' => $image['url'],
            ]);
        }

        // Só acrescenta: um apelido escondido pela equipe continua escondido, e a mesma grafia com
        // outras maiúsculas não vira um segundo apelido.
        $known = $characterModel->characterNicknames()->pluck('nickname')->map(fn (string $nickname) => mb_strtolower($nickname))->all();
        foreach ($character->nicknames as $nickname) {
            if (in_array(mb_strtolower($nickname), $known, true)) {
                continue;
            }
            CharacterNickname::create(['character_id' => $characterModel->id, 'nickname' => $nickname, 'origin' => CharacterNickname::PROVIDER]);
            $known[] = mb_strtolower($nickname);
        }

        foreach ($character->voiceActors as $voiceActor) {
            $voiceActorModel = VoiceActor::firstOrCreate(
                [
                    'source' => $voiceActor->source,
                    'external_id' => $voiceActor->externalId,
                ],
                [
                    'mal_id' => $voiceActor->malId,
                    'name' => $voiceActor->name,
                ]
            );

            foreach ($voiceActor->images ?? [] as $image) {
                $voiceActorModel
                    ->voiceActorImages()
                    ->firstOrCreate([
                        'image_url' => $image['url'],
                    ]);
            }

            $characterModel->voiceActors()->syncWithoutDetaching([
                $voiceActorModel->id => [
                    'language' => $voiceActor->language,
                ],
            ]);
        }

        $anime->characters()->syncWithoutDetaching([
            $characterModel->id => [
                'role' => $character->role,
            ],
        ]);
    }
}
