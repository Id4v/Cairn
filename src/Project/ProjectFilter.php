<?php

namespace App\Project;

use App\Entity\ProjectStatus;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Filters of the project list, bound from the query string (`?q=…&status=in_progress&client=3&tag=7&archived=1`).
 * An unknown status is ignored rather than rejected (see ProjectController::index()).
 */
final readonly class ProjectFilter
{
    public function __construct(
        #[Assert\Length(max: 255)]
        public ?string $q = null,
        public ?ProjectStatus $status = null,
        #[Assert\Positive]
        public ?int $client = null,
        #[Assert\Positive]
        public ?int $tag = null,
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
        return $this->search() !== null || $this->status !== null || $this->client !== null || $this->tag !== null || $this->archived;
    }
}
