<?php

namespace App\Models;

use Database\Factories\TestRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestRun extends Model
{
    /** @use HasFactory<TestRunFactory> */
    use HasFactory;

    protected $fillable = [
        'component_id',
        'suite_name',
        'browsers',
        'trigger_source',
        'target_url',
        'triggered_by',
        'status',
        'passed_count',
        'failed_count',
        'flaky_count',
        'error_summary',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'browsers' => 'array',
            'passed_count' => 'integer',
            'failed_count' => 'integer',
            'flaky_count' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(Component::class);
    }

    public function triggeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function results(): HasMany
    {
        return $this->hasMany(TestRunResult::class);
    }

    public function artifacts(): HasMany
    {
        return $this->hasMany(TestArtifact::class);
    }
}
