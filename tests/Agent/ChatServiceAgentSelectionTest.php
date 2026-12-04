<?php

declare(strict_types=1);

namespace App\Tests\Agent;

use App\Agent\ChatService;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Agent\Execution\Execution;
use Symfony\AI\Agent\Execution\Update\Result as ResultUpdate;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Result\TextResult;

final class ChatServiceAgentSelectionTest extends TestCase
{
    public function testPedagogicalAgentIsSelectedWithoutTools(): void
    {
        $pedagogical = $this->agentReturning('Réponse pédagogique.');
        $documentation = $this->createMock(AgentInterface::class);
        $documentation->expects(self::never())->method('call');

        $answer = (new ChatService($pedagogical, $pedagogical, $documentation))->ask('Explique PHP.');

        self::assertSame('Réponse pédagogique.', $answer);
    }

    public function testDocumentationAgentIsSelected(): void
    {
        $pedagogical = $this->createMock(AgentInterface::class);
        $pedagogical->expects(self::never())->method('call');
        $documentation = $this->agentReturning('Réponse documentée.');

        $answer = (new ChatService($pedagogical, $pedagogical, $documentation))->ask(
            'Quelle configuration est documentée ?',
            [],
            ChatService::DOCUMENTATION,
        );

        self::assertSame('Réponse documentée.', $answer);
    }

    public function testUnknownAgentIsRejected(): void
    {
        $agent = $this->createMock(AgentInterface::class);

        $this->expectException(\InvalidArgumentException::class);
        (new ChatService($agent, $agent, $agent))->ask('Question', [], 'unknown');
    }

    private function agentReturning(string $answer, array $expectedOptions = []): AgentInterface
    {
        $agent = $this->createMock(AgentInterface::class);
        $agent->expects(self::once())->method('call')->willReturnCallback(
            function (MessageBag $messages, array $options) use ($answer, $expectedOptions): Execution {
                self::assertInstanceOf(MessageBag::class, $messages);
                self::assertSame($expectedOptions, $options);

                return new Execution(static function () use ($answer): \Generator {
                    yield new ResultUpdate(new TextResult($answer));
                });
            },
        );

        return $agent;
    }
}
