<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FaqCategory extends Model
{
    protected $fillable = ['name', 'icon', 'position'];

    protected $attributes = [
        'icon' => null,
        'position' => 0,
    ];

    public function articles(): HasMany
    {
        return $this->hasMany(FaqArticle::class);
    }

    public function label(): string
    {
        return trim(($this->icon ? $this->icon.' ' : '').$this->name);
    }
}
