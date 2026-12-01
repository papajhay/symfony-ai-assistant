<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Document;
use App\Entity\Conversation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class DocumentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Document::class);
    }

    /** @return list<Document> */
    public function findForSession(string $sessionId): array
    {
        return $this->createQueryBuilder('document')
            ->andWhere('document.sessionId = :sessionId')
            ->setParameter('sessionId', $sessionId)
            ->orderBy('document.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<Document> */
    public function findForConversationAndSession(Conversation $conversation, string $sessionId): array
    {
        return $this->createQueryBuilder('document')
            ->innerJoin('document.conversations', 'conversation')
            ->andWhere('conversation.id = :conversationId')
            ->andWhere('document.sessionId = :sessionId')
            ->setParameter('conversationId', $conversation->getId())
            ->setParameter('sessionId', $sessionId)
            ->orderBy('document.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
