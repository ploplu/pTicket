<?php

namespace App\Models;

use App\Support\MailHtml;
use Illuminate\Database\Eloquent\Model;

/**
 * Text added below replies of a queue. The body is plain text or, with
 * format "html", sanitised HTML; both may contain {{placeholders}}.
 */
class Signature extends Model
{
    protected $fillable = ['name', 'body', 'format'];

    protected $attributes = ['format' => 'text'];

    public function isHtml(): bool
    {
        return $this->format === 'html';
    }

    /**
     * The body as plain text (an HTML signature without its tags).
     */
    public function plainText(): string
    {
        return $this->isHtml() ? MailHtml::toText($this->body) : (string) $this->body;
    }
}
