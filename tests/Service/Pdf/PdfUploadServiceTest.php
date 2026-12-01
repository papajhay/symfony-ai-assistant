<?php

declare(strict_types=1);

namespace App\Tests\Service\Pdf;

use App\Entity\Document;
use App\Repository\DocumentRepository;
use App\Service\Pdf\PdfDocumentStorage;
use App\Service\Pdf\PdfUploadException;
use App\Service\Pdf\PdfUploadService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Filesystem\Filesystem;

final class PdfUploadServiceTest extends TestCase
{
    private string $projectDir;
    private PdfDocumentStorage $storage;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/pdf-upload-test-'.bin2hex(random_bytes(8));
        mkdir($this->projectDir.'/public', 0700, true);
        $this->storage = new PdfDocumentStorage($this->projectDir);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testValidPdfIsStoredPrivatelyWithGeneratedFilenameAndMetadata(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('persist')->with(self::isInstanceOf(Document::class));
        $entityManager->expects(self::once())->method('flush');
        $service = new PdfUploadService($this->storage, $entityManager, $this->createMock(DocumentRepository::class), 1024);
        $file = $this->uploadedFile($this->validPdf(), '../example.pdf');

        $document = $service->upload($file, str_repeat('a', 64));

        self::assertSame('example.pdf', $document->getOriginalName());
        self::assertSame('application/pdf', $document->getMimeType());
        self::assertSame(Document::STATUS_PENDING, $document->getStatus());
        self::assertSame(str_repeat('a', 64), $document->getSessionId());
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}\.pdf$/', $document->getStoredFilename());
        $stored = $this->projectDir.'/var/uploads/pdfs/'.$document->getStoredFilename();
        self::assertFileExists($stored);
        self::assertStringStartsNotWith(realpath($this->projectDir.'/public'), realpath($stored));
        self::assertSame(0600, fileperms($stored) & 0777);
    }

    public function testNonPdfIsRejected(): void
    {
        $service = $this->service();
        $file = $this->uploadedFile('plain text, not a PDF', 'not-a-pdf.txt');

        try {
            $service->upload($file, str_repeat('a', 64));
            self::fail('A non-PDF should be rejected.');
        } catch (PdfUploadException $exception) {
            self::assertSame(400, $exception->getHttpStatus());
        }
    }

    public function testFileAboveConfiguredLimitIsRejected(): void
    {
        $service = $this->service(maxFileSize: 12);
        $file = $this->uploadedFile($this->validPdf(), 'large.pdf');

        try {
            $service->upload($file, str_repeat('a', 64));
            self::fail('An oversized upload should be rejected.');
        } catch (PdfUploadException $exception) {
            self::assertSame(413, $exception->getHttpStatus());
        }
    }

    public function testPdfWithBrokenCrossReferenceIsRejected(): void
    {
        $service = $this->service();
        $file = $this->uploadedFile("%PDF-1.4\nnot an xref\nstartxref\n8\n%%EOF\n", 'corrupt.pdf');

        try {
            $service->upload($file, str_repeat('a', 64));
            self::fail('A structurally incomplete PDF should be rejected.');
        } catch (PdfUploadException $exception) {
            self::assertSame(400, $exception->getHttpStatus());
        }
    }

    public function testListingAndLookupAreScopedToVisitorSession(): void
    {
        $owner = str_repeat('a', 64);
        $otherVisitor = str_repeat('b', 64);
        $document = new Document($owner, 'owned.pdf', bin2hex(random_bytes(32)).'.pdf', 'application/pdf', 25);
        $repository = $this->createMock(DocumentRepository::class);
        $repository->expects(self::once())->method('findForSession')->with($owner)->willReturn([$document]);
        $repository->expects(self::exactly(2))->method('findOneBy')->willReturnCallback(
            static function (array $criteria) use ($owner, $otherVisitor, $document): ?Document {
                self::assertSame(['id' => 7, 'sessionId' => $criteria['sessionId']], $criteria);

                return $criteria['sessionId'] === $owner ? $document : null;
            },
        );
        $service = new PdfUploadService($this->storage, $this->createMock(EntityManagerInterface::class), $repository, 1024);

        self::assertSame([$document], $service->listForVisitor($owner));
        self::assertSame($document, $service->findForVisitor(7, $owner));
        self::assertNull($service->findForVisitor(7, $otherVisitor));
    }

    public function testQuarantineAndPurgeDeleteOnlyTheServerNamedFile(): void
    {
        $file = $this->uploadedFile($this->validPdf(), 'to-delete.pdf');
        $storedFilename = $this->storage->store($file);
        $storedPath = $this->projectDir.'/var/uploads/pdfs/'.$storedFilename;
        self::assertFileExists($storedPath);

        $quarantine = $this->storage->quarantine($storedFilename);
        self::assertFileDoesNotExist($storedPath);
        self::assertNotNull($quarantine);
        self::assertFileExists($quarantine);

        $this->storage->purge($quarantine);
        self::assertFileDoesNotExist($quarantine);
    }

    private function service(int $maxFileSize = 1024): PdfUploadService
    {
        return new PdfUploadService(
            $this->storage,
            $this->createMock(EntityManagerInterface::class),
            $this->createMock(DocumentRepository::class),
            $maxFileSize,
        );
    }

    private function uploadedFile(string $content, string $name): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf-test-');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function validPdf(): string
    {
        $content = "%PDF-1.4\n";
        $objectOffset = strlen($content);
        $content .= "1 0 obj\n<< /Type /Catalog >>\nendobj\n";
        $xrefOffset = strlen($content);
        $content .= "xref\n0 2\n0000000000 65535 f \n".sprintf('%010d', $objectOffset)." 00000 n \n";
        $content .= "trailer\n<< /Size 2 /Root 1 0 R >>\nstartxref\n".$xrefOffset."\n%%EOF\n";

        return $content;
    }
}
