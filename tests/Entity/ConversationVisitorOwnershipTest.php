<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Conversation;
use App\Entity\Document;
use PHPUnit\Framework\TestCase;

final class ConversationVisitorOwnershipTest extends TestCase
{
    public function testConversationCanBeClaimedOnceAndRejectsAnotherVisitor(): void
    {
        $conversation = new Conversation();
        $firstVisitor = str_repeat('a', 64);
        $secondVisitor = str_repeat('b', 64);

        self::assertTrue($conversation->claimForVisitor($firstVisitor));
        self::assertSame($firstVisitor, $conversation->getVisitorSessionId());
        self::assertTrue($conversation->claimForVisitor($firstVisitor));
        self::assertFalse($conversation->claimForVisitor($secondVisitor));
        self::assertSame($firstVisitor, $conversation->getVisitorSessionId());
    }

    public function testPdfAttachmentIsLinkedToConversationOnBothEntitySides(): void
    {
        $conversation = new Conversation();
        $document = new Document(str_repeat('a', 64), 'notes.pdf', bin2hex(random_bytes(32)).'.pdf', 'application/pdf', 100);

        $conversation->addDocument($document);

        self::assertTrue($conversation->getDocuments()->contains($document));
        self::assertTrue($document->getConversations()->contains($conversation));
    }
}
