<?php

declare(strict_types=1);

namespace App\Entity;

use App\Doctrine\Type\VectorType;
use App\Repository\DocumentChunkRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DocumentChunkRepository::class)]
#[ORM\Table(name: 'pdf_document_chunk')]
#[ORM\UniqueConstraint(name: 'uniq_pdf_chunk_document_index', columns: ['document_id', 'chunk_index'])]
#[ORM\Index(name: 'idx_pdf_chunk_document_page', columns: ['document_id', 'page_number'])]
class DocumentChunk
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Document::class, inversedBy: 'chunks')]
    #[ORM\JoinColumn(name: 'document_id', nullable: false, onDelete: 'CASCADE')]
    private Document $document;

    #[ORM\Column(type: 'text')]
    private string $content;

    #[ORM\Column(name: 'page_number', nullable: true)]
    private ?int $pageNumber;

    #[ORM\Column(name: 'chunk_index')]
    private int $chunkIndex;

    /** @var list<float> */
    #[ORM\Column(type: VectorType::NAME, options: ['dimensions' => VectorType::DIMENSIONS])]
    private array $embedding;

    /** @param list<float> $embedding */
    public function __construct(string $content, ?int $pageNumber, int $chunkIndex, array $embedding)
    {
        $this->content = $content;
        $this->pageNumber = $pageNumber;
        $this->chunkIndex = $chunkIndex;
        $this->embedding = $embedding;
    }

    public function getId(): ?int { return $this->id; }
    public function getDocument(): Document { return $this->document; }
    public function setDocument(Document $document): void { $this->document = $document; }
    public function getContent(): string { return $this->content; }
    public function getPageNumber(): ?int { return $this->pageNumber; }
    public function getChunkIndex(): int { return $this->chunkIndex; }
    /** @return list<float> */
    public function getEmbedding(): array { return $this->embedding; }
}
