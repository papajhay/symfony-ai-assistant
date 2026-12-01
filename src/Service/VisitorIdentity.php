<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\RequestStack;

final readonly class VisitorIdentity
{
    private const SESSION_KEY = '_pdf_visitor_identity';

    public function __construct(private RequestStack $requestStack)
    {
    }

    public function get(): string
    {
        $session = $this->requestStack->getSession();
        $identity = $session->get(self::SESSION_KEY);

        if (!is_string($identity) || 1 !== preg_match('/^[a-f0-9]{64}$/', $identity)) {
            $identity = bin2hex(random_bytes(32));
            $session->set(self::SESSION_KEY, $identity);
        }

        return $identity;
    }
}
