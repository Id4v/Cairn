<?php

namespace App\Project;

use App\Entity\Client;
use App\Entity\Project;
use App\Entity\ProjectStatus;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Data of the quick creation dialog (NewProjectType). A Project cannot exist without its client,
 * so the form fills this object first and the project is built once it is valid.
 */
final class NewProject
{
    #[Assert\NotBlank(message: 'Indique le nom du projet.')]
    #[Assert\Length(max: 255, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.')]
    public ?string $name = null;

    #[Assert\NotNull(message: 'Choisis le client du projet.')]
    public ?Client $client = null;

    #[Assert\NotNull(message: 'Choisis un statut.')]
    public ?ProjectStatus $status = ProjectStatus::Discussion;

    public function __construct(?Client $client = null)
    {
        $this->client = $client;
    }

    /**
     * @throws \LogicException when called before validation
     */
    public function toProject(): Project
    {
        if ($this->client === null || $this->status === null) {
            throw new \LogicException('Validate the new project before building it.');
        }

        return (new Project($this->client))->setName($this->name)->setStatus($this->status);
    }
}
