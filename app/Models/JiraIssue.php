<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JiraIssue extends Model
{
    protected $fillable = [
        'test_run_result_id',
        'test_case_id',
        'jira_key',
        'jira_url',
        'summary',
        'filing_mode',
        'created_by',
    ];

    public function testRunResult(): BelongsTo
    {
        return $this->belongsTo(TestRunResult::class);
    }

    public function testCase(): BelongsTo
    {
        return $this->belongsTo(TestCase::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
