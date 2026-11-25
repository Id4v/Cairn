<?php

namespace App\Tests\Entity;

use App\Entity\User;
use App\Entity\UserStatus;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-11-24 12:00:00');
    }

    public function testStatusFollowsTheInvitationLifecycle(): void
    {
        $user = (new User())->setEmail('jane@example.com');
        $user->startInvitation(str_repeat('a', 64), $this->now->modify('+72 hours'));

        self::assertSame(UserStatus::Invited, $user->getStatus($this->now));
        self::assertSame(UserStatus::InvitationExpired, $user->getStatus($this->now->modify('+73 hours')));

        $user->completeInvitation('hashed');
        self::assertSame(UserStatus::Active, $user->getStatus($this->now));
        self::assertFalse($user->isInvitationValid($this->now), 'The token is unusable once the password is chosen.');

        $user->setEnabled(false);
        self::assertSame(UserStatus::Disabled, $user->getStatus($this->now));
    }

    public function testAdminRoleCanBeGrantedAndRevoked(): void
    {
        $user = (new User())->setAdmin(true);
        self::assertTrue($user->isAdmin());
        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $user->getRoles());

        $user->setAdmin(false);
        self::assertFalse($user->isAdmin());
        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testSessionUserIsInvalidatedWhenAccountChanges(): void
    {
        $current = (new User())->setEmail('jane@example.com')->setPassword('hash');
        /** @var User $session */
        $session = unserialize(serialize($current));

        self::assertTrue($session->isEqualTo($current), 'Session copy (CRC32C password) matches the stored user.');

        self::assertFalse($session->isEqualTo((clone $current)->setEnabled(false)));
        self::assertFalse($session->isEqualTo((clone $current)->setAdmin(true)));
        self::assertFalse($session->isEqualTo((clone $current)->setPassword('other-hash')));
    }
}
