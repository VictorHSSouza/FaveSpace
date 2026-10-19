<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('franchises', function (Blueprint $table) {
            $table->id();
            $table->string('source');
            $table->unsignedBigInteger('representative_anime_id')->nullable();
            $table->string('title')->nullable();
            $table->string('title_english')->nullable();
            $table->timestamps();

            $table->index('source');
            $table->index('representative_anime_id');
        });

        Schema::table('animes', function (Blueprint $table) {
            $table->unsignedBigInteger('franchise_id_new')->nullable()->after('franchise_id');
        });

        if (Schema::hasTable('anime_videos')) {
            Schema::table('anime_videos', function (Blueprint $table) {
                $table->unsignedBigInteger('franchise_id_new')->nullable()->after('franchise_id');
            });
        }

        $groups = DB::table('animes')
            ->select('franchise_id', 'source')
            ->whereNotNull('franchise_id')
            ->groupBy('franchise_id', 'source')
            ->get();

        $map = [];

        foreach ($groups as $group) {
            $oldId = (int) $group->franchise_id;
            $root = DB::table('animes')->where('id', $oldId)->first();

            $newId = DB::table('franchises')->insertGetId([
                'source' => $group->source ?? ($root->source ?? 'jikan'),
                'representative_anime_id' => $root?->id,
                'title' => $root?->title,
                'title_english' => $root?->title_english,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $map[$oldId] = $newId;
        }

        $orphans = DB::table('animes')->whereNull('franchise_id')->get(['id', 'source', 'title', 'title_english']);
        foreach ($orphans as $orphan) {
            $newId = DB::table('franchises')->insertGetId([
                'source' => $orphan->source,
                'representative_anime_id' => $orphan->id,
                'title' => $orphan->title,
                'title_english' => $orphan->title_english,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('animes')->where('id', $orphan->id)->update([
                'franchise_id_new' => $newId,
            ]);
        }

        foreach ($map as $oldId => $newId) {
            DB::table('animes')->where('franchise_id', $oldId)->update([
                'franchise_id_new' => $newId,
            ]);

            if (Schema::hasTable('anime_videos')) {
                DB::table('anime_videos')->where('franchise_id', $oldId)->update([
                    'franchise_id_new' => $newId,
                ]);
            }
        }

        // Replace franchise_id column
        Schema::table('animes', function (Blueprint $table) {
            $table->dropIndex(['franchise_id']);
            $table->dropColumn('franchise_id');
        });
        Schema::table('animes', function (Blueprint $table) {
            $table->renameColumn('franchise_id_new', 'franchise_id');
        });
        Schema::table('animes', function (Blueprint $table) {
            $table->index('franchise_id');
            $table->foreign('franchise_id')->references('id')->on('franchises')->nullOnDelete();
        });

        if (Schema::hasTable('anime_videos')) {
            Schema::table('anime_videos', function (Blueprint $table) {
                $table->dropIndex(['franchise_id', 'is_public']);
                $table->dropColumn('franchise_id');
            });
            Schema::table('anime_videos', function (Blueprint $table) {
                $table->renameColumn('franchise_id_new', 'franchise_id');
            });
            Schema::table('anime_videos', function (Blueprint $table) {
                $table->index(['franchise_id', 'is_public']);
                $table->foreign('franchise_id')->references('id')->on('franchises')->cascadeOnDelete();
            });
        }

        Schema::table('franchises', function (Blueprint $table) {
            $table->foreign('representative_anime_id')
                ->references('id')
                ->on('animes')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('franchises', function (Blueprint $table) {
            $table->dropForeign(['representative_anime_id']);
        });

        if (Schema::hasTable('anime_videos')) {
            Schema::table('anime_videos', function (Blueprint $table) {
                $table->dropForeign(['franchise_id']);
            });
        }

        Schema::table('animes', function (Blueprint $table) {
            $table->dropForeign(['franchise_id']);
        });

        $franchises = DB::table('franchises')->get(['id', 'representative_anime_id']);
        foreach ($franchises as $franchise) {
            if ($franchise->representative_anime_id) {
                DB::table('animes')
                    ->where('franchise_id', $franchise->id)
                    ->update(['franchise_id' => $franchise->representative_anime_id]);

                if (Schema::hasTable('anime_videos')) {
                    DB::table('anime_videos')
                        ->where('franchise_id', $franchise->id)
                        ->update(['franchise_id' => $franchise->representative_anime_id]);
                }
            }
        }

        Schema::dropIfExists('franchises');
    }
};
