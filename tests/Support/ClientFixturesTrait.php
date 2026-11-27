<?php

namespace App\Tests\Support;

use App\Entity\Client;
use App\Entity\ClientActivity;
use App\Entity\ClientStatus;
use App\Entity\Project;
use App\Entity\Tag;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Helpers to reset and create clients in functional tests (requires a booted kernel).
 */
trait ClientFixturesTrait
{
    protected static function removeAllClients(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        // DQL bulk delete: the history goes with its client or project (ON DELETE CASCADE). Projects
        // first: a client with projects cannot be deleted.
        $em->createQuery('DELETE FROM '.Project::class)->execute();
        $em->createQuery('DELETE FROM '.Client::class)->execute();
        $em->createQuery('DELETE FROM '.Tag::class)->execute();
        $em->clear();
    }

    protected static function persistClient(string $name, ClientStatus $status = ClientStatus::Prospect, bool $archived = false): Client
    {
        $client = (new Client())->setName($name)->setStatus($status);
        if ($archived) {
            $client->archive(new \DateTimeImmutable());
        }

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($client);
        $em->flush();

        return $client;
    }

    protected static function reloadClient(Client $client): ?Client
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Client::class)->find($client->getId());
    }

    /**
     * @return list<ClientActivity> oldest first
     */
    protected static function activitiesOf(Client $client): array
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);

        return $em->getRepository(ClientActivity::class)->findBy(['client' => $client->getId()], ['id' => 'ASC']);
    }
}
