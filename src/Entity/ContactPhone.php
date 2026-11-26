<?php

namespace App\Entity;

use App\Validator\PhoneNumber;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * One phone number of a contact. Owned by its contact: created, changed and removed through it.
 */
#[ORM\Entity]
class ContactPhone
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'phones')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Contact $contact = null;

    #[ORM\Column(length: 20, enumType: PhoneType::class)]
    #[Assert\NotNull(message: 'Choisis un type de numéro.')]
    private PhoneType $type = PhoneType::Mobile;

    #[ORM\Column(length: 30)]
    #[Assert\NotBlank(message: 'Indique le numéro.')]
    #[PhoneNumber]
    private ?string $number = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getContact(): ?Contact
    {
        return $this->contact;
    }

    public function setContact(?Contact $contact): static
    {
        $this->contact = $contact;

        return $this;
    }

    public function getType(): PhoneType
    {
        return $this->type;
    }

    public function setType(PhoneType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getNumber(): ?string
    {
        return $this->number;
    }

    public function setNumber(?string $number): static
    {
        $this->number = $number;

        return $this;
    }
}
