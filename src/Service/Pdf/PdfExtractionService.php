<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Entity\Document;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

final readonly class PdfExtractionService
{
    public function __construct(
        private PdfDocumentStorage $storage,
        private int $maxPages,
        private int $maxExtractedTextBytes,
        private int $decodeMemoryLimit,
    ) {
    }

    public function extract(Document $document): PdfExtractionResult
    {
        $pages = [];
        $text = '';
        $pageCount = 0;

        try {
            $path = $this->storage->pathForDocument($document);
            if (0 === filesize($path)) {
                return $this->failure($document, 'The PDF file is empty.');
            }

            $config = new Config();
            $config->setDecodeMemoryLimit($this->decodeMemoryLimit);
            $config->setRetainImageContent(false);
            $parsed = (new Parser([], $config))->parseFile($path);
            $parsedPages = $parsed->getPages();
            $pageCount = count($parsedPages);

            if (0 === $pageCount) {
                return $this->failure($document, 'The PDF contains no readable pages.');
            }
            if ($pageCount > $this->maxPages) {
                return $this->failure($document, sprintf('The PDF exceeds the maximum of %d pages.', $this->maxPages), $pageCount);
            }

            foreach ($parsedPages as $index => $page) {
                $pageText = trim($page->getText());
                $pages[] = ['pageNumber' => $index + 1, 'text' => $pageText];
                $text .= (0 === $index ? '' : "\n\n").$pageText;

                if (strlen($text) > $this->maxExtractedTextBytes) {
                    return $this->failure($document, 'The extracted PDF text exceeds the configured limit.', $pageCount);
                }
            }

            if ('' === trim($text)) {
                return $this->failure($document, 'No selectable text was found. This may be a scanned PDF and requires OCR.', $pageCount);
            }

            return new PdfExtractionResult(
                $document->getId(),
                $document->getOriginalName(),
                $pageCount,
                $pages,
                $text,
                Document::STATUS_COMPLETED,
            );
        } catch (\Throwable $exception) {
            $message = str_contains(strtolower($exception->getMessage()), 'secured pdf')
                || str_contains(strtolower($exception->getMessage()), 'possible secured')
                ? 'This PDF is encrypted or password-protected and cannot be processed.'
                : 'The PDF is missing, corrupted, unsupported, or could not be read.';

            return $this->failure($document, $message, $pageCount ?: null);
        }
    }

    private function failure(Document $document, string $error, ?int $pageCount = null): PdfExtractionResult
    {
        return new PdfExtractionResult(
            $document->getId(),
            $document->getOriginalName(),
            $pageCount ?? 0,
            [],
            '',
            Document::STATUS_FAILED,
            $error,
        );
    }
}
