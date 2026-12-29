<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestCaseProposal extends Model
{
    protected $fillable = [
        'component_id',
        'component_doc_id',
        'target_test_case_id',
        'ai_provider',
        'ai_model',
        'proposed_title',
        'proposed_steps',
        'proposed_expected_result',
        'proposed_script',
        'status',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
        'version',
    ];

    protected function casts(): array
    {
        return [
            'proposed_steps' => 'array',
            'reviewed_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(Component::class);
    }

    public function componentDoc(): BelongsTo
    {
        return $this->belongsTo(ComponentDoc::class);
    }

    public function targetTestCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class, 'target_test_case_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function gitSyncRecords(): HasMany
    {
        return $this->hasMany(GitSyncRecord::class, 'proposal_id');
    }
}
