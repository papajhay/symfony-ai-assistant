<?php

declare(strict_types=1);

namespace App\Tests\Service\Pdf;

use App\Entity\Document;
use App\Service\Pdf\PdfDocumentProcessor;
use App\Service\Pdf\PdfDocumentStorage;
use App\Service\Pdf\PdfExtractionService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class PdfExtractionServiceTest extends TestCase
{
    private string $projectDir;
    private PdfDocumentStorage $storage;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/pdf-extraction-'.bin2hex(random_bytes(8));
        $this->storage = new PdfDocumentStorage($this->projectDir);
        mkdir($this->projectDir.'/var/uploads/pdfs', 0700, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testExtractsTextAndPreservesPageNumbers(): void
    {
        $document = $this->document($this->pdf(['First page text.', 'Second page text.']));

        $result = $this->extractor()->extract($document);

        self::assertTrue($result->isSuccessful());
        self::assertSame(2, $result->totalPages);
        self::assertSame([1, 2], array_column($result->pages, 'pageNumber'));
        self::assertStringContainsString('First page text.', $result->pages[0]['text']);
        self::assertStringContainsString('Second page text.', $result->pages[1]['text']);
        self::assertStringContainsString("\n\n", $result->text);
    }

    public function testEmptyTextAndCorruptedPdfAreReportedAsFailed(): void
    {
        $empty = $this->document($this->pdf(['']));
        $emptyResult = $this->extractor()->extract($empty);
        self::assertSame(Document::STATUS_FAILED, $emptyResult->status);
        self::assertStringContainsString('No selectable text', $emptyResult->error);

        $corrupted = $this->document('not a pdf');
        $corruptResult = $this->extractor()->extract($corrupted);
        self::assertSame(Document::STATUS_FAILED, $corruptResult->status);
        self::assertNotEmpty($corruptResult->error);
    }

    public function testEncryptedAndMissingFilesAreReportedWithoutExposingPaths(): void
    {
        $encrypted = $this->document($this->pdf(['Text'], true));
        $encryptedResult = $this->extractor()->extract($encrypted);
        self::assertSame(Document::STATUS_FAILED, $encryptedResult->status);
        self::assertStringContainsString('encrypted', strtolower($encryptedResult->error));

        $missing = new Document(str_repeat('a', 64), 'missing.pdf', str_repeat('f', 64).'.pdf', 'application/pdf', 10);
        $missingResult = $this->extractor()->extract($missing);
        self::assertSame(Document::STATUS_FAILED, $missingResult->status);
        self::assertStringNotContainsString($this->projectDir, $missingResult->error);
    }

    public function testProcessorPersistsExtractionStatusAndResults(): void
    {
        $document = $this->document($this->pdf(['Page text.']));
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::exactly(2))->method('flush');
        $processor = new PdfDocumentProcessor($this->extractor(), $entityManager);

        $result = $processor->process($document);

        self::assertTrue($result->isSuccessful());
        self::assertSame(Document::STATUS_COMPLETED, $document->getStatus());
        self::assertSame(1, $document->getPageCount());
        self::assertStringContainsString('Page text.', $document->getExtractedText());
        self::assertSame(1, $document->getExtractedPages()[0]['pageNumber']);
    }

    public function testProcessorPersistsFailureStatusForUnreadablePdf(): void
    {
        $document = $this->document('broken pdf');
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::exactly(2))->method('flush');

        $result = (new PdfDocumentProcessor($this->extractor(), $entityManager))->process($document);

        self::assertFalse($result->isSuccessful());
        self::assertSame(Document::STATUS_FAILED, $document->getStatus());
        self::assertNotEmpty($document->getProcessingError());
        self::assertNull($document->getExtractedText());
    }

    private function extractor(): PdfExtractionService
    {
        return new PdfExtractionService($this->storage, 300, 2 * 1024 * 1024, 32 * 1024 * 1024);
    }

    private function document(string $content): Document
    {
        $filename = bin2hex(random_bytes(32)).'.pdf';
        file_put_contents($this->projectDir.'/var/uploads/pdfs/'.$filename, $content);

        return new Document(str_repeat('a', 64), 'sample.pdf', $filename, 'application/pdf', strlen($content));
    }

    /** @param list<string> $pageTexts */
    private function pdf(array $pageTexts, bool $encrypted = false): string
    {
        $objects = [];
        $kids = [];
        foreach ($pageTexts as $index => $_) {
            $kids[] = (3 + 2 * $index).' 0 R';
        }
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($pageTexts).' >>';
        foreach ($pageTexts as $index => $pageText) {
            $pageObject = 3 + 2 * $index;
            $contentObject = $pageObject + 1;
            $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $pageText);
            $stream = '' === $pageText ? '' : 'BT /F1 12 Tf 40 700 Td ('.$escaped.') Tj ET';
            $objects[$pageObject] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 '.(3 + 2 * count($pageTexts)).' 0 R >> >> /Contents '.$contentObject.' 0 R >>';
            $objects[$contentObject] = "<< /Length ".strlen($stream)." >>\nstream\n".$stream."\nendstream";
        }
        $objects[3 + 2 * count($pageTexts)] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id." 0 obj\n".$object."\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $count = max(array_keys($objects)) + 1;
        $pdf .= "xref\n0 $count\n0000000000 65535 f \n";
        for ($id = 1; $id < $count; ++$id) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
        }
        $pdf .= "trailer\n<< /Size $count /Root 1 0 R".($encrypted ? ' /Encrypt 99 0 R' : '')." >>\nstartxref\n$xrefOffset\n%%EOF\n";

        return $pdf;
    }
}
