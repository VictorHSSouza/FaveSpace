<?php

namespace Database\Seeders;

use App\Models\Challenge;
use Illuminate\Database\Seeder;

/** Pacote inicial de desafios oficiais. `seed_key` deixa rodar de novo sem duplicar. */
class ChallengeSeeder extends Seeder
{
    public function run(): void
    {
        $challenges = [
            ['strongest', 'Mais forte', 'Quem vence qualquer luta? Monte seu Top 5 de força bruta.', 1, true],
            ['leader', 'Melhor líder', 'Quem você seguiria até o fim?', 1, false],
            ['kindest', 'Mais generoso', 'O coração mais bondoso dos animes.', 1, false],
            ['smartest', 'Mais inteligente', 'Estrategistas, gênios e mentes brilhantes.', 1, false],
            ['villain', 'Melhor vilão', 'Os antagonistas que roubaram a cena.', 1, true],
            ['protagonist', 'Melhor protagonista', 'Quem carrega a história nas costas.', 1, false],
            ['sidekick', 'Melhor coadjuvante', 'Não é o principal, mas é o favorito.', 1, false],
            ['funniest', 'Mais engraçado', 'Quem rende as melhores risadas.', 1, false],
            ['couple', 'Melhor casal', 'Os pares que fizeram você torcer. Escolha os dois personagens de cada casal.', 2, true],
            ['rivalry', 'Melhor rivalidade', 'Duelos que definiram uma série.', 2, false],
            ['duo', 'Melhor dupla', 'Parceiros inseparáveis, dentro ou fora da batalha.', 2, false],
            ['trio', 'Melhor trio', 'Três é demais? Não para estes.', 3, false],
        ];

        foreach ($challenges as [$key, $title, $description, $size, $featured]) {
            Challenge::firstOrCreate(['seed_key' => "official-{$key}"], [
                'slug' => str($title)->slug()->value(),
                'title' => $title,
                'description' => $description,
                'group_size' => $size,
                'max_picks' => 5,
                'status' => 'active',
                'featured' => $featured,
                'reviewed_at' => now(),
            ]);
        }
    }
}
