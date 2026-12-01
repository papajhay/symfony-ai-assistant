<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Entity\Document;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class PdfDocumentStorage
{
    private string $directory;

    public function __construct(string $projectDir)
    {
        $this->directory = $projectDir.'/var/uploads/pdfs';
    }

    public function store(UploadedFile $file): string
    {
        $this->ensurePrivateDirectory();
        $filename = bin2hex(random_bytes(32)).'.pdf';

        try {
            $file->move($this->directory, $filename);
            if (!@chmod($this->directory.'/'.$filename, 0600)) {
                throw new \RuntimeException('Could not secure the uploaded file permissions.');
            }
        } catch (\Throwable $exception) {
            @unlink($this->directory.'/'.$filename);
            throw new \RuntimeException('The PDF could not be stored.', previous: $exception);
        }

        return $filename;
    }

    /** Internal access for trusted server-side processing only. */
    public function pathForDocument(Document $document): string
    {
        $path = $this->pathFor($document->getStoredFilename());
        if (!is_file($path) || is_link($path)) {
            throw new \RuntimeException('The stored PDF file is missing or invalid.');
        }

        return $path;
    }

    /** Move into a private quarantine name so a failed DB delete can be rolled back. */
    public function quarantine(string $filename): ?string
    {
        $path = $this->pathFor($filename);
        if (!is_file($path)) {
            return null;
        }

        $quarantine = $path.'.deleting.'.bin2hex(random_bytes(8));
        if (!@rename($path, $quarantine)) {
            throw new \RuntimeException('The PDF file could not be prepared for deletion.');
        }

        return $quarantine;
    }

    public function restore(string $filename, ?string $quarantine): void
    {
        if (null !== $quarantine && is_file($quarantine) && !@rename($quarantine, $this->pathFor($filename))) {
            throw new \RuntimeException('The PDF file could not be restored.');
        }
    }

    public function purge(?string $quarantine): void
    {
        if (null !== $quarantine && is_file($quarantine) && !@unlink($quarantine)) {
            throw new \RuntimeException('The PDF file could not be removed.');
        }
    }

    private function ensurePrivateDirectory(): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('The private PDF directory could not be created.');
        }
        if (is_link($this->directory)) {
            throw new \RuntimeException('The private PDF directory cannot be a symbolic link.');
        }
        $resolved = realpath($this->directory);
        $public = realpath(dirname($this->directory, 3).'/public');

        if (false === $resolved || (false !== $public && ($resolved === $public || str_starts_with($resolved, $public.DIRECTORY_SEPARATOR)))) {
            throw new \RuntimeException('The PDF storage directory must be outside the public directory.');
        }

        if (!@chmod($resolved, 0700)) {
            throw new \RuntimeException('The private PDF directory permissions could not be secured.');
        }
    }

    private function pathFor(string $filename): string
    {
        if (1 !== preg_match('/^[a-f0-9]{64}\.pdf$/', $filename)) {
            throw new \InvalidArgumentException('Invalid server-generated PDF filename.');
        }

        return $this->directory.'/'.$filename;
    }
}
