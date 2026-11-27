<?php

namespace App\Repository;

use App\Entity\Project;
use App\Entity\ProjectActivity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProjectActivity>
 */
class ProjectActivityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProjectActivity::class);
    }

    /**
     * History of a project, most recent first.
     *
     * @return list<ProjectActivity>
     */
    public function findTimeline(Project $project): array
    {
        return $this->findBy(['project' => $project], ['occurredAt' => 'DESC', 'id' => 'DESC']);
    }
}
