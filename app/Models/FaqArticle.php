<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An article of the internal FAQ (staff only). The body is sanitized HTML.
 * Drafts (published = false) are only shown to people who may write.
 */
class FaqArticle extends Model
{
    protected $fillable = ['faq_category_id', 'title', 'body', 'keywords', 'published', 'customer_visible'];

    protected $attributes = [
        'faq_category_id' => null,
        'keywords' => null,
        'published' => true,
        'customer_visible' => false,
        'views' => 0,
    ];

    protected function casts(): array
    {
        return ['published' => 'boolean', 'customer_visible' => 'boolean', 'views' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FaqCategory::class, 'faq_category_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** Published articles, plus drafts for those who may write. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->hasPermission('faq:write') ? $query : $query->where('published', true);
    }

    /** Published articles marked "may be sent to customers": the ones agents can put into answers. */
    public function scopeForAnswers(Builder $query): Builder
    {
        return $query->where('published', true)->where('customer_visible', true);
    }

    /** Title, keywords and text contain the words (every word must match somewhere). */
    public function scopeSearch(Builder $query, string $text): Builder
    {
        foreach (array_filter(preg_split('/\s+/', trim($text)) ?: []) as $word) {
            $like = '%'.addcslashes(mb_substr($word, 0, 50), '%_\\').'%';
            $query->where(fn ($q) => $q->where('title', 'like', $like)->orWhere('keywords', 'like', $like)->orWhere('body', 'like', $like));
        }

        return $query;
    }
}
