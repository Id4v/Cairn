<?php

namespace App\Entity;

use App\Repository\TagRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * A free label put on projects ("Site vitrine", "Maintenance"...). Tags are created on the fly from
 * the project form; two tags never share the same name, whatever the case or the spacing (see
 * normalize()).
 */
#[ORM\Entity(repositoryClass: TagRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_TAG_NORMALIZED_NAME', fields: ['normalizedName'])]
class Tag
{
    public const int MAX_LENGTH = 50;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: self::MAX_LENGTH)]
    private string $name;

    /** Lowercase name with collapsed spaces: the key that makes "Site  web" and "site web" one tag */
    #[ORM\Column(length: self::MAX_LENGTH)]
    private string $normalizedName;

    /**
     * @throws \InvalidArgumentException for an empty or too long name
     */
    public function __construct(string $name)
    {
        $name = self::clean($name);
        if ($name === '' || mb_strlen($name) > self::MAX_LENGTH) {
            throw new \InvalidArgumentException(\sprintf('A tag name has 1 to %d characters.', self::MAX_LENGTH));
        }

        $this->name = $name;
        $this->normalizedName = self::normalize($name);
    }

    /**
     * Trims the name and collapses inner whitespace to single spaces.
     */
    public static function clean(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    public static function normalize(string $name): string
    {
        return mb_strtolower(self::clean($name));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getNormalizedName(): string
    {
        return $this->normalizedName;
    }
}
