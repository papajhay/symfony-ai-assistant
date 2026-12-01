<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\VisitorIdentity;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class VisitorIdentityTest extends TestCase
{
    public function testIdentityIsStableWithinSessionAndDifferentAcrossSessions(): void
    {
        $firstSession = new Session(new MockArraySessionStorage());
        $firstRequest = Request::create('/');
        $firstRequest->setSession($firstSession);
        $stack = new RequestStack();
        $stack->push($firstRequest);
        $identity = new VisitorIdentity($stack);

        $first = $identity->get();
        self::assertSame($first, $identity->get());

        $secondRequest = Request::create('/');
        $secondRequest->setSession(new Session(new MockArraySessionStorage()));
        $stack->pop();
        $stack->push($secondRequest);

        self::assertNotSame($first, $identity->get());
    }
}
