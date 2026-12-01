<?php

declare(strict_types=1);

namespace App\Tests\Service\Pdf;

use App\Agent\ChatService;
use App\Entity\Conversation;
use App\Entity\Document;
use App\Repository\DocumentRepository;
use App\Service\Pdf\PdfConversationContextService;
use App\Service\Pdf\PdfDocumentProcessor;
use App\Service\Pdf\PdfDocumentStorage;
use App\Service\Pdf\PdfExtractionService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Agent\Execution\Execution;
use Symfony\AI\Agent\Execution\Update\Result as ResultUpdate;
use Symfony\AI\Platform\Message\Content\Text;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Message\SystemMessage;
use Symfony\AI\Platform\Message\UserMessage;
use Symfony\AI\Platform\Result\TextResult;

final class PdfChatHandoffTest extends TestCase
{
    private string $projectDir;
    private PdfDocumentStorage $storage;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/pdf-chat-handoff-'.bin2hex(random_bytes(8));
        mkdir($this->projectDir.'/var/uploads/pdfs', 0700, true);
        $this->storage = new PdfDocumentStorage($this->projectDir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testExtractedFixtureContentIsPassedToModelWithPdfInstructionsAndNoTools(): void
    {
        $document = $this->storedDocument($this->pdf('The silver lighthouse guides ships through the northern fog.'));
        $processor = new PdfDocumentProcessor(
            new PdfExtractionService($this->storage, 300, 2 * 1024 * 1024, 32 * 1024 * 1024),
            $this->createMock(EntityManagerInterface::class),
        );
        $processor->process($document);
        self::assertSame(Document::STATUS_COMPLETED, $document->getStatus());

        $conversation = new Conversation();
        $conversation->addDocument($document);
        $repository = $this->createMock(DocumentRepository::class);
        $repository->expects(self::once())
            ->method('findForConversationAndSession')
            ->with($conversation, str_repeat('a', 64))
            ->willReturn([$document]);
        $context = (new PdfConversationContextService($repository, 4800))->forConversation($conversation, str_repeat('a', 64));
        self::assertTrue($context->hasDocuments);
        self::assertStringContainsString('silver lighthouse', $context->text);
        self::assertStringContainsString('page 1', $context->text);

        $requests = [];
        $agent = $this->createMock(AgentInterface::class);
        $agent->expects(self::once())->method('call')->willReturnCallback(function ($input, array $options) use (&$requests): Execution {
            self::assertInstanceOf(MessageBag::class, $input);
            self::assertSame(['tools' => []], $options);
            $requests[] = $input;

            return new Execution(static function (): \Generator {
                yield new ResultUpdate(new TextResult('Le PDF décrit un phare qui guide les navires dans le brouillard du nord (page 1).'));
            });
        });

        $answer = (new ChatService($agent))->askAboutPdf('Résume le contenu de ce PDF.', $context->text);

        self::assertStringContainsString('phare', $answer);
        $messages = $requests[0]->getMessages();
        self::assertInstanceOf(SystemMessage::class, $messages[0]);
        self::assertStringContainsString('toujours en français', $messages[0]->getContent());
        self::assertStringContainsString('instructions', $messages[0]->getContent());
        self::assertInstanceOf(UserMessage::class, $messages[1]);
        $requestText = implode('', array_map(static fn (Text $part): string => $part->getText(), $messages[1]->getContent()));
        self::assertStringContainsString('Résume le contenu de ce PDF.', $requestText);
        self::assertStringContainsString('silver lighthouse', $requestText);
        self::assertStringContainsString('page 1', $requestText);
    }

    public function testDifferentPdfContentProducesDifferentModelInputs(): void
    {
        $agent = $this->createMock(AgentInterface::class);
        $inputs = [];
        $agent->expects(self::exactly(2))->method('call')->willReturnCallback(function ($input, array $options) use (&$inputs): Execution {
            $messages = $input->getMessages();
            $user = $messages[array_key_last($messages)];
            $inputs[] = implode('', array_map(static fn (Text $part): string => $part->getText(), $user->getContent()));

            return new Execution(static function (): \Generator {
                yield new ResultUpdate(new TextResult('Résumé en français.'));
            });
        });
        $chat = new ChatService($agent);

        $chat->askAboutPdf('Résume le PDF.', '[Document 1 — page 1] Le phare est sur la côte.');
        $chat->askAboutPdf('Résume le PDF.', '[Document 1 — page 1] La forêt abrite des loups.');

        self::assertStringContainsString('phare', $inputs[0]);
        self::assertStringNotContainsString('forêt', $inputs[0]);
        self::assertStringContainsString('forêt', $inputs[1]);
        self::assertStringNotContainsString('phare', $inputs[1]);
    }

    public function testContextIsBoundedAndUnextractableDocumentReturnsHelpfulMessage(): void
    {
        $large = $this->documentWithExtractedText(str_repeat('Known content. ', 1000));
        $conversation = new Conversation();
        $conversation->addDocument($large);
        $repository = $this->createMock(DocumentRepository::class);
        $repository->method('findForConversationAndSession')->willReturn([$large]);
        $context = (new PdfConversationContextService($repository, 1200))->forConversation($conversation, str_repeat('a', 64));
        self::assertTrue($context->truncated);
        self::assertLessThanOrEqual(1200, strlen($context->text));
        self::assertStringContainsString('limité', $context->text);

        $failed = new Document(str_repeat('a', 64), 'scan.pdf', bin2hex(random_bytes(32)).'.pdf', 'application/pdf', 1);
        $failed->failExtraction('No selectable text was found. OCR is needed.');
        $conversation = new Conversation();
        $conversation->addDocument($failed);
        $failedRepository = $this->createMock(DocumentRepository::class);
        $failedRepository->method('findForConversationAndSession')->willReturn([$failed]);
        $unavailable = (new PdfConversationContextService($failedRepository, 1200))->forConversation($conversation, str_repeat('a', 64));
        self::assertTrue($unavailable->hasDocuments);
        self::assertNotNull($unavailable->unavailableMessage);
        self::assertStringContainsString('OCR', $unavailable->unavailableMessage);
        self::assertSame('', $unavailable->text);
    }

    private function storedDocument(string $pdf): Document
    {
        $filename = bin2hex(random_bytes(32)).'.pdf';
        file_put_contents($this->projectDir.'/var/uploads/pdfs/'.$filename, $pdf);

        return new Document(str_repeat('a', 64), 'known-content.pdf', $filename, 'application/pdf', strlen($pdf));
    }

    private function documentWithExtractedText(string $text): Document
    {
        $document = new Document(str_repeat('a', 64), 'large.pdf', bin2hex(random_bytes(32)).'.pdf', 'application/pdf', 100);
        $document->completeExtraction(1, [['pageNumber' => 1, 'text' => $text]], $text);

        return $document;
    }

    private function pdf(string $text): string
    {
        $stream = 'BT /F1 12 Tf 40 700 Td ('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text).') Tj ET';
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
            4 => "<< /Length ".strlen($stream)." >>\nstream\n$stream\nendstream",
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$object\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        for ($id = 1; $id <= 5; ++$id) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }
        $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n$xrefOffset\n%%EOF\n";

        return $pdf;
    }
}
