<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('franchise_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('franchise_id')->constrained('franchises')->restrictOnDelete();
            $table->foreignId('status_id')->nullable()->constrained('anime_list_status')->nullOnDelete();
            $table->integer('progress')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->boolean('favorite')->default(false);
            $table->boolean('is_public')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'franchise_id']);
        });

        Schema::create('franchise_list_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('franchise_list_id')->constrained('franchise_lists')->cascadeOnDelete();
            $table->text('review');
            $table->boolean('is_public')->default(true);
            $table->timestamps();
        });

        Schema::create('franchise_list_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('franchise_list_id')->constrained('franchise_lists')->cascadeOnDelete();
            $table->unsignedTinyInteger('score');
            $table->timestamps();
        });

        if (! Schema::hasTable('anime_lists')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        DB::table('animes')->whereNull('franchise_id')->orderBy('id')->chunkById(500, function ($animes): void {
            foreach ($animes as $anime) {
                $franchiseId = DB::table('franchises')->insertGetId([
                    'source' => $anime->source,
                    'representative_anime_id' => $anime->id,
                    'title' => $anime->title,
                    'title_english' => $anime->title_english,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('animes')->where('id', $anime->id)->update(['franchise_id' => $franchiseId]);
            }
        });

        $lists = DB::table('anime_lists')
            ->join('animes', 'animes.id', '=', 'anime_lists.anime_id')
            ->select(
                'anime_lists.*',
                'animes.franchise_id as anime_franchise_id',
            )
            ->get();

        $franchiseListByKey = [];
        foreach ($lists as $row) {
            if (! $row->anime_franchise_id) {
                continue;
            }
            $key = $row->user_id.':'.$row->anime_franchise_id;
            if (! isset($franchiseListByKey[$key])) {
                $franchiseListByKey[$key] = DB::table('franchise_lists')->insertGetId([
                    'user_id' => $row->user_id,
                    'franchise_id' => $row->anime_franchise_id,
                    'status_id' => null,
                    'progress' => null,
                    'score' => null,
                    'favorite' => (bool) ($row->favorite ?? false),
                    'is_public' => (bool) ($row->is_public ?? false),
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                ]);
            } else {
                if (! $row->is_public) {
                    DB::table('franchise_lists')->where('id', $franchiseListByKey[$key])->update(['is_public' => false]);
                }
                if ($row->favorite) {
                    DB::table('franchise_lists')->where('id', $franchiseListByKey[$key])->update(['favorite' => true]);
                }
            }
        }

        if ($driver === 'sqlite') {
            $scores = Schema::hasTable('anime_list_scores')
                ? DB::table('anime_list_scores')->get()
                : collect();
            $reviews = Schema::hasTable('anime_list_reviews')
                ? DB::table('anime_list_reviews')->get()
                : collect();

            Schema::disableForeignKeyConstraints();
            Schema::dropIfExists('anime_list_scores');
            Schema::dropIfExists('anime_list_reviews');
            Schema::dropIfExists('anime_lists');

            Schema::create('anime_lists', function (Blueprint $table) {
                $table->id();
                $table->foreignId('franchise_list_id')->constrained('franchise_lists')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('anime_id')->constrained('animes')->restrictOnDelete();
                $table->foreignId('status_id')->nullable()->constrained('anime_list_status')->nullOnDelete();
                $table->integer('progress')->nullable();
                $table->integer('score')->nullable();
                $table->boolean('favorite')->default(false);
                $table->boolean('is_public')->default(false);
                $table->timestamps();
                $table->unique(['franchise_list_id', 'anime_id']);
            });

            Schema::create('anime_list_reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('anime_list_id')->constrained('anime_lists')->cascadeOnDelete();
                $table->text('review');
                $table->boolean('is_public')->default(true);
                $table->timestamps();
            });

            Schema::create('anime_list_scores', function (Blueprint $table) {
                $table->id();
                $table->foreignId('anime_list_id')->constrained('anime_lists')->cascadeOnDelete();
                $table->unsignedTinyInteger('score');
                $table->timestamps();
            });

            foreach ($lists as $row) {
                if (! $row->anime_franchise_id) {
                    continue;
                }
                $key = $row->user_id.':'.$row->anime_franchise_id;
                DB::table('anime_lists')->insert([
                    'id' => $row->id,
                    'franchise_list_id' => $franchiseListByKey[$key],
                    'user_id' => $row->user_id,
                    'anime_id' => $row->anime_id,
                    'status_id' => $row->status_id,
                    'progress' => $row->progress,
                    'score' => $row->score,
                    'favorite' => (bool) ($row->favorite ?? false),
                    'is_public' => (bool) ($row->is_public ?? false),
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
            }

            $validListIds = $lists->whereNotNull('anime_franchise_id')->pluck('id')->all();

            foreach ($reviews as $review) {
                if (! in_array($review->anime_list_id, $validListIds, true)) {
                    continue;
                }
                DB::table('anime_list_reviews')->insert((array) $review);
            }

            foreach ($scores as $score) {
                if (! in_array($score->anime_list_id, $validListIds, true)) {
                    continue;
                }
                DB::table('anime_list_scores')->insert((array) $score);
            }

            Schema::enableForeignKeyConstraints();
        } else {
            Schema::table('anime_lists', function (Blueprint $table) {
                $table->foreignId('franchise_list_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('franchise_lists')
                    ->cascadeOnDelete();
            });

            foreach ($lists as $row) {
                if (! $row->anime_franchise_id) {
                    continue;
                }
                $key = $row->user_id.':'.$row->anime_franchise_id;
                DB::table('anime_lists')->where('id', $row->id)->update([
                    'franchise_list_id' => $franchiseListByKey[$key],
                ]);
            }

            DB::table('anime_lists')->whereNull('franchise_list_id')->delete();

            Schema::table('anime_lists', function (Blueprint $table) {
                $table->dropUnique(['user_id', 'anime_id']);
            });

            Schema::table('anime_lists', function (Blueprint $table) {
                $table->unique(['franchise_list_id', 'anime_id']);
            });

            if ($driver === 'pgsql') {
                DB::statement('ALTER TABLE anime_lists ALTER COLUMN status_id DROP NOT NULL');
                DB::statement('ALTER TABLE anime_lists ALTER COLUMN progress DROP NOT NULL');
                DB::statement('ALTER TABLE anime_lists ALTER COLUMN score DROP NOT NULL');
            } else {
                DB::statement('ALTER TABLE anime_lists MODIFY status_id BIGINT UNSIGNED NULL');
                DB::statement('ALTER TABLE anime_lists MODIFY progress INT NULL');
                DB::statement('ALTER TABLE anime_lists MODIFY score INT NULL');
            }
        }
    }

    public function down(): void
    {
        throw new LogicException('This data transformation cannot be safely reversed. Restore a verified backup or apply a forward migration.');
    }
};
