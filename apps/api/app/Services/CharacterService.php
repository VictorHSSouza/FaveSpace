<?php

namespace App\Services;

use App\Contracts\CharacterProvider;
use App\Models\Anime;
use App\Models\Character;
use App\Models\CharacterImage;
use App\Models\CharacterNickname;
use App\Models\VoiceActor;

class CharacterService
{
    public function __construct(
        private readonly CharacterProvider $characterProvider
    ) {}

    public function importCharacters(int $externalId): int
    {
        $importados = 0;
        $source = config('services.anime.provider');

        $characters = $this->characterProvider->getCharacters($externalId);

        $anime = Anime::where('source', $source)
            ->where('external_id', $externalId)
            ->first();

        if (! $anime) {
            return -1;
        }

        if ($characters) {
            foreach ($characters as $character) {
                $characterModel = Character::where('source', $character->source)
                    ->where('external_id', $character->externalId)
                    ->first();

                if ($characterModel) {
                    $nicknamesOk = empty($character->nicknames)
                        || $characterModel->characterNicknames()->exists();

                    $imagesOk = empty($character->images)
                        || $characterModel->characterImages()->exists();

                    $voiceActorsOk = empty($character->voiceActors)
                        || $characterModel->voiceActors()->exists();

                    $animeOk = $characterModel
                        ->animes()
                        ->whereKey($anime->id)
                        ->exists();

                    if (
                        $nicknamesOk &&
                        $imagesOk &&
                        $voiceActorsOk &&
                        $animeOk
                    ) {
                        continue;
                    }
                }

                if (! $characterModel) {
                    $characterModel = Character::create([
                        'external_id' => $character->externalId,
                        'mal_id' => $character->malId,
                        'source' => $character->source,
                        'name' => $character->name,
                        'name_kanji' => $character->nameKanji,
                        'about' => $character->about,
                    ]);
                }

                foreach ($character->images as $image) {
                    CharacterImage::firstOrCreate([
                        'character_id' => $characterModel->id,
                        'image_url' => $image['url'],
                    ]);
                }

                foreach ($character->nicknames as $nickname) {
                    CharacterNickname::firstOrCreate([
                        'character_id' => $characterModel->id,
                        'nickname' => $nickname,
                    ]);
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

                $importados++;
            }
        }

        return $importados;
    }
}
