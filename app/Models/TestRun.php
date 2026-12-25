<?php

namespace App\Models;

use Database\Factories\TestRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestRun extends Model
{
    protected $fillable = [
        'component_id',
        'status',
        'passed_count',
        'failed_count',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'passed_count' => 'integer',
            'failed_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(Component::class);
    }

    /** @use HasFactory<TestRunFactory> */
    use HasFactory;
}
