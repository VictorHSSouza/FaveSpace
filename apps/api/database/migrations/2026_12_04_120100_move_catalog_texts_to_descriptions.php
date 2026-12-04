<?php

use App\Services\DescriptionText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leva `animes.synopsis` e `characters.about` para `descriptions` (inglês, origem provider),
 * já limpos, e remove as colunas. Itens que já têm a descrição do provedor não são copiados de
 * novo. O rollback recria as colunas com o texto guardado, sem perda.
 */
return new class extends Migration
{
    /** @var array<string, array{0: string, 1: string}> */
    private const COLUMNS = [
        'anime' => ['animes', 'synopsis'],
        'character' => ['characters', 'about'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $type => [$table, $column]) {
            DB::table($table)
                ->select('id', 'source', $column)
                ->whereNotNull($column)
                ->chunkById(500, fn ($rows) => $this->copy($type, $column, $rows));

            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->dropColumn($column);
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $type => [$table, $column]) {
            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->text($column)->nullable();
            });

            DB::table('descriptions')
                ->select('id', 'describable_id', 'text')
                ->where('describable_type', $type)
                ->where('origin', 'provider')
                ->where('language', 'en')
                ->chunkById(500, function ($descriptions) use ($table, $column) {
                    foreach ($descriptions as $description) {
                        DB::table($table)->where('id', $description->describable_id)->update([$column => $description->text]);
                    }
                });
        }
    }

    /**
     * @param  Collection<int, object>  $rows
     */
    private function copy(string $type, string $column, $rows): void
    {
        $existing = DB::table('descriptions')
            ->where('describable_type', $type)
            ->where('origin', 'provider')
            ->where('language', 'en')
            ->whereIn('describable_id', $rows->pluck('id'))
            ->pluck('describable_id')
            ->all();

        $now = now();
        $inserts = [];
        foreach ($rows as $row) {
            $normalized = DescriptionText::normalize($row->{$column});
            if ($normalized['text'] === null || in_array($row->id, $existing)) {
                continue;
            }
            $inserts[] = [
                'describable_type' => $type,
                'describable_id' => $row->id,
                'language' => 'en',
                'text' => $normalized['text'],
                'origin' => 'provider',
                'provider' => $row->source,
                'source_credit' => $normalized['source_credit'],
                'has_spoilers' => false,
                'status' => 'approved',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($inserts !== []) {
            DB::table('descriptions')->insert($inserts);
        }
    }
};
