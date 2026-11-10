<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_events', function (Blueprint $table): void {
            $table->id();
            $table->string('action', 30);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('actor_original_id');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('user_original_id')->nullable();
            $table->foreignId('report_id')->nullable()->constrained('content_reports')->nullOnDelete();
            $table->unsignedBigInteger('report_original_id')->nullable();
            $table->string('target_type', 30);
            $table->unsignedBigInteger('target_id');
            $table->string('reason', 1000);
            $table->text('before_state');
            $table->text('after_state');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['created_at', 'id']);
            $table->index(['user_original_id', 'created_at', 'id'], 'moderation_events_user_created');
            $table->index(['report_original_id', 'created_at', 'id'], 'moderation_events_report_created');
        });
        $immutable = ['id', 'action', 'actor_original_id', 'user_original_id', 'report_original_id', 'target_type', 'target_id', 'reason', 'before_state', 'after_state', 'created_at'];
        $nullable = ['actor_id' => 'users', 'user_id' => 'users', 'report_id' => 'content_reports'];
        if (DB::getDriverName() === 'pgsql') {
            $changes = array_map(fn ($column) => "NEW.{$column} IS DISTINCT FROM OLD.{$column}", $immutable);
            foreach ($nullable as $column => $parentTable) {
                $changes[] = "(NEW.{$column} IS DISTINCT FROM OLD.{$column} AND (NEW.{$column} IS NOT NULL OR EXISTS (SELECT 1 FROM {$parentTable} WHERE id = OLD.{$column})))";
            }
            $condition = implode(' OR ', $changes);
            DB::unprepared("CREATE FUNCTION guard_moderation_events() RETURNS trigger LANGUAGE plpgsql AS \$\$
                BEGIN
                    IF TG_OP = 'DELETE' THEN RAISE EXCEPTION 'Moderation events are immutable'; END IF;
                    IF {$condition} THEN RAISE EXCEPTION 'Moderation events are immutable'; END IF;
                    RETURN NEW;
                END; \$\$");
            DB::unprepared('CREATE TRIGGER moderation_events_immutable BEFORE UPDATE OR DELETE ON moderation_events FOR EACH ROW EXECUTE FUNCTION guard_moderation_events()');
        } else {
            $changes = array_map(fn ($column) => "NEW.{$column} IS NOT OLD.{$column}", $immutable);
            foreach ($nullable as $column => $parentTable) {
                $changes[] = "(NEW.{$column} IS NOT OLD.{$column} AND (NEW.{$column} IS NOT NULL OR EXISTS (SELECT 1 FROM {$parentTable} WHERE id = OLD.{$column})))";
            }
            $condition = implode(' OR ', $changes);
            DB::unprepared("CREATE TRIGGER moderation_events_no_update BEFORE UPDATE ON moderation_events WHEN {$condition} BEGIN SELECT RAISE(ABORT, 'Moderation events are immutable'); END");
            DB::unprepared("CREATE TRIGGER moderation_events_no_delete BEFORE DELETE ON moderation_events BEGIN SELECT RAISE(ABORT, 'Moderation events are immutable'); END");
        }
    }

    public function down(): void
    {
        if (DB::table('moderation_events')->exists()) {
            throw new LogicException('Rollback would discard moderation audit events.');
        }
        Schema::drop('moderation_events');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION guard_moderation_events()');
        }
    }
};
