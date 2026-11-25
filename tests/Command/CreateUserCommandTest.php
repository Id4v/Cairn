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
    private const string EMAIL = 'jane@example.com';
    private const string PASSWORD = 's3cret-password';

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
        $this->tester->setInputs([self::EMAIL, self::PASSWORD, self::PASSWORD]);

        $this->tester->execute([]);

        $this->tester->assertCommandIsSuccessful();
        $display = $this->tester->getDisplay(true);
        self::assertStringContainsString('Utilisateur « jane@example.com » créé.', $display);
        self::assertStringNotContainsString(self::PASSWORD, $display);

        $user = $this->findUser(self::EMAIL);
        self::assertNotSame(self::PASSWORD, $user->getPassword());
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, self::PASSWORD));
        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testAsksAgainUntilEmailIsValid(): void
    {
        $this->tester->setInputs(['', 'not-an-email', self::EMAIL, self::PASSWORD, self::PASSWORD]);

        $this->tester->execute([]);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Cette adresse email n’est pas valide. Vérifie-la.', $this->tester->getDisplay(true));
        $this->findUser(self::EMAIL);
    }

    public function testAsksAgainWhenEmailIsAlreadyUsed(): void
    {
        $this->createUser(self::EMAIL);
        $this->tester->setInputs([self::EMAIL, 'other@example.com', self::PASSWORD, self::PASSWORD]);

        $this->tester->execute([]);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Un utilisateur utilise déjà cet email.', $this->tester->getDisplay(true));
        $this->findUser('other@example.com');
    }

    public function testAsksAgainWhenEmailArgumentIsInvalid(): void
    {
        $this->tester->setInputs([self::EMAIL, self::PASSWORD, self::PASSWORD]);

        $this->tester->execute(['email' => 'not-an-email']);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Cette adresse email n’est pas valide. Vérifie-la.', $this->tester->getDisplay(true));
        $this->findUser(self::EMAIL);
    }

    public function testAsksAgainUntilPasswordIsStrongEnough(): void
    {
        $this->tester->setInputs([self::EMAIL, 'short', 'password', self::PASSWORD, self::PASSWORD]);

        $this->tester->execute([]);

        $this->tester->assertCommandIsSuccessful();
        $display = $this->tester->getDisplay(true);
        self::assertStringContainsString('Cette chaîne est trop courte.', $display);
        self::assertStringContainsString('La force du mot de passe est trop faible.', $display);
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($this->findUser(self::EMAIL), self::PASSWORD));
    }

    public function testAsksAgainWhenConfirmationDoesNotMatch(): void
    {
        $this->tester->setInputs([self::EMAIL, self::PASSWORD, 'something-else', self::PASSWORD, self::PASSWORD]);

        $this->tester->execute([]);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Les deux mots de passe ne correspondent pas.', $this->tester->getDisplay(true));
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($this->findUser(self::EMAIL), self::PASSWORD));
    }

    public function testNonInteractiveModeFailsOnInvalidInput(): void
    {
        $status = $this->tester->execute(['email' => 'not-an-email', 'password' => 'short'], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $status);
        $display = $this->tester->getDisplay(true);
        self::assertStringContainsString('Email : ', $display);
        self::assertStringContainsString('Mot de passe : ', $display);
        self::assertSame(0, self::getContainer()->get(UserRepository::class)->count([]));
    }

    public function testNonInteractiveModeFailsOnDuplicateEmail(): void
    {
        $this->createUser(self::EMAIL);

        $status = $this->tester->execute(['email' => self::EMAIL, 'password' => self::PASSWORD], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('Un utilisateur utilise déjà cet email.', $this->tester->getDisplay(true));
        self::assertSame(1, self::getContainer()->get(UserRepository::class)->count([]));
    }

    public function testNonInteractiveModeCreatesUserFromValidArguments(): void
    {
        $this->tester->execute(['email' => self::EMAIL, 'password' => self::PASSWORD], ['interactive' => false]);

        $this->tester->assertCommandIsSuccessful();
        $this->findUser(self::EMAIL);
    }

    public function testAdminOptionCreatesAnAdministrator(): void
    {
        $this->tester->execute(['email' => self::EMAIL, 'password' => self::PASSWORD, '--admin' => true], ['interactive' => false]);

        $this->tester->assertCommandIsSuccessful();
        self::assertStringContainsString('Administrateur « jane@example.com » créé.', $this->tester->getDisplay(true));
        self::assertTrue($this->findUser(self::EMAIL)->isAdmin());
    }

    private function createUser(string $email): void
    {
        $this->tester->execute(['email' => $email, 'password' => self::PASSWORD], ['interactive' => false]);
        $this->tester->assertCommandIsSuccessful();
    }

    private function findUser(string $email): User
    {
        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
