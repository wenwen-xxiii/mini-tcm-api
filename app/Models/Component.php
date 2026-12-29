<?php

namespace App\Models;

use Database\Factories\ComponentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Component extends Model
{
    /** @use HasFactory<ComponentFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'route',
        'description',
        'current_doc_id',
        'auto_file_jira',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'auto_file_jira' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Component $component): void {
            if (empty($component->slug)) {
                $base = Str::slug($component->name) ?: 'component';
                $slug = $base;
                $suffix = 2;
                while (static::where('slug', $slug)->exists()) {
                    $slug = "{$base}-{$suffix}";
                    $suffix++;
                }
                $component->slug = $slug;
            }
        });
    }

    public function docs(): HasMany
    {
        return $this->hasMany(ComponentDoc::class)->orderByDesc('version');
    }

    public function currentDoc(): BelongsTo
    {
        return $this->belongsTo(ComponentDoc::class, 'current_doc_id');
    }

    public function testCases(): HasMany
    {
        return $this->hasMany(TestCase::class);
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(TestCaseProposal::class);
    }

    public function gitSyncRecords(): HasMany
    {
        return $this->hasMany(GitSyncRecord::class);
    }

    public function testRuns(): HasMany
    {
        return $this->hasMany(TestRun::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
