<?php

namespace App\Entity;

use App\Repository\ProjectRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Work done (or hoped for) for a client. Its contacts are chosen among the client's contacts.
 * The audit columns (created/updated at/by) are filled in by App\Doctrine\ProjectAuditListener,
 * which also records the history (ProjectActivity).
 */
#[ORM\Entity(repositoryClass: ProjectRepository::class)]
#[ORM\Index(name: 'IDX_PROJECT_ARCHIVED_AT', fields: ['archivedAt'])]
class Project
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Indique le nom du projet.')]
    #[Assert\Length(max: 255, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $name = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 10000, maxMessage: 'La description ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $description = null;

    #[ORM\Column(length: 20, enumType: ProjectStatus::class)]
    #[Assert\NotNull(message: 'Choisis un statut.')]
    private ProjectStatus $status = ProjectStatus::Discussion;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;

    /**
     * Contacts of the client involved in the project. A row disappears with its contact.
     *
     * @var Collection<int, Contact>
     */
    #[ORM\ManyToMany(targetEntity: Contact::class, inversedBy: 'projects')]
    #[ORM\JoinTable(name: 'project_contact')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
    #[ORM\OrderBy(['lastName' => 'ASC', 'firstName' => 'ASC'])]
    private Collection $contacts;

    /**
     * Free labels, created on the fly (cascade persist). A row disappears with its tag.
     *
     * @var Collection<int, Tag>
     */
    #[ORM\ManyToMany(targetEntity: Tag::class, cascade: ['persist'])]
    #[ORM\JoinTable(name: 'project_tag')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
    #[ORM\OrderBy(['normalizedName' => 'ASC'])]
    private Collection $tags;

    /** One of the project's contacts, in post; SET NULL when the contact is deleted */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Contact $primaryContact = null;

    /**
     * Most recent first. Deleted with the project (ON DELETE CASCADE).
     *
     * @var Collection<int, ProjectNote>
     */
    #[ORM\OneToMany(targetEntity: ProjectNote::class, mappedBy: 'project')]
    #[ORM\OrderBy(['createdAt' => 'DESC', 'id' => 'DESC'])]
    private Collection $notes;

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
        /** Never changes. A client with projects cannot be deleted (no ON DELETE action) */
        #[ORM\ManyToOne(inversedBy: 'projects')]
        #[ORM\JoinColumn(nullable: false)]
        private Client $client,
    ) {
        $this->contacts = new ArrayCollection();
        $this->notes = new ArrayCollection();
        $this->tags = new ArrayCollection();
        $client->getProjects()->add($this);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getClient(): Client
    {
        return $this->client;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getStatus(): ProjectStatus
    {
        return $this->status;
    }

    public function setStatus(ProjectStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function isArchived(): bool
    {
        return $this->archivedAt !== null;
    }

    public function getArchivedAt(): ?\DateTimeImmutable
    {
        return $this->archivedAt;
    }

    public function archive(\DateTimeImmutable $at): static
    {
        $this->archivedAt ??= $at;

        return $this;
    }

    public function restore(): static
    {
        $this->archivedAt = null;

        return $this;
    }

    /**
     * @return Collection<int, Contact>
     */
    public function getContacts(): Collection
    {
        return $this->contacts;
    }

    public function hasContact(Contact $contact): bool
    {
        return $this->contacts->contains($contact);
    }

    /**
     * @throws \InvalidArgumentException for a contact of another client
     */
    public function addContact(Contact $contact): static
    {
        if ($contact->getClient() !== $this->client) {
            throw new \InvalidArgumentException('A project contact must be a contact of the project\'s client.');
        }
        if (!$this->contacts->contains($contact)) {
            $this->contacts->add($contact);
            $contact->getProjects()->add($this);
        }

        return $this;
    }

    /**
     * Removing the primary contact from the project also stops it being the primary contact.
     */
    public function removeContact(Contact $contact): static
    {
        if ($this->isPrimaryContact($contact)) {
            $this->primaryContact = null;
        }
        $this->contacts->removeElement($contact);
        $contact->getProjects()->removeElement($this);

        return $this;
    }

    public function getPrimaryContact(): ?Contact
    {
        return $this->primaryContact;
    }

    public function isPrimaryContact(Contact $contact): bool
    {
        return $this->primaryContact === $contact;
    }

    /**
     * @throws \InvalidArgumentException for a contact not on the project, or one who left the company
     */
    public function setPrimaryContact(?Contact $contact): static
    {
        if ($contact !== null && !$this->contacts->contains($contact)) {
            throw new \InvalidArgumentException('The primary contact must be a contact of this project.');
        }
        if ($contact !== null && $contact->hasLeft()) {
            throw new \InvalidArgumentException('A contact who left the company cannot be the primary contact.');
        }

        $this->primaryContact = $contact;

        return $this;
    }

    /**
     * The primary contact first, then the other people in post, then those who left; by name.
     *
     * @return list<Contact>
     */
    public function getSortedContacts(): array
    {
        $contacts = $this->contacts->getValues();
        usort($contacts, fn (Contact $a, Contact $b): int => [$a->hasLeft(), !$this->isPrimaryContact($a)] <=> [$b->hasLeft(), !$this->isPrimaryContact($b)]);

        return $contacts;
    }

    /**
     * @return Collection<int, Tag>
     */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    /**
     * Tags by name: the order of the collection is only guaranteed once loaded from the database.
     *
     * @return list<Tag>
     */
    public function getSortedTags(): array
    {
        $tags = $this->tags->getValues();
        usort($tags, static fn (Tag $a, Tag $b): int => strcmp($a->getNormalizedName(), $b->getNormalizedName()));

        return $tags;
    }

    public function hasTag(Tag $tag): bool
    {
        return $this->tags->exists(static fn (int $key, Tag $existing): bool => $existing->getNormalizedName() === $tag->getNormalizedName());
    }

    /**
     * Ignores a tag of the same name (whatever the case) already on the project.
     */
    public function addTag(Tag $tag): static
    {
        if (!$this->hasTag($tag)) {
            $this->tags->add($tag);
        }

        return $this;
    }

    public function removeTag(Tag $tag): static
    {
        $this->tags->removeElement($tag);

        return $this;
    }

    /**
     * @return Collection<int, ProjectNote>
     */
    public function getNotes(): Collection
    {
        return $this->notes;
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
     * @internal called by App\Doctrine\ProjectAuditListener when the project is first saved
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
