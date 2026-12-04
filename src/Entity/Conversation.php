<?php

namespace App\Entity;

use App\Repository\ConversationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ConversationRepository::class)]
#[ORM\Table(name: 'chat_conversation')]
#[ORM\Index(
    name: 'idx_chat_conversation_updated_at',
    columns: ['updated_at']
)]
class Conversation
{
    public const AGENT_PEDAGOGICAL = 'pedagogical';
    public const AGENT_DOCUMENTATION = 'documentation';
    /** @var Collection<int, Message> */
    #[ORM\OneToMany(mappedBy: 'conversation', targetEntity: Message::class,  cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $messages;

    /** @var Collection<int, Document> */
    #[ORM\ManyToMany(targetEntity: Document::class, inversedBy: 'conversations')]
    #[ORM\JoinTable(name: 'chat_conversation_document')]
    #[ORM\JoinColumn(name: 'conversation_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'document_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Collection $documents;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $title;

    #[ORM\Column(name: 'visitor_session_id', length: 64, nullable: true)]
    private ?string $visitorSessionId = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'agent_type', length: 20, options: ['default' => self::AGENT_PEDAGOGICAL])]
    private string $agentType = self::AGENT_PEDAGOGICAL;

    public function __construct(?string $title = null)
    {
        $this->messages = new ArrayCollection();
        $this->documents = new ArrayCollection();
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
        $this->title = $title ?? 'Nouvelle conversation';
    }

    public function getId(): ?string { return $this->id; }
    public function getTitle(): string { return $this->title; }
    public function getVisitorSessionId(): ?string { return $this->visitorSessionId; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
    public function getAgentType(): string { return $this->agentType; }
    public function setAgentType(string $agentType): void
    {
        if (!in_array($agentType, [self::AGENT_PEDAGOGICAL, self::AGENT_DOCUMENTATION], true)) {
            throw new \InvalidArgumentException('Unknown conversation agent type.');
        }
        $this->agentType = $agentType;
    }
    /** @return Collection<int, Message> */
    public function getMessages(): Collection { return $this->messages; }
    /** @return Collection<int, Document> */
    public function getDocuments(): Collection { return $this->documents; }

    public function addDocument(Document $document): void
    {
        if (!$this->documents->contains($document)) {
            $this->documents->add($document);
            $document->getConversations()->add($this);
        }
    }

    public function removeDocument(Document $document): void
    {
        if ($this->documents->removeElement($document)) {
            $document->getConversations()->removeElement($this);
        }
    }

    public function claimForVisitor(string $sessionId): bool
    {
        if (null !== $this->visitorSessionId && !hash_equals($this->visitorSessionId, $sessionId)) {
            return false;
        }

        $this->visitorSessionId = $sessionId;

        return true;
    }

    public function setTitleFromFirstMessage(string $content): void
    {
        $normalized = preg_replace('/\s+/u', ' ', trim($content)) ?? trim($content);
        preg_match_all('/./us', $normalized, $characters);
        $this->title = implode('', array_slice($characters[0], 0, 252)).(count($characters[0]) > 252 ? '…' : '');
    }

    public function touch(): void { $this->updatedAt = new \DateTimeImmutable(); }

    public function addMessage(Message $message): void
    {
        if (!$this->messages->contains($message)) {
            $this->messages->add($message);
            $message->setConversation($this);
        }
        $this->touch();
    }
}
