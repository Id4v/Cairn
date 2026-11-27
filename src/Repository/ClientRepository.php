<?php

namespace App\Repository;

use App\Client\ClientFilter;
use App\Entity\Client;
use App\Entity\Project;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Client>
 */
class ClientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Client::class);
    }

    /**
     * Clients matching the list filters, by name. Archived clients are only included on demand.
     *
     * @return list<Client>
     */
    public function findByFilter(ClientFilter $filter): array
    {
        $qb = $this->createQueryBuilder('c')
            // The list shows the primary contact: one query instead of one per row
            ->leftJoin('c.primaryContact', 'pc')
            ->addSelect('pc')
            ->orderBy('LOWER(c.name)', 'ASC')
            ->addOrderBy('c.id', 'ASC');

        if ($filter->search() !== null) {
            $qb->andWhere('LOWER(c.name) LIKE :search')
                ->setParameter('search', '%'.addcslashes(mb_strtolower($filter->search()), '%_\\').'%');
        }

        if ($filter->status !== null) {
            $qb->andWhere('c.status = :status')->setParameter('status', $filter->status);
        }

        if (!$filter->archived) {
            $qb->andWhere('c.archivedAt IS NULL');
        }

        /* @var list<Client> */
        return $qb->getQuery()->getResult();
    }

    /**
     * Clients that have at least one project, by name (client filter of the project list).
     *
     * @return list<Client>
     */
    public function findWithProjects(): array
    {
        /* @var list<Client> */
        return $this->createQueryBuilder('c')
            ->andWhere('EXISTS (SELECT 1 FROM '.Project::class.' p WHERE p.client = c)')
            ->orderBy('LOWER(c.name)', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
