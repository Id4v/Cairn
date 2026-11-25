<?php

namespace App\User;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Account invitations: the admin never sees the token, which is only sent to the
 * invited person by email; the database only stores its SHA-256.
 */
final readonly class InvitationManager
{
    public const string VALIDITY = '+72 hours';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $users,
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urlGenerator,
        private UserPasswordHasherInterface $passwordHasher,
        private ClockInterface $clock,
        #[Autowire('%env(MAILER_SENDER)%')]
        private string $sender,
    ) {
    }

    /**
     * Persists the (validated) new user without password and emails the invitation.
     */
    public function invite(User $user): void
    {
        $token = $this->renewToken($user);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->sendInvitation($user, $token);
    }

    /**
     * Sends a new invitation link; the previous one stops working.
     */
    public function resend(User $user): void
    {
        if (!$user->isInvitationPending()) {
            throw new \LogicException('Only users who have not chosen a password yet can be invited again.');
        }

        $token = $this->renewToken($user);
        $this->entityManager->flush();

        $this->sendInvitation($user, $token);
    }

    /**
     * Returns the invited user for a still valid token, or null.
     */
    public function findInvitedUser(string $token): ?User
    {
        $user = $this->users->findOneBy(['invitationTokenHash' => self::hash($token)]);

        return $user !== null && $user->isEnabled() && $user->isInvitationValid($this->clock->now()) ? $user : null;
    }

    public function accept(User $user, string $plainPassword): void
    {
        $user->completeInvitation($this->passwordHasher->hashPassword($user, $plainPassword));
        $this->entityManager->flush();
    }

    private function renewToken(User $user): string
    {
        $token = bin2hex(random_bytes(32));
        $user->startInvitation(self::hash($token), $this->clock->now()->modify(self::VALIDITY));

        return $token;
    }

    private function sendInvitation(User $user, string $token): void
    {
        $email = (new TemplatedEmail())
            ->from(Address::create($this->sender))
            ->to(new Address($user->getUserIdentifier()))
            ->subject('Ton invitation à rejoindre Cairn')
            ->htmlTemplate('emails/invitation.html.twig')
            ->textTemplate('emails/invitation.txt.twig')
            ->context([
                'invitation_url' => $this->urlGenerator->generate('app_invitation_accept', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL),
                'expires_at' => $user->getInvitationExpiresAt(),
            ]);

        $this->mailer->send($email);
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
