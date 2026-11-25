<?php

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\Support\UserFixturesTrait;
use App\User\InvitationManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Email;

final class InvitationControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use UserFixturesTrait;

    private const string EMAIL = 'invitee@example.com';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        self::removeAllUsers();
    }

    public function testInvitedUserChoosesPasswordAndIsLoggedIn(): void
    {
        $url = $this->invite();

        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        self::assertSelectorTextSame('[data-test="invited-email"]', self::EMAIL);

        $this->submitPassword(self::PASSWORD, self::PASSWORD);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Ton mot de passe est enregistré.');
        self::assertSelectorTextSame('[data-test="current-user"]', self::EMAIL);

        $user = self::findUserByEmail(self::EMAIL);
        self::assertInstanceOf(User::class, $user);
        self::assertFalse($user->isInvitationPending());
    }

    public function testLinkCanOnlyBeUsedOnce(): void
    {
        $url = $this->invite();
        $this->client->request('GET', $url);
        $this->submitPassword(self::PASSWORD, self::PASSWORD);
        $this->client->request('GET', '/logout');

        $this->client->request('GET', $url);

        self::assertResponseStatusCodeSame(410);
        self::assertSelectorExists('[data-test="invitation-invalid"]');
    }

    public function testExpiredLinkIsRejected(): void
    {
        self::mockTime('2026-11-24 12:00:00');
        $url = $this->invite();

        self::mockTime('2026-11-27 12:00:01');
        $this->client->request('GET', $url);

        self::assertResponseStatusCodeSame(410);
    }

    public function testUnknownTokenIsRejected(): void
    {
        $this->client->request('GET', '/invitation/'.str_repeat('0', 64));

        self::assertResponseStatusCodeSame(410);
    }

    public function testPasswordMustBeConfirmedAndStrongEnough(): void
    {
        $url = $this->invite();

        $this->client->request('GET', $url);
        $this->submitPassword(self::PASSWORD, 'something-else');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Les deux mots de passe ne correspondent pas.');

        $this->submitPassword('password', 'password');
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'La force du mot de passe est trop faible.');

        $user = self::findUserByEmail(self::EMAIL);
        self::assertInstanceOf(User::class, $user);
        self::assertTrue($user->isInvitationPending());
    }

    public function testInvitedUserCannotLogInBeforeChoosingPassword(): void
    {
        $this->invite();

        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', ['_username' => self::EMAIL, '_password' => '']);
        $this->client->followRedirect();

        self::assertSelectorTextContains('[data-test="login-error"]', 'Identifiants invalides.');
    }

    /**
     * Invites a user through the service and returns the link sent by email.
     */
    private function invite(): string
    {
        $user = (new User())->setEmail(self::EMAIL);
        static::getContainer()->get(InvitationManager::class)->invite($user);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(1, preg_match('#https?://[^/\s]+(/invitation/[a-f0-9]{64})#', (string) $email->getTextBody(), $matches));

        return $matches[1];
    }

    private function submitPassword(string $password, string $confirmation): void
    {
        $this->client->submitForm('Enregistrer et me connecter', [
            'set_password[plainPassword][first]' => $password,
            'set_password[plainPassword][second]' => $confirmation,
        ]);
    }
}
