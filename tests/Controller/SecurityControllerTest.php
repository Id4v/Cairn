<?php

namespace App\Tests\Controller;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class SecurityControllerTest extends WebTestCase
{
    private const string EMAIL = 'email@example.com';
    private const string PASSWORD = 'password';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();

        $em = $container->get(EntityManagerInterface::class);
        foreach ($em->getRepository(User::class)->findAll() as $user) {
            $em->remove($user);
        }
        $em->flush();

        $passwordHasher = $container->get(UserPasswordHasherInterface::class);
        $user = (new User())->setEmail(self::EMAIL);
        $user->setPassword($passwordHasher->hashPassword($user, self::PASSWORD));

        $em->persist($user);
        $em->flush();
    }

    public function testAnonymousUserIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseRedirects('/login');
    }

    public function testLoginPageIsPublic(): void
    {
        $this->client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form input[name="_username"]');
        self::assertSelectorCount(3, '[data-controller="theme"] button[data-theme-target="option"]');
    }

    public function testLoginFailsWithUnknownEmail(): void
    {
        $this->submitLoginForm('doesNotExist@example.com', self::PASSWORD);

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        // Do not reveal whether the user exists
        self::assertSelectorTextContains('[data-test="login-error"]', 'Identifiants invalides.');
    }

    public function testLoginFailsWithWrongPassword(): void
    {
        $this->submitLoginForm(self::EMAIL, 'bad-password');

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="login-error"]', 'Identifiants invalides.');
    }

    public function testLoginGrantsAccessAndLogoutRevokesIt(): void
    {
        $this->submitLoginForm(self::EMAIL, self::PASSWORD);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', self::EMAIL);

        $this->client->request('GET', '/logout');
        self::assertResponseRedirects('/login');

        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login');
    }

    private function submitLoginForm(string $email, string $password): void
    {
        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', [
            '_username' => $email,
            '_password' => $password,
        ]);
    }
}
