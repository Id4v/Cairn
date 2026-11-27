<?php

namespace App\Tests\Support;

use App\Entity\Client;
use App\Entity\Contact;
use App\Entity\Project;
use App\Entity\ProjectActivity;
use App\Entity\ProjectStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Helpers to create projects in functional tests (requires a booted kernel). Projects are removed
 * by ClientFixturesTrait::removeAllClients().
 */
trait ProjectFixturesTrait
{
    protected static function persistProject(Client $client, string $name, ProjectStatus $status = ProjectStatus::Discussion, bool $archived = false): Project
    {
        $project = (new Project($client))->setName($name)->setStatus($status);
        if ($archived) {
            $project->archive(new \DateTimeImmutable());
        }

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($project);
        $em->flush();

        return $project;
    }

    protected static function persistContact(Client $client, string $lastName, ?string $firstName = null): Contact
    {
        $contact = (new Contact($client))->setLastName($lastName)->setFirstName($firstName);
        // Contact does not add itself to the client: keep the managed client in sync for later requests
        $client->getContacts()->add($contact);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($contact);
        $em->flush();

        return $contact;
    }

    protected static function reloadProject(Project $project): ?Project
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Project::class)->find($project->getId());
    }

    /**
     * @return list<ProjectActivity> oldest first
     */
    protected static function projectActivitiesOf(Project $project): array
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);

        return $em->getRepository(ProjectActivity::class)->findBy(['project' => $project->getId()], ['id' => 'ASC']);
    }
}
