<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestRunResult extends Model
{
    protected $fillable = [
        'test_run_id',
        'test_case_id',
        'browser',
        'title',
        'status',
        'duration_ms',
        'failed_step',
        'error_message',
        'error_stack',
        'retry_count',
    ];

    protected function casts(): array
    {
        return [
            'duration_ms' => 'integer',
            'retry_count' => 'integer',
        ];
    }

    public function testRun(): BelongsTo
    {
        return $this->belongsTo(TestRun::class);
    }

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class);
    }

    public function artifacts(): HasMany
    {
        return $this->hasMany(TestArtifact::class);
    }

    public function jiraIssues(): HasMany
    {
        return $this->hasMany(JiraIssue::class);
    }
}
