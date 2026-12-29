<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestArtifact extends Model
{
    protected $fillable = [
        'test_run_id',
        'test_run_result_id',
        'type',
        'storage_disk',
        'storage_key',
        'mime_type',
        'size_bytes',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    public function testRun(): BelongsTo
    {
        return $this->belongsTo(TestRun::class);
    }

    public function testRunResult(): BelongsTo
    {
        return $this->belongsTo(TestRunResult::class);
    }
}
