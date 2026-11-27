<?php

namespace App\Repository;

use App\Entity\Tag;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Tag>
 */
class TagRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Tag::class);
    }

    /**
     * Every tag, by name (choices of the tag field).
     *
     * @return list<Tag>
     */
    public function findAllByName(): array
    {
        return $this->findBy([], ['normalizedName' => 'ASC']);
    }

    /**
     * Tags used by at least one project, by name (tag filter of the project list).
     *
     * @return list<Tag>
     */
    public function findUsed(): array
    {
        /* @var list<Tag> */
        return $this->createQueryBuilder('t')
            ->andWhere('EXISTS (SELECT 1 FROM App\Entity\Project p JOIN p.tags pt WHERE pt = t)')
            ->orderBy('t.normalizedName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * The existing tags among these names, by normalized name.
     *
     * @param list<string> $names
     *
     * @return array<string, Tag>
     */
    public function findByNames(array $names): array
    {
        $normalized = array_values(array_unique(array_map(Tag::normalize(...), $names)));
        if ($normalized === []) {
            return [];
        }

        $tags = [];
        foreach ($this->findBy(['normalizedName' => $normalized]) as $tag) {
            $tags[$tag->getNormalizedName()] = $tag;
        }

        return $tags;
    }
}
