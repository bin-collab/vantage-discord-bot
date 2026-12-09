<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class KnowledgeBase extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'code',
        'description',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (KnowledgeBase $knowledgeBase): void {
            if (blank($knowledgeBase->code)) {
                $base = Str::slug((string) $knowledgeBase->name, '_');
                $knowledgeBase->code = $base !== '' && ! static::query()->where('code', $base)->exists()
                    ? Str::limit($base, 64, '')
                    : 'kb_'.Str::lower(Str::random(8));
            }
        });
    }

    /**
     * @return HasMany<KnowledgeDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(KnowledgeDocument::class);
    }
}
