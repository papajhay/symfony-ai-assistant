<?php

namespace App\Controller;

use App\Agent\ChatService;
use App\Entity\Conversation;
use App\Service\ConversationNotFoundException;
use App\Service\ConversationAgentMismatchException;
use App\Service\ConversationService;
use App\Service\Pdf\PdfCsrfToken;
use App\Service\Pdf\ChatAttachmentService;
use App\Service\Pdf\PdfUploadException;
use App\Service\Pdf\PdfConversationContextService;
use App\Service\VisitorIdentity;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class ChatController extends AbstractController
{
    #[Route('/chat', name: 'app_chat_ui', methods: ['GET'])]
    public function index(ParameterBagInterface $parameters, PdfCsrfToken $csrf): \Symfony\Component\HttpFoundation\Response
    {
        return $this->render('chat/index.html.twig', [
            'max_pdf_size' => $parameters->get('pdf.max_file_size'),
            'max_pdf_files' => $parameters->get('pdf.max_files_per_message'),
            'pdf_attachment_token' => $csrf->token('chat_attachment'),
        ]);
    }

    #[Route('/chat', name: 'app_chat', methods: ['POST'])]
    public function chat(
        Request $request,
        ChatService $chatService,
        ConversationService $conversationService,
        ChatAttachmentService $attachments,
        PdfConversationContextService $pdfContexts,
        VisitorIdentity $visitorIdentity,
        PdfCsrfToken $csrf,
        LoggerInterface $logger
    ): JsonResponse {
        if ('json' === $request->getContentTypeFormat()) {
            try {
                $data = json_decode($request->getContent(), true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                return new JsonResponse(['error' => 'Le format JSON est invalide.'], 400);
            }
        } else {
            $data = $request->request->all();
        }

        if (!is_array($data)) {
            return new JsonResponse(['error' => 'Le corps de la requête est invalide.'], 400);
        }

        $conversationId = $data['conversationId'] ?? null;
        $requestedAgent = $data['agent'] ?? null;
        if (null === $requestedAgent && null !== $conversationId && is_numeric($conversationId)) {
            $existingConversation = $conversationService->find((int) $conversationId);
            $requestedAgent = $existingConversation?->getAgentType();
        }
        $agentType = $requestedAgent ?? Conversation::AGENT_PEDAGOGICAL;
        if (!is_string($agentType) || !ChatService::isValidAgentType($agentType)) {
            return new JsonResponse(['error' => 'Le type d’agent est invalide.'], 400);
        }

        $question = $data['question'] ?? null;

        if (!is_string($question) || trim($question) === '') {
            return new JsonResponse([
                'error' => 'La question est obligatoire.',
            ], 400);
        }

        if ('' === $conversationId) {
            $conversationId = null;
        }
        if ($conversationId !== null) {
            if (is_string($conversationId) && ctype_digit($conversationId)) {
                $conversationId = filter_var($conversationId, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]);
            } elseif (!is_int($conversationId) || $conversationId < 1) {
                $conversationId = false;
            }

            if ($conversationId === false || $conversationId === null || $conversationId < 1) {
                return new JsonResponse(['error' => 'L’identifiant de conversation est invalide.'], 400);
            }
        }

        $files = $request->files->all('pdfs');
        if ([] !== $files) {
            $attachmentToken = $data['_pdf_token'] ?? null;
            if (!is_string($attachmentToken) || !$csrf->isValid('chat_attachment', $attachmentToken)) {
                return new JsonResponse(['error' => 'Le jeton de sécurité a expiré. Rechargez la page puis réessayez.'], 419);
            }
        }

        try {
            $conversation = [] !== $files
                ? $attachments->addMessageWithPdfs($conversationId, $question, $files, $visitorIdentity->get(), $agentType)
                : $conversationService->addUserMessage($conversationId, $question, $agentType);
        } catch (PdfUploadException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], $exception->getHttpStatus());
        } catch (ConversationNotFoundException) {
            return new JsonResponse(['error' => 'Conversation introuvable ou inaccessible.'], 404);
        } catch (ConversationAgentMismatchException) {
            return new JsonResponse(['error' => 'Cette conversation est associée à un autre agent. Ouvrez une nouvelle conversation pour changer de mode.'], 409);
        } catch (\Throwable $exception) {
            $logger->error('Chat message could not be saved.', ['exception' => $exception]);

            return new JsonResponse(['error' => 'Le message et ses pièces jointes n’ont pas pu être enregistrés.'], 500);
        }

        try {
            $history = $conversationService->getMessages($conversation);
            array_pop($history); // The current question is passed separately.
            $pdfContext = $pdfContexts->forConversation($conversation, $visitorIdentity->get());
            if (!$pdfContext->hasDocuments) {
                $answer = $chatService->ask($question, $history, $agentType);
            } elseif (null !== $pdfContext->unavailableMessage) {
                $answer = $pdfContext->unavailableMessage;
            } else {
                $answer = $chatService->askAboutPdf($question, $pdfContext->text, $history, $agentType);
            }
            $conversationService->addAssistantMessage($conversation, $answer);

            return new JsonResponse([
                'conversationId' => $conversation->getId(),
                'question' => $question,
                'answer' => $answer,
                'response' => $answer,
                'agent' => $conversation->getAgentType(),
            ]);
        } catch (\Throwable $exception) {
            $logger->error('AI chat request failed: '.$exception->getMessage(), [
                'exception_class' => $exception::class,
                'exception' => $exception,
            ]);

            return new JsonResponse([
                'error' => 'Une erreur est survenue lors de la génération de la réponse.',
                'conversationId' => $conversation->getId(),
                'attachmentsSaved' => [] !== $files,
            ], 500);
        }
    }

    #[Route('/chat/conversations', name: 'app_chat_conversations', methods: ['GET'])]
    public function conversations(ConversationService $service): JsonResponse
    {
        return new JsonResponse(['conversations' => array_map(static fn (Conversation $conversation): array => [
            'id' => $conversation->getId(),
            'title' => $conversation->getTitle(),
            'agent' => $conversation->getAgentType(),
            'createdAt' => $conversation->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $conversation->getUpdatedAt()->format(DATE_ATOM),
        ], $service->list())]);
    }

    #[Route('/chat/conversations/{id}', name: 'app_chat_conversation_show', requirements: ['id' => '\\d+'], methods: ['GET'])]
    public function showConversation(int $id, ConversationService $service): JsonResponse
    {
        $conversation = $service->find($id);
        if (!$conversation) {
            return new JsonResponse(['error' => 'Conversation introuvable.'], 404);
        }

        return new JsonResponse([
            'id' => $conversation->getId(),
            'agent' => $conversation->getAgentType(),
            'title' => $conversation->getTitle(),
            'messages' => array_map(static fn ($message): array => [
                'role' => $message->getRole(),
                'content' => $message->getContent(),
                'createdAt' => $message->getCreatedAt()->format(DATE_ATOM),
            ], $service->getMessages($conversation)),
        ]);
    }

    #[Route('/chat/conversations/{id}', name: 'app_chat_conversation_delete', requirements: ['id' => '\\d+'], methods: ['DELETE'])]
    public function deleteConversation(int $id, ConversationService $service): JsonResponse
    {
        $conversation = $service->find($id);
        if (!$conversation) {
            return new JsonResponse(['error' => 'Conversation introuvable.'], 404);
        }
        $service->delete($conversation);
        return new JsonResponse(['deleted' => true]);
    }
}