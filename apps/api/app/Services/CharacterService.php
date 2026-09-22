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

    public function importCharacters(int $malId): int
    {
        $importados = 0;

        $characters = $this->characterProvider->getCharacters($malId);

        // echo(count($characters));

        $anime = Anime::where('mal_id', $malId)->first();

        if ($anime && $anime->id === Anime::max('id') + 1) {
            return -1;
        }

        if ($characters) {

        foreach ($characters as $character) {

            $characterModel = Character::where(
                'mal_id',
                $character->malId
            )->first();

            /*
            * Se o personagem já existe, verifica se a importação
            * dele está completa.
            */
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

                // echo "Character: {$characterModel->id} | ";
                // echo $nicknamesOk ? 'Nicknames: true | ' : 'Nicknames: false | ';
                // echo $imagesOk ? 'Images: true | ' : 'Images: false | ';
                // echo $voiceActorsOk ? 'VoiceActors: true | ' : 'VoiceActors: false | ';
                // echo $animeOk ? 'Anime: true' : 'Anime: false';
                // echo PHP_EOL;

                /*
                * Se tudo que deveria existir já existe,
                * não processa novamente.
                */
                if (
                    $nicknamesOk &&
                    $imagesOk &&
                    $voiceActorsOk &&
                    $animeOk
                ) {
                    continue;
                }
            }

            /*
            * Se o personagem ainda não existe, cria.
            */
            if (!$characterModel) {
                $characterModel = Character::create([
                    'mal_id' => $character->malId,
                    'name' => $character->name,
                    'name_kanji' => $character->nameKanji,
                    'about' => $character->about,
                ]);
            }

            /*
            * IMAGENS
            */
            foreach ($character->images as $image) {
                CharacterImage::firstOrCreate([
                    'character_id' => $characterModel->id,
                    'image_url' => $image['url'],
                ]);
            }

            /*
            * NICKNAMES
            */
            foreach ($character->nicknames as $nickname) {
                CharacterNickname::firstOrCreate([
                    'character_id' => $characterModel->id,
                    'nickname' => $nickname,
                ]);
            }

            /*
            * VOICE ACTORS
            */
            foreach ($character->voiceActors as $voiceActor) {

                $voiceActorModel = VoiceActor::firstOrCreate(
                    [
                        'mal_id' => $voiceActor->malId,
                    ],
                    [
                        'name' => $voiceActor->name,
                    ]
                );

                /*
                * Imagens do voice actor
                */
                foreach ($voiceActor->images ?? [] as $image) {

                    $voiceActorModel
                        ->voiceActorImages()
                        ->firstOrCreate([
                            'image_url' => $image['url'],
                        ]);
                }

                /*
                * Associação Character <-> VoiceActor
                */
                $characterModel->voiceActors()->syncWithoutDetaching([
                    $voiceActorModel->id => [
                        'language' => $voiceActor->language,
                    ],
                ]);
            }

            /*
            * Associação Character <-> Anime
            */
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
