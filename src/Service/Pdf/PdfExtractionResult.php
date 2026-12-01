<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Entity\Document;

final readonly class PdfExtractionResult
{
    /** @param list<array{pageNumber: int, text: string}> $pages */
    public function __construct(
        public ?int $documentId,
        public string $originalFilename,
        public int $totalPages,
        public array $pages,
        public string $text,
        public string $status,
        public ?string $error = null,
    ) {
    }

    public function isSuccessful(): bool
    {
        return Document::STATUS_COMPLETED === $this->status;
    }
}
