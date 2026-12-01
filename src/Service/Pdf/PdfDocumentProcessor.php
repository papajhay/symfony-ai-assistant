<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Entity\Document;
use Doctrine\ORM\EntityManagerInterface;

final readonly class PdfDocumentProcessor
{
    public function __construct(
        private PdfExtractionService $extractor,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function process(Document $document): PdfExtractionResult
    {
        $document->setStatus(Document::STATUS_PROCESSING);
        $this->entityManager->flush();

        $result = $this->extractor->extract($document);
        if ($result->isSuccessful()) {
            $document->completeExtraction($result->totalPages, $result->pages, $result->text);
        } else {
            $document->failExtraction($result->error ?? 'PDF text extraction failed.', $result->totalPages ?: null);
        }

        $this->entityManager->flush();

        return $result;
    }
}
