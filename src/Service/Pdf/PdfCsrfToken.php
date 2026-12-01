<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use Symfony\Component\HttpFoundation\RequestStack;

final readonly class PdfCsrfToken
{
    public function __construct(private RequestStack $requestStack)
    {
    }

    public function token(string $purpose): string
    {
        $session = $this->requestStack->getSession();
        $key = '_pdf_csrf_'.$purpose;
        $token = $session->get($key);
        if (!is_string($token) || 1 !== preg_match('/^[a-f0-9]{64}$/', $token)) {
            $token = bin2hex(random_bytes(32));
            $session->set($key, $token);
        }

        return $token;
    }

    public function isValid(string $purpose, ?string $submitted): bool
    {
        if (null === $submitted || '' === $submitted) {
            return false;
        }

        return hash_equals($this->token($purpose), $submitted);
    }
}
