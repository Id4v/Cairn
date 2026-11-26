<?php

namespace App\Entity;

use App\Repository\ClientActivityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One entry of a client's history. Append-only: entries are never modified, and they are deleted
 * with their client (ON DELETE CASCADE).
 */
#[ORM\Entity(repositoryClass: ClientActivityRepository::class, readOnly: true)]
#[ORM\Index(name: 'IDX_CLIENT_ACTIVITY_TIMELINE', fields: ['client', 'occurredAt'])]
class ClientActivity
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Email of the author at the time of the event: still readable after the account is deleted */
    #[ORM\Column(length: 180, nullable: true)]
    private ?string $actorLabel;

    /**
     * @param array<string, mixed> $details see ClientActivityType for the shape of each type
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Client $client,

        #[ORM\Column(length: 30, enumType: ClientActivityType::class)]
        private ClientActivityType $type,

        #[ORM\Column]
        private \DateTimeImmutable $occurredAt,

        /** Null for changes made outside a logged-in session (console command) or by a deleted account */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?User $actor = null,

        #[ORM\Column(type: Types::JSON)]
        private array $details = [],
    ) {
        $this->actorLabel = $actor?->getEmail();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getClient(): Client
    {
        return $this->client;
    }

    public function getType(): ClientActivityType
    {
        return $this->type;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getActor(): ?User
    {
        return $this->actor;
    }

    public function getActorLabel(): ?string
    {
        return $this->actorLabel;
    }

    /**
     * @return array<string, mixed>
     */
    public function getDetails(): array
    {
        return $this->details;
    }
}
