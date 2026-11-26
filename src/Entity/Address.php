<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Postal address, embedded in its owner's table (columns `address_*`).
 */
#[ORM\Embeddable]
class Address
{
    public const string DEFAULT_COUNTRY = 'FR';

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $line1 = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $line2 = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $postalCode = null;

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $city = null;

    /** ISO 3166-1 alpha-2 code */
    #[ORM\Column(length: 2, nullable: true)]
    #[Assert\Country]
    private ?string $country = self::DEFAULT_COUNTRY;

    public function getLine1(): ?string
    {
        return $this->line1;
    }

    public function setLine1(?string $line1): static
    {
        $this->line1 = $line1;

        return $this;
    }

    public function getLine2(): ?string
    {
        return $this->line2;
    }

    public function setLine2(?string $line2): static
    {
        $this->line2 = $line2;

        return $this;
    }

    public function getPostalCode(): ?string
    {
        return $this->postalCode;
    }

    public function setPostalCode(?string $postalCode): static
    {
        $this->postalCode = $postalCode;

        return $this;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(?string $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function setCountry(?string $country): static
    {
        $this->country = $country;

        return $this;
    }

    /**
     * True when no part of the address is filled in (the country alone does not count).
     */
    public function isEmpty(): bool
    {
        return $this->line1 === null && $this->line2 === null && $this->postalCode === null && $this->city === null;
    }
}
