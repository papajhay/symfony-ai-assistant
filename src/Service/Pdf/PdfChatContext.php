<?php

declare(strict_types=1);

namespace App\Service\Pdf;

final readonly class PdfChatContext
{
    public function __construct(
        public bool $hasDocuments,
        public string $text = '',
        public ?string $unavailableMessage = null,
        public bool $truncated = false,
    ) {
    }
}
