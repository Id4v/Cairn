<?php

namespace App\Entity;

use App\Repository\ProjectNoteRepository;
use App\Text\RichText;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A dated note of a project, written by a member of the team. Any logged-in user can edit or delete
 * it. The audit columns are filled in by App\Doctrine\ProjectAuditListener, which also records the
 * note's lifecycle (not its content) in the project's history.
 */
#[ORM\Entity(repositoryClass: ProjectNoteRepository::class)]
#[ORM\Index(name: 'IDX_PROJECT_NOTE_TIMELINE', fields: ['project', 'createdAt'])]
class ProjectNote
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Écris le contenu de la note.')]
    /** Sanitized HTML (see App\Form\ProjectNoteType), its formatting included in the limit */
    #[Assert\Length(max: 20000, maxMessage: 'La note est trop longue : {{ limit }} caractères au plus, mise en forme comprise.')]
    private ?string $content = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $createdBy = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $updatedBy = null;

    public function __construct(
        /** Deleted with its project (ON DELETE CASCADE) */
        #[ORM\ManyToOne(inversedBy: 'notes')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Project $project,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProject(): Project
    {
        return $this->project;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    /**
     * The text of the note without formatting.
     */
    public function getPlainText(): string
    {
        return RichText::toPlainText((string) $this->content);
    }

    /**
     * Start of the first line, to name the note (action labels, confirmation).
     */
    public function getExcerpt(int $length = 40): string
    {
        $line = trim(explode("\n", $this->getPlainText())[0]);

        return mb_strlen($line) > $length ? rtrim(mb_substr($line, 0, $length)).'…' : $line;
    }

    public function setContent(?string $content): static
    {
        $this->content = $content;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getUpdatedBy(): ?User
    {
        return $this->updatedBy;
    }

    /**
     * Whether the note was edited after it was written.
     */
    public function isEdited(): bool
    {
        return $this->createdAt != $this->updatedAt;
    }

    /**
     * @internal called by App\Doctrine\ProjectAuditListener when the note is first saved
     */
    public function markCreated(\DateTimeImmutable $at, ?User $by): void
    {
        $this->createdAt = $this->updatedAt = $at;
        $this->createdBy = $this->updatedBy = $by;
    }

    /**
     * @internal called by App\Doctrine\ProjectAuditListener on each saved change
     */
    public function markUpdated(\DateTimeImmutable $at, ?User $by): void
    {
        $this->updatedAt = $at;
        $this->updatedBy = $by;
    }
}
