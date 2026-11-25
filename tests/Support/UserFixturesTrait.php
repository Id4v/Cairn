<?php

namespace App\Tests\Support;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Helpers to reset and create users in functional tests (requires a booted kernel).
 */
trait UserFixturesTrait
{
    protected const string PASSWORD = 's3cret-password';

    protected static function removeAllUsers(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        foreach ($em->getRepository(User::class)->findAll() as $user) {
            $em->remove($user);
        }
        $em->flush();
    }

    protected static function createActiveUser(string $email, bool $admin = false, bool $enabled = true): User
    {
        $user = (new User())->setEmail($email)->setAdmin($admin)->setEnabled($enabled);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($user);
        $em->flush();

        return $user;
    }

    /**
     * Reloads a user that must still exist from the database (fresh state, not the cached entity).
     */
    protected static function reloadUser(User $user): User
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(User::class)->find($user->getId())
            ?? throw new \RuntimeException(\sprintf('User #%d no longer exists.', $user->getId()));
    }

    protected static function findUserByEmail(string $email): ?User
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(User::class)->findOneBy(['email' => $email]);
    }
}
