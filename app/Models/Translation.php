<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One text edited in Administration → Languages (see App\Support\Translations).
 */
class Translation extends Model
{
    protected $fillable = ['locale', 'group', 'key', 'value'];
}
