<?php

namespace App\Mail\Inbound;

final class InboundAttachment
{
    public function __construct(
        public readonly string $filename,
        public readonly string $mime,
        public readonly string $content,
        public readonly ?string $contentId = null,
        public readonly bool $inline = false,
    ) {}

    public function size(): int
    {
        return strlen($this->content);
    }
}
