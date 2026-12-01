<?php

declare(strict_types=1);

namespace App\Tests\Service\Pdf;

use App\Repository\ConversationRepository;
use App\Repository\DocumentRepository;
use App\Service\Pdf\ChatAttachmentService;
use App\Service\Pdf\PdfDocumentStorage;
use App\Service\Pdf\PdfDocumentProcessor;
use App\Service\Pdf\PdfExtractionService;
use App\Service\Pdf\PdfUploadException;
use App\Service\Pdf\PdfUploadService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ChatAttachmentLimitTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/pdf-attachment-limit-'.bin2hex(random_bytes(8));
        mkdir($this->projectDir.'/public', 0700, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testBackendRejectsMoreFilesThanConfigured(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('getConnection');
        $storage = new PdfDocumentStorage($this->projectDir);
        $uploadService = new PdfUploadService($storage, $entityManager, $this->createMock(DocumentRepository::class), 1024);
        $service = new ChatAttachmentService(
            $entityManager,
            $this->createMock(ConversationRepository::class),
            $uploadService,
            new PdfDocumentProcessor(new PdfExtractionService($storage, 300, 2097152, 33554432), $entityManager),
            $storage,
            1,
        );
        $files = [
            $this->fakePdfUpload('first.pdf'),
            $this->fakePdfUpload('second.pdf'),
        ];

        try {
            $service->addMessageWithPdfs(null, 'Question', $files, str_repeat('a', 64));
            self::fail('The backend must enforce its configured attachment count.');
        } catch (PdfUploadException $exception) {
            self::assertStringContainsString('1', $exception->getMessage());
        }
    }

    private function fakePdfUpload(string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'attachment-limit-');
        file_put_contents($path, 'test payload');

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }
}
