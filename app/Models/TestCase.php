<?php

namespace App\Models;

use Database\Factories\TestCaseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestCase extends Model
{
    /** @use HasFactory<TestCaseFactory> */
    use HasFactory;

    protected $fillable = [
        'component_id',
        'title',
        'steps',
        'expected_result',
        'playwright_script',
        'spec_file_path',
        'source_doc_id',
        'embedding_json',
        'status',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'steps' => 'array',
            'embedding_json' => 'array',
            'approved_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(Component::class);
    }

    public function sourceDoc(): BelongsTo
    {
        return $this->belongsTo(ComponentDoc::class, 'source_doc_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(TestCaseProposal::class, 'target_test_case_id');
    }

    public function runResults(): HasMany
    {
        return $this->hasMany(TestRunResult::class);
    }
}
