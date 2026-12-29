<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ComponentDoc extends Model
{
    protected $fillable = [
        'component_id',
        'version',
        'markdown_content',
        'frontmatter',
        'content_hash',
        'embedding_json',
        'generation_status',
        'generation_error',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'frontmatter' => 'array',
            'embedding_json' => 'array',
        ];
    }

    public function component(): BelongsTo
    {
        return $this->belongsTo(Component::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(TestCaseProposal::class);
    }
}
