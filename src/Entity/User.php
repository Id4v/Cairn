<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[ORM\UniqueConstraint(name: 'UNIQ_IDENTIFIER_EMAIL', fields: ['email'])]
#[UniqueEntity(fields: ['email'], message: 'Un utilisateur utilise déjà cet email.')]
class User implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    public const string ROLE_ADMIN = 'ROLE_ADMIN';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank(message: 'Indique une adresse email.')]
    #[Assert\Email(message: 'Cette adresse email n’est pas valide. Vérifie-la.')]
    #[Assert\Length(max: 180)]
    private ?string $email = null;

    /**
     * @var list<string> The user roles
     */
    #[ORM\Column]
    private array $roles = [];

    /**
     * @var string|null The hashed password; null while the invitation is pending
     */
    #[ORM\Column(nullable: true)]
    private ?string $password = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $enabled = true;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** SHA-256 of the invitation token: the token itself is only ever sent by email */
    #[ORM\Column(length: 64, unique: true, nullable: true)]
    private ?string $invitationTokenHash = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $invitationExpiresAt = null;

    public function __construct(?\DateTimeImmutable $createdAt = null)
    {
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     */
    public function getUserIdentifier(): string
    {
        if ($this->email === null || $this->email === '') {
            throw new \LogicException('User email must be set before it can be used as identifier.');
        }

        return $this->email;
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every user at least has ROLE_USER
        $roles[] = 'ROLE_USER';

        return array_values(array_unique($roles));
    }

    public function isAdmin(): bool
    {
        return \in_array(self::ROLE_ADMIN, $this->roles, true);
    }

    public function setAdmin(bool $admin): static
    {
        $roles = array_values(array_diff($this->roles, [self::ROLE_ADMIN]));
        if ($admin) {
            $roles[] = self::ROLE_ADMIN;
        }
        $this->roles = $roles;

        return $this;
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * @see PasswordAuthenticatedUserInterface
     */
    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): static
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getInvitationExpiresAt(): ?\DateTimeImmutable
    {
        return $this->invitationExpiresAt;
    }

    /**
     * True until the invited user has chosen a password.
     */
    public function isInvitationPending(): bool
    {
        return $this->password === null;
    }

    /**
     * Starts (or restarts) an invitation: any previous token stops working.
     */
    public function startInvitation(string $tokenHash, \DateTimeImmutable $expiresAt): static
    {
        $this->invitationTokenHash = $tokenHash;
        $this->invitationExpiresAt = $expiresAt;

        return $this;
    }

    public function isInvitationValid(\DateTimeImmutable $now): bool
    {
        return $this->isInvitationPending()
            && $this->invitationTokenHash !== null
            && $this->invitationExpiresAt !== null
            && $now < $this->invitationExpiresAt;
    }

    /**
     * Sets the password chosen by the invited user and makes the invitation token unusable.
     */
    public function completeInvitation(string $hashedPassword): static
    {
        $this->password = $hashedPassword;
        $this->invitationTokenHash = null;
        $this->invitationExpiresAt = null;

        return $this;
    }

    public function getStatus(\DateTimeImmutable $now): UserStatus
    {
        return match (true) {
            !$this->enabled => UserStatus::Disabled,
            !$this->isInvitationPending() => UserStatus::Active,
            $this->isInvitationValid($now) => UserStatus::Invited,
            default => UserStatus::InvitationExpired,
        };
    }

    /**
     * Compares the user stored in the session ($this) with the one reloaded from the database:
     * a disabled account, a role change or a new password logs the user out on the next request.
     */
    public function isEqualTo(UserInterface $user): bool
    {
        if (!$user instanceof self || $user->email !== $this->email || $user->enabled !== $this->enabled) {
            return false;
        }

        $sessionRoles = $this->getRoles();
        $currentRoles = $user->getRoles();
        sort($sessionRoles);
        sort($currentRoles);
        if ($sessionRoles !== $currentRoles) {
            return false;
        }

        // The session copy only holds a CRC32C of the hash (see __serialize())
        if ($this->password === null || $user->password === null) {
            return $this->password === $user->password;
        }

        return $this->password === $user->password || $this->password === hash('crc32c', $user->password);
    }

    /**
     * Ensure the session doesn't contain actual password hashes by CRC32C-hashing them, as supported since Symfony 7.3.
     */
    public function __serialize(): array
    {
        $data = (array) $this;
        // Never keep the invitation token hash in the session
        unset($data["\0".self::class."\0invitationTokenHash"]);
        if ($this->password !== null) {
            $data["\0".self::class."\0password"] = hash('crc32c', $this->password);
        }

        return $data;
    }
}
