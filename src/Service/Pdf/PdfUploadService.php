<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Entity\Document;
use App\Repository\DocumentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class PdfUploadService
{
    public function __construct(
        private PdfDocumentStorage $storage,
        private EntityManagerInterface $entityManager,
        private DocumentRepository $documents,
        private int $maxFileSize,
    ) {
    }

    public function upload(UploadedFile $file, string $sessionId): Document
    {
        $this->validate($file);
        $fileSize = (int) $file->getSize();
        $storedFilename = $this->storage->store($file);

        try {
            $document = new Document(
                $sessionId,
                self::safeOriginalName($file->getClientOriginalName()),
                $storedFilename,
                'application/pdf',
                $fileSize,
            );
            $this->entityManager->persist($document);
            $this->entityManager->flush();

            return $document;
        } catch (\Throwable $exception) {
            $this->storage->purge($this->storage->quarantine($storedFilename));
            throw new \RuntimeException('The PDF metadata could not be saved.', previous: $exception);
        }
    }

    /** @return list<Document> */
    public function listForVisitor(string $sessionId): array
    {
        return $this->documents->findForSession($sessionId);
    }

    public function findForVisitor(int $id, string $sessionId): ?Document
    {
        return $this->documents->findOneBy(['id' => $id, 'sessionId' => $sessionId]);
    }

    private function validate(UploadedFile $file): void
    {
        if (!$file->isValid()) {
            $status = $file->getError() === UPLOAD_ERR_INI_SIZE || $file->getError() === UPLOAD_ERR_FORM_SIZE ? 413 : 400;
            throw new PdfUploadException($status === 413 ? 'Le fichier dépasse la taille maximale autorisée.' : 'Le téléversement du fichier a échoué.', $status);
        }

        $size = $file->getSize();
        if (null === $size || $size <= 0) {
            throw new PdfUploadException('Le fichier PDF est vide ou illisible.');
        }
        if ($size > $this->maxFileSize) {
            throw new PdfUploadException('Le fichier dépasse la taille maximale autorisée.', 413);
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getPathname());
        if ('application/pdf' !== $mimeType) {
            throw new PdfUploadException('Seuls les fichiers PDF sont acceptés.');
        }

        $path = $file->getPathname();
        $handle = @fopen($path, 'rb');
        if (false === $handle) {
            throw new PdfUploadException('Le fichier PDF ne peut pas être lu.');
        }

        try {
            $header = fread($handle, 1024);
            if (!is_string($header) || 1 !== preg_match('/%PDF-\d\.\d/', $header)) {
                throw new PdfUploadException('Le fichier ne possède pas une signature PDF valide.');
            }

            if (fseek($handle, max(0, $size - 2048)) !== 0) {
                throw new PdfUploadException('Le fichier PDF est corrompu ou incomplet.');
            }
            $ending = stream_get_contents($handle);
            if (!is_string($ending) || 1 !== preg_match('/startxref\s+(\d+)\s+%%EOF\s*$/s', $ending, $match)) {
                throw new PdfUploadException('Le fichier PDF est corrompu ou incomplet.');
            }

            $xrefOffset = filter_var($match[1], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $size - 1]]);
            if (false === $xrefOffset || 0 !== fseek($handle, $xrefOffset)) {
                throw new PdfUploadException('Le fichier PDF contient une table de références invalide.');
            }
            $xref = fread($handle, 256);
            if (!is_string($xref) || (!str_starts_with($xref, 'xref') && 1 !== preg_match('/^\d+\s+\d+\s+obj\b(?=[\s\S]{0,256}\/Type\s*\/XRef)/', $xref))) {
                throw new PdfUploadException('Le fichier PDF contient une table de références invalide.');
            }
        } finally {
            fclose($handle);
        }
    }

    private static function safeOriginalName(string $name): string
    {
        $name = str_replace(['\\', '/'], '_', $name);
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $characters = [];
        preg_match_all('/./us', $name, $characters);

        return implode('', array_slice($characters[0] ?? [], 0, 255)) ?: 'document.pdf';
    }
}
