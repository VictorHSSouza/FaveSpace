<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportRun extends Model
{
    protected $fillable = ['user_id', 'source', 'kind', 'parameters', 'status', 'next_page', 'imported_count', 'error'];

    protected function casts(): array
    {
        return ['parameters' => 'array', 'next_page' => 'integer', 'imported_count' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
