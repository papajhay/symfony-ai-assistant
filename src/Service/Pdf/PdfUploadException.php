<?php

declare(strict_types=1);

namespace App\Service\Pdf;

final class PdfUploadException extends \RuntimeException
{
    public function __construct(string $message, private readonly int $httpStatus = 400)
    {
        parent::__construct($message);
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }
}
