<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TestEnvironment extends Model
{
    protected $fillable = [
        'name',
        'target_url',
        'e2e_test_user_email',
        'e2e_test_user_password',
        'is_default',
        'created_by',
    ];

    protected $hidden = [
        'e2e_test_user_password',
    ];

    protected function casts(): array
    {
        return [
            'e2e_test_user_password' => 'encrypted',
            'is_default' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
