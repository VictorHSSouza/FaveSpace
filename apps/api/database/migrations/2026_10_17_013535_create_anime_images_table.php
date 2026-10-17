<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anime_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('anime_id')->constrained('animes')->cascadeOnDelete();
            $table->string('type'); // cover | banner
            $table->string('image_url');
            $table->timestamps();

            $table->unique(['anime_id', 'type', 'image_url']);
            $table->index(['anime_id', 'type']);
        });

        if (Schema::hasColumn('animes', 'image')) {
            foreach (DB::table('animes')->whereNotNull('image')->get() as $anime) {
                if ($anime->image === '') {
                    continue;
                }

                DB::table('anime_images')->insert([
                    'anime_id' => $anime->id,
                    'type' => 'cover',
                    'image_url' => $anime->image,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            Schema::table('animes', function (Blueprint $table) {
                $table->dropColumn('image');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('animes', 'image')) {
            Schema::table('animes', function (Blueprint $table) {
                $table->string('image')->nullable()->after('synopsis');
            });
        }

        if (Schema::hasTable('anime_images')) {
            $covers = DB::table('anime_images as ai')
                ->joinSub(
                    DB::table('anime_images')
                        ->selectRaw('MIN(id) as id')
                        ->where('type', 'cover')
                        ->groupBy('anime_id'),
                    'first_images',
                    'ai.id',
                    '=',
                    'first_images.id'
                )
                ->get(['ai.anime_id', 'ai.image_url']);

            foreach ($covers as $cover) {
                DB::table('animes')->where('id', $cover->anime_id)->update([
                    'image' => $cover->image_url,
                ]);
            }
        }

        Schema::dropIfExists('anime_images');
    }
};
