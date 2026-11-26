<?php

namespace App\Repository;

use App\Entity\Client;
use App\Entity\ClientActivity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ClientActivity>
 */
class ClientActivityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ClientActivity::class);
    }

    /**
     * History of a client, most recent first.
     *
     * @return list<ClientActivity>
     */
    public function findTimeline(Client $client): array
    {
        return $this->findBy(['client' => $client], ['occurredAt' => 'DESC', 'id' => 'DESC']);
    }
}
