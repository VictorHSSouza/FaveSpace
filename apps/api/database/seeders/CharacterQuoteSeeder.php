<?php

namespace Database\Seeders;

use App\Models\Character;
use App\Models\CharacterQuote;
use Illuminate\Database\Seeder;

class CharacterQuoteSeeder extends Seeder
{
    public function run(): void
    {
        $character = Character::where('source', 'anilist')->where('external_id', 88573)->first();
        if (! $character) {
            $this->command?->warn('Subaru Natsuki (AniList 88573) not imported; run CharacterQuoteSeeder after importing.');

            return;
        }
        CharacterQuote::firstOrCreate(['seed_key' => 'subaru-protect-you-pt-BR'], ['character_id' => $character->id, 'text' => "Então eu morro, se for para você viver.\nEu sofro, se for para você não sofrer.", 'language' => 'pt-BR', 'is_spoiler' => false]);
        CharacterQuote::firstOrCreate(['seed_key' => 'subaru-know-hell-pt-BR'], ['character_id' => $character->id, 'text' => 'Não se engane, eu conheço bem o inferno!', 'language' => 'pt-BR', 'is_spoiler' => false]);
    }
}
