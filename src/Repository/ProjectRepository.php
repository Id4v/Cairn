<?php

namespace App\Repository;

use App\Entity\Client;
use App\Entity\Project;
use App\Project\ProjectFilter;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Project>
 */
class ProjectRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Project::class);
    }

    /**
     * Projects matching the list filters, by name. The search looks at project and tag names.
     * Archived projects are only included on demand.
     *
     * @return list<Project>
     */
    public function findByFilter(ProjectFilter $filter): array
    {
        $qb = $this->createQueryBuilder('p')
            // The list shows the client and the primary contact: one query instead of one per row
            ->join('p.client', 'c')
            ->addSelect('c')
            ->leftJoin('p.primaryContact', 'pc')
            ->addSelect('pc')
            ->leftJoin('p.tags', 't')
            ->addSelect('t')
            ->orderBy('LOWER(p.name)', 'ASC')
            ->addOrderBy('p.id', 'ASC');

        if ($filter->search() !== null) {
            // The name of the project, or the name of one of its tags
            $qb->andWhere('LOWER(p.name) LIKE :search OR EXISTS (SELECT 1 FROM App\Entity\Project sp JOIN sp.tags st WHERE sp = p AND st.normalizedName LIKE :search)')
                ->setParameter('search', '%'.addcslashes(mb_strtolower($filter->search()), '%_\\').'%');
        }

        if ($filter->status !== null) {
            $qb->andWhere('p.status = :status')->setParameter('status', $filter->status);
        }

        if ($filter->tag !== null) {
            // Not on the joined tags: they must all stay loaded for display
            $qb->andWhere('EXISTS (SELECT 1 FROM App\Entity\Project tp JOIN tp.tags tt WHERE tp = p AND tt.id = :tag)')
                ->setParameter('tag', $filter->tag);
        }

        if ($filter->client !== null) {
            $qb->andWhere('c.id = :client')->setParameter('client', $filter->client);
        }

        if (!$filter->archived) {
            $qb->andWhere('p.archivedAt IS NULL');
        }

        /* @var list<Project> */
        return $qb->getQuery()->getResult();
    }

    /**
     * Projects of a client for its page: current ones first, then archived ones; by name.
     *
     * @return list<Project>
     */
    public function findByClient(Client $client): array
    {
        /* @var list<Project> */
        return $this->createQueryBuilder('p')
            ->andWhere('p.client = :client')
            ->setParameter('client', $client)
            ->addSelect('CASE WHEN p.archivedAt IS NULL THEN 0 ELSE 1 END AS HIDDEN archivedLast')
            ->orderBy('archivedLast', 'ASC')
            ->addOrderBy('LOWER(p.name)', 'ASC')
            ->addOrderBy('p.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
