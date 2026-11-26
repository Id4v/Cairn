<?php

namespace App\Client;

use App\Entity\ClientStatus;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Filters of the client list, bound from the query string (`?q=…&status=prospect&archived=1`).
 * An unknown status is ignored rather than rejected (see ClientController::index()).
 */
final readonly class ClientFilter
{
    public function __construct(
        #[Assert\Length(max: 255)]
        public ?string $q = null,
        public ?ClientStatus $status = null,
        public bool $archived = false,
    ) {
    }

    public function search(): ?string
    {
        $q = trim((string) $this->q);

        return $q === '' ? null : $q;
    }

    public function isActive(): bool
    {
        return $this->search() !== null || $this->status !== null || $this->archived;
    }
}
