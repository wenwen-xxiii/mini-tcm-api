<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GitSyncRecord extends Model
{
    protected $fillable = [
        'component_id',
        'test_case_id',
        'proposal_id',
        'approved_by',
        'repo_name',
        'branch_name',
        'commit_sha',
        'pr_number',
        'pr_url',
        'status',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'pr_number' => 'integer',
        ];
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(Component::class);
    }

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class);
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(TestCaseProposal::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
