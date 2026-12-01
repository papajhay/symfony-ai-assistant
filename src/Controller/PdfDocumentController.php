<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Document;
use App\Service\Pdf\PdfCsrfToken;
use App\Service\Pdf\PdfDocumentStorage;
use App\Service\Pdf\PdfUploadService;
use App\Service\VisitorIdentity;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/pdf/documents', name: 'pdf_documents_')]
final class PdfDocumentController
{
    #[Route('', name: 'list', methods: ['GET'])]
    public function list(VisitorIdentity $identity, PdfUploadService $uploads): JsonResponse
    {
        return new JsonResponse(['documents' => array_map(self::serializeDocument(...), $uploads->listForVisitor($identity->get()))]);
    }

    #[Route('/{id}', name: 'delete', requirements: ['id' => '\\d+'], methods: ['DELETE'])]
    public function delete(
        int $id,
        Request $request,
        VisitorIdentity $identity,
        PdfCsrfToken $csrf,
        PdfUploadService $uploads,
        PdfDocumentStorage $storage,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger,
    ): JsonResponse {
        $token = $request->headers->get('X-CSRF-Token');
        if (null === $token) {
            try {
                $payload = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
                $token = is_array($payload) && is_string($payload['_token'] ?? null) ? $payload['_token'] : null;
            } catch (\JsonException) {
                $token = null;
            }
        }

        if (!$csrf->isValid('delete', $token)) {
            return new JsonResponse(['error' => 'Le jeton de sécurité est invalide. Rechargez la page puis réessayez.'], 419);
        }

        // The ID is only a lookup key. Ownership is always part of the database query.
        $document = $uploads->findForVisitor($id, $identity->get());
        if (!$document instanceof Document) {
            return new JsonResponse(['error' => 'Document introuvable.'], 404);
        }

        try {
            $quarantine = $storage->quarantine($document->getStoredFilename());
            $entityManager->remove($document);
            $entityManager->flush();
        } catch (\Throwable $exception) {
            if (isset($quarantine)) {
                try {
                    $storage->restore($document->getStoredFilename(), $quarantine);
                } catch (\Throwable $restoreException) {
                    $logger->critical('Could not restore a PDF after a failed document deletion.', ['exception' => $restoreException]);
                }
            }
            $logger->error('PDF deletion failed.', ['exception' => $exception]);

            return new JsonResponse(['error' => 'Le document n’a pas pu être supprimé. Réessayez plus tard.'], 500);
        }

        try {
            $storage->purge($quarantine ?? null);
        } catch (\Throwable $exception) {
            $logger->error('PDF metadata was deleted, but its private file needs cleanup.', ['exception' => $exception]);

            return new JsonResponse(['error' => 'Le document a été retiré de la liste, mais son fichier nécessite un nettoyage.'], 500);
        }

        return new JsonResponse(['deleted' => true]);
    }

    /** @return array<string, int|string> */
    private static function serializeDocument(Document $document): array
    {
        return [
            'id' => $document->getId(),
            'originalName' => $document->getOriginalName(),
            'fileSize' => $document->getFileSize(),
            'status' => $document->getStatus(),
            'createdAt' => $document->getCreatedAt()->format(DATE_ATOM),
        ];
    }
}
