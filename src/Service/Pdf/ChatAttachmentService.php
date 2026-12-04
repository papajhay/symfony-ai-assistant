<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Entity\Conversation;
use App\Entity\Document;
use App\Entity\Message;
use App\Repository\ConversationRepository;
use App\Service\ConversationNotFoundException;
use App\Service\ConversationAgentMismatchException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class ChatAttachmentService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ConversationRepository $conversations,
        private PdfUploadService $uploads,
        private PdfDocumentProcessor $processor,
        private PdfDocumentStorage $storage,
        private int $maxFilesPerMessage,
    ) {
    }

    /** @param list<UploadedFile> $files */
    public function addMessageWithPdfs(?int $conversationId, string $message, array $files, string $sessionId, string $agentType = Conversation::AGENT_DOCUMENTATION): Conversation
    {
        if ([] === $files || count($files) > $this->maxFilesPerMessage) {
            throw new PdfUploadException(sprintf('Joignez entre 1 et %d fichiers PDF.', $this->maxFilesPerMessage));
        }

        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        $storedDocuments = [];

        try {
            $conversation = null === $conversationId ? new Conversation() : $this->conversations->find($conversationId);
            if (!$conversation instanceof Conversation || !$conversation->claimForVisitor($sessionId)) {
                throw new ConversationNotFoundException();
            }

            if (null !== $conversation->getId() && $conversation->getAgentType() !== $agentType) {
                throw new ConversationAgentMismatchException();
            }

            if (null === $conversation->getId()) {
                $conversation->setAgentType($agentType);
                $conversation->setTitleFromFirstMessage($message);
                $this->entityManager->persist($conversation);
            }
            $conversation->addMessage(new Message('user', $message));

            foreach ($files as $file) {
                if (!$file instanceof UploadedFile) {
                    throw new PdfUploadException('Un fichier joint est invalide.');
                }

                $document = $this->uploads->upload($file, $sessionId);
                $storedDocuments[] = $document;
                $this->processor->process($document);
                $conversation->addDocument($document);
            }

            $this->entityManager->flush();
            $connection->commit();

            return $conversation;
        } catch (\Throwable $exception) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            foreach ($storedDocuments as $document) {
                try {
                    $this->storage->purge($this->storage->quarantine($document->getStoredFilename()));
                } catch (\Throwable) {
                    // The original exception is more useful; cleanup failures are logged by the caller.
                }
            }

            throw $exception;
        }
    }
}
