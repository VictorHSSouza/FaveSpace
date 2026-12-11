<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * O PostgreSQL não cria índice para chave estrangeira. Sem eles, achar os animes de um personagem (ou
 * os gêneros de um anime) lia a tabela inteira.
 */
return new class extends Migration
{
    /** @var array<string, list<list<string>>> */
    private const INDEXES = [
        'anime_character' => [['character_id', 'anime_id'], ['anime_id', 'character_id']],
        'anime_genre' => [['anime_id', 'genre_id'], ['genre_id', 'anime_id']],
        'anime_tags' => [['tag_id', 'anime_id']],
        'anime_studios' => [['studio_id', 'anime_id']],
        'anime_staffs' => [['staff_id']],
        'character_images' => [['character_id']],
        'character_nicknames' => [['character_id']],
        'character_voice_actors' => [['character_id'], ['voice_actor_id']],
        'staff_images' => [['staff_id']],
        'voice_actor_images' => [['voice_actor_id']],
        'anime_lists' => [['anime_id']],
        'anime_list_reviews' => [['anime_list_id']],
        'anime_list_scores' => [['anime_list_id']],
        'franchise_lists' => [['franchise_id']],
        'franchise_list_reviews' => [['franchise_list_id']],
        'franchise_list_scores' => [['franchise_list_id']],
        'character_lists' => [['character_id']],
        'character_list_reviews' => [['character_list_id']],
        'follows' => [['following_id']],
        'user_blocks' => [['blocked_id']],
        'review_comments' => [['user_id']],
    ];

    public function up(): void
    {
        $this->each(fn (Blueprint $table, array $columns, string $name) => $table->index($columns, $name));
    }

    public function down(): void
    {
        $this->each(fn (Blueprint $table, array $columns, string $name) => $table->dropIndex($name));
    }

    private function each(callable $change): void
    {
        foreach (self::INDEXES as $tableName => $indexes) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName, $indexes, $change): void {
                foreach ($indexes as $columns) {
                    $change($table, $columns, 'fk_'.$tableName.'_'.implode('_', $columns));
                }
            });
        }
    }
};
