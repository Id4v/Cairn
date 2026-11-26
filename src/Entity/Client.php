<?php

namespace App\Entity;

use App\Repository\ClientRepository;
use App\Validator\PhoneNumber;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A company the team works with, or hopes to. The audit columns (created/updated at/by) are filled in
 * by App\Doctrine\ClientAuditListener, which also records the history (ClientActivity).
 */
#[ORM\Entity(repositoryClass: ClientRepository::class)]
#[ORM\Index(name: 'IDX_CLIENT_ARCHIVED_AT', fields: ['archivedAt'])]
class Client
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Indique le nom du client.')]
    #[Assert\Length(max: 255, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $name = null;

    #[ORM\Column(length: 20, enumType: ClientStatus::class)]
    #[Assert\NotNull(message: 'Choisis un statut.')]
    private ClientStatus $status = ClientStatus::Prospect;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;

    #[ORM\Embedded(class: Address::class)]
    #[Assert\Valid]
    private Address $address;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email(message: 'Cette adresse email n’est pas valide. Vérifie-la.')]
    #[Assert\Length(max: 180)]
    private ?string $email = null;

    #[ORM\Column(length: 30, nullable: true)]
    #[PhoneNumber]
    private ?string $phone = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Url(message: 'Cette adresse web n’est pas valide. Vérifie-la.', requireTld: true)]
    #[Assert\Length(max: 255)]
    private ?string $website = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: 10000, maxMessage: 'Les notes ne doivent pas dépasser {{ limit }} caractères.')]
    private ?string $notes = null;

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

    /**
     * Contacts in post first, then by name. Deleted with the client (ON DELETE CASCADE).
     *
     * @var Collection<int, Contact>
     */
    #[ORM\OneToMany(targetEntity: Contact::class, mappedBy: 'client')]
    #[ORM\OrderBy(['status' => 'ASC', 'lastName' => 'ASC', 'firstName' => 'ASC'])]
    private Collection $contacts;

    public function __construct()
    {
        $this->address = new Address();
        $this->contacts = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getStatus(): ClientStatus
    {
        return $this->status;
    }

    public function setStatus(ClientStatus $status): static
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

    public function getAddress(): Address
    {
        return $this->address;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): static
    {
        $this->phone = $phone;

        return $this;
    }

    public function getWebsite(): ?string
    {
        return $this->website;
    }

    public function setWebsite(?string $website): static
    {
        $this->website = $website;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;

        return $this;
    }

    /**
     * @return Collection<int, Contact>
     */
    public function getContacts(): Collection
    {
        return $this->contacts;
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
     * @internal called by App\Doctrine\ClientAuditListener when the client is first saved
     */
    public function markCreated(\DateTimeImmutable $at, ?User $by): void
    {
        $this->createdAt = $this->updatedAt = $at;
        $this->createdBy = $this->updatedBy = $by;
    }

    /**
     * @internal called by App\Doctrine\ClientAuditListener on each saved change
     */
    public function markUpdated(\DateTimeImmutable $at, ?User $by): void
    {
        $this->updatedAt = $at;
        $this->updatedBy = $by;
    }
}
