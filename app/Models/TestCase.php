<?php

namespace App\Models;

use Database\Factories\TestCaseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestCase extends Model
{
    protected $fillable = [
        'component_id',
        'title',
        'steps',
        'expected_result',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'steps' => 'array',
        ];
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(Component::class);
    }

    /** @use HasFactory<TestCaseFactory> */
    use HasFactory;
}
