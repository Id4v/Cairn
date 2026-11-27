<?php

namespace App\Entity;

use App\Repository\ContactRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A person working (or who worked) at a client. Changes are recorded in the client's history by
 * App\Doctrine\ClientAuditListener.
 */
#[ORM\Entity(repositoryClass: ContactRepository::class)]
class Contact
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100, nullable: true)]
    #[Assert\Length(max: 100, maxMessage: 'Le prénom ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $firstName = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'Indique le nom du contact.')]
    #[Assert\Length(max: 100, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $lastName = null;

    #[ORM\Column(length: 150, nullable: true)]
    #[Assert\Length(max: 150, maxMessage: 'La fonction ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $jobTitle = null;

    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email(message: 'Cette adresse email n’est pas valide. Vérifie-la.')]
    #[Assert\Length(max: 180)]
    private ?string $email = null;

    #[ORM\Column(length: 20, enumType: ContactStatus::class)]
    #[Assert\NotNull(message: 'Choisis un statut.')]
    private ContactStatus $status = ContactStatus::Active;

    /**
     * @var Collection<int, ContactPhone>
     */
    #[ORM\OneToMany(targetEntity: ContactPhone::class, mappedBy: 'contact', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'ASC'])]
    #[Assert\Valid]
    private Collection $phones;

    /**
     * Projects of the client this contact is involved in.
     *
     * @var Collection<int, Project>
     */
    #[ORM\ManyToMany(targetEntity: Project::class, mappedBy: 'contacts')]
    private Collection $projects;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'contacts')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Client $client,
    ) {
        $this->phones = new ArrayCollection();
        $this->projects = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getClient(): Client
    {
        return $this->client;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    /**
     * "Prénom Nom", or the last name alone when the first name is unknown.
     */
    public function getFullName(): string
    {
        return trim(($this->firstName ?? '').' '.($this->lastName ?? ''));
    }

    public function getJobTitle(): ?string
    {
        return $this->jobTitle;
    }

    public function setJobTitle(?string $jobTitle): static
    {
        $this->jobTitle = $jobTitle;

        return $this;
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

    public function getStatus(): ContactStatus
    {
        return $this->status;
    }

    /**
     * A contact who leaves the company stops being the primary contact of their client and of
     * their projects (they stay on the projects, for the record).
     */
    public function setStatus(ContactStatus $status): static
    {
        $this->status = $status;
        if ($status === ContactStatus::Left) {
            if ($this->client->isPrimaryContact($this)) {
                $this->client->setPrimaryContact(null);
            }
            foreach ($this->projects as $project) {
                if ($project->isPrimaryContact($this)) {
                    $project->setPrimaryContact(null);
                }
            }
        }

        return $this;
    }

    public function hasLeft(): bool
    {
        return $this->status === ContactStatus::Left;
    }

    /**
     * @return Collection<int, Project>
     */
    public function getProjects(): Collection
    {
        return $this->projects;
    }

    /**
     * @return Collection<int, ContactPhone>
     */
    public function getPhones(): Collection
    {
        return $this->phones;
    }

    public function addPhone(ContactPhone $phone): static
    {
        if (!$this->phones->contains($phone)) {
            $this->phones->add($phone);
            $phone->setContact($this);
        }

        return $this;
    }

    public function removePhone(ContactPhone $phone): static
    {
        // orphanRemoval deletes the number
        $this->phones->removeElement($phone);

        return $this;
    }
}
