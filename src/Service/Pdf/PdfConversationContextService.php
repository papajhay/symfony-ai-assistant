<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Entity\Conversation;
use App\Entity\Document;
use App\Repository\DocumentRepository;

final readonly class PdfConversationContextService
{
    private const TRUNCATION_NOTICE = '[Le contexte transmis est limité aux premiers passages extraits afin de rester dans la taille de contexte du modèle.]';

    public function __construct(
        private DocumentRepository $documents,
        private int $maxContextCharacters,
    ) {
    }

    public function forConversation(Conversation $conversation, string $sessionId): PdfChatContext
    {
        $documents = $this->documents->findForConversationAndSession($conversation, $sessionId);
        if ([] === $documents) {
            return new PdfChatContext(false);
        }

        $sections = [];
        $remaining = max(0, $this->maxContextCharacters - strlen(self::TRUNCATION_NOTICE) - 2);
        $hasCompleted = false;
        $truncated = false;
        $unavailable = [];

        foreach ($documents as $documentIndex => $document) {
            if (Document::STATUS_COMPLETED !== $document->getStatus()) {
                $error = strtolower($document->getProcessingError() ?? '');
                $unavailable[] = str_contains($error, 'encrypted')
                    ? 'Un document est protégé par mot de passe et n’a pas pu être lu.'
                    : (str_contains($error, 'selectable text') || str_contains($error, 'ocr')
                        ? 'Un document ne contient pas de texte sélectionnable; une reconnaissance OCR est nécessaire.'
                        : 'Un document est vide, illisible ou dans un format PDF non pris en charge.');
                continue;
            }
            $hasCompleted = true;
            $pages = $document->getExtractedPages() ?? [];
            if ([] === $pages && null !== $document->getExtractedText()) {
                $pages = [['pageNumber' => 1, 'text' => $document->getExtractedText()]];
            }

            foreach ($pages as $page) {
                $prefix = sprintf("[Document %d — page %d]\n", $documentIndex + 1, $page['pageNumber']);
                if ($remaining <= strlen($prefix)) {
                    $truncated = true;
                    break 2;
                }
                $pageText = trim($page['text']);
                if ('' === $pageText) {
                    continue;
                }
                $available = $remaining - strlen($prefix);
                if (strlen($pageText) > $available) {
                    $pageText = substr($pageText, 0, $available);
                    $truncated = true;
                }
                $section = $prefix.$pageText;
                $sections[] = $section;
                $remaining -= strlen($section) + 2;
                if ($truncated) {
                    break 2;
                }
            }
        }

        if ([] === $sections) {
            $message = [] !== $unavailable
                ? 'Je n’ai pas pu lire le PDF joint. '.implode(' ', array_unique($unavailable))
                : 'Le PDF ne contient aucun texte exploitable. S’il s’agit d’un document numérisé, une reconnaissance OCR est nécessaire.';

            return new PdfChatContext(true, unavailableMessage: $message);
        }

        if ($truncated) {
            $sections[] = self::TRUNCATION_NOTICE;
        }
        if ([] !== $unavailable) {
            $sections[] = '[Certains documents associés à cette conversation n’ont pas pu être lus.]';
        }

        return new PdfChatContext(true, implode("\n\n", $sections), truncated: $truncated);
    }
}
