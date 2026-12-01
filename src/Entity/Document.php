<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DocumentRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use App\Entity\DocumentChunk;

#[ORM\Entity(repositoryClass: DocumentRepository::class)]
#[ORM\Table(name: 'pdf_document')]
#[ORM\Index(name: 'idx_pdf_document_session_created', columns: ['session_id', 'created_at'])]
class Document
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    /** @var Collection<int, DocumentChunk> */
    #[ORM\OneToMany(mappedBy: 'document', targetEntity: DocumentChunk::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $chunks;

    /** @var Collection<int, Conversation> */
    #[ORM\ManyToMany(targetEntity: Conversation::class, mappedBy: 'documents')]
    private Collection $conversations;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\Column(name: 'session_id', length: 64)]
    private string $sessionId;

    #[ORM\Column(name: 'original_name', length: 255)]
    private string $originalName;

    #[ORM\Column(name: 'stored_filename', length: 80, unique: true)]
    private string $storedFilename;

    #[ORM\Column(name: 'mime_type', length: 100)]
    private string $mimeType;

    #[ORM\Column(name: 'file_size', type: 'bigint')]
    private int $fileSize;

    #[ORM\Column(length: 20)]
    private string $status = self::STATUS_PENDING;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    #[ORM\Column(name: 'page_count', nullable: true)]
    private ?int $pageCount = null;

    #[ORM\Column(name: 'extracted_text', type: 'text', nullable: true)]
    private ?string $extractedText = null;

    /** @var list<array{pageNumber: int, text: string}>|null */
    #[ORM\Column(name: 'extracted_pages', type: 'json', nullable: true)]
    private ?array $extractedPages = null;

    #[ORM\Column(name: 'processing_error', type: 'text', nullable: true)]
    private ?string $processingError = null;

    public function __construct(string $sessionId, string $originalName, string $storedFilename, string $mimeType, int $fileSize)
    {
        $this->sessionId = $sessionId;
        $this->originalName = $originalName;
        $this->storedFilename = $storedFilename;
        $this->mimeType = $mimeType;
        $this->fileSize = $fileSize;
        $this->chunks = new ArrayCollection();
        $this->conversations = new ArrayCollection();
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getSessionId(): string { return $this->sessionId; }
    public function getOriginalName(): string { return $this->originalName; }
    public function getStoredFilename(): string { return $this->storedFilename; }
    public function getMimeType(): string { return $this->mimeType; }
    public function getFileSize(): int { return $this->fileSize; }
    public function getStatus(): string { return $this->status; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }
    public function getPageCount(): ?int { return $this->pageCount; }
    public function getExtractedText(): ?string { return $this->extractedText; }
    /** @return list<array{pageNumber: int, text: string}>|null */
    public function getExtractedPages(): ?array { return $this->extractedPages; }
    public function getProcessingError(): ?string { return $this->processingError; }

    /** @return Collection<int, DocumentChunk> */
    public function getChunks(): Collection { return $this->chunks; }

    /** @return Collection<int, Conversation> */
    public function getConversations(): Collection { return $this->conversations; }

    public function setStatus(string $status): void
    {
        if (!in_array($status, [self::STATUS_PENDING, self::STATUS_PROCESSING, self::STATUS_COMPLETED, self::STATUS_FAILED], true)) {
            throw new \InvalidArgumentException('Unsupported PDF processing status.');
        }

        $this->status = $status;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /** @param list<array{pageNumber: int, text: string}> $pages */
    public function completeExtraction(int $pageCount, array $pages, string $text): void
    {
        $this->pageCount = $pageCount;
        $this->extractedPages = $pages;
        $this->extractedText = $text;
        $this->processingError = null;
        $this->setStatus(self::STATUS_COMPLETED);
    }

    public function failExtraction(string $message, ?int $pageCount = null): void
    {
        $this->pageCount = $pageCount;
        $this->extractedPages = null;
        $this->extractedText = null;
        $this->processingError = $message;
        $this->setStatus(self::STATUS_FAILED);
    }

    public function addChunk(DocumentChunk $chunk): void
    {
        if (!$this->chunks->contains($chunk)) {
            $this->chunks->add($chunk);
            $chunk->setDocument($this);
        }
    }
}
