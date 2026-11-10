<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ModerationEvent extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['before_state' => 'array', 'after_state' => 'array', 'created_at' => 'datetime'];
    }

    public static function record(User $actor, string $action, string $reason, string $targetType, int $targetId, array $before, array $after, ?int $userId = null, ?int $reportId = null): self
    {
        return self::create([
            'actor_id' => $actor->id, 'actor_original_id' => $actor->id, 'action' => $action,
            'user_id' => $userId, 'user_original_id' => $userId,
            'report_id' => $reportId, 'report_original_id' => $reportId,
            'target_type' => $targetType, 'target_id' => $targetId,
            'reason' => $reason, 'before_state' => $before, 'after_state' => $after,
        ]);
    }
}
