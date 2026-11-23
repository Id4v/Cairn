<?php

namespace App\Tests\Command;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class CreateUserCommandTest extends KernelTestCase
{
    private CommandTester $tester;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();

        $em = self::getContainer()->get(EntityManagerInterface::class);
        foreach ($em->getRepository(User::class)->findAll() as $user) {
            $em->remove($user);
        }
        $em->flush();

        $application = new Application($kernel);
        $this->tester = new CommandTester($application->find('app:user:create'));
    }

    public function testCreatesUserFromInteractiveAnswers(): void
    {
        $this->tester->setInputs(['jane@example.com', 's3cret-password']);

        $this->tester->execute([]);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('User "jane@example.com" created.', $this->tester->getDisplay());
        self::assertStringNotContainsString('s3cret-password', $this->tester->getDisplay());

        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => 'jane@example.com']);
        self::assertInstanceOf(User::class, $user);
        self::assertNotSame('s3cret-password', $user->getPassword());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, 's3cret-password'));
        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testRejectsDuplicateEmail(): void
    {
        $this->tester->execute(['email' => 'jane@example.com', 'password' => 's3cret-password'], ['interactive' => false]);
        $this->tester->assertCommandIsSuccessful();

        $status = $this->tester->execute(['email' => 'jane@example.com', 'password' => 'other-password'], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('A user with this email already exists.', $this->tester->getDisplay());
    }

    public function testRejectsInvalidEmailAndShortPassword(): void
    {
        $status = $this->tester->execute(['email' => 'not-an-email', 'password' => 'short'], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $status);
        $display = $this->tester->getDisplay(true);
        self::assertStringContainsString('email:', $display);
        self::assertStringContainsString('password:', $display);
        self::assertSame(0, self::getContainer()->get(UserRepository::class)->count([]));
    }
}
