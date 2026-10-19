<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FranchiseListReview extends Model
{
    use HasFactory;

    protected $fillable = [
        'franchise_list_id',
        'review',
        'is_public',
    ];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
        ];
    }

    public function franchiseList(): BelongsTo
    {
        return $this->belongsTo(FranchiseList::class);
    }
}
