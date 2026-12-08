<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Group extends Model
{
    protected $fillable = ['name', 'icon'];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function queues(): BelongsToMany
    {
        return $this->belongsToMany(Queue::class)->withPivot('receives_alerts');
    }
}
