<?php

namespace App\Tests\Controller\Admin;

use App\Entity\User;
use App\Tests\Support\UserFixturesTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;

final class UserControllerTest extends WebTestCase
{
    use UserFixturesTrait;

    private const string ADMIN = 'admin@example.com';
    private const string MEMBER = 'member@example.com';

    private KernelBrowser $client;
    private User $admin;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        self::removeAllUsers();
        $this->admin = self::createActiveUser(self::ADMIN, admin: true);
    }

    public function testRegularUserHasNoAccess(): void
    {
        $this->client->loginUser(self::createActiveUser(self::MEMBER));

        $this->client->request('GET', '/');
        self::assertSelectorNotExists('nav a[href="/admin/utilisateurs"]');

        $this->client->request('GET', '/admin/utilisateurs');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/admin/utilisateurs/inviter');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminSeesUsersWithTheirStatus(): void
    {
        self::createActiveUser(self::MEMBER, enabled: false);
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/admin/utilisateurs');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('nav a[aria-current="page"]', 'Utilisateurs');
        self::assertSelectorExists('nav a[href="/admin/utilisateurs"] svg');
        self::assertSame('Actif', $this->row($crawler, self::ADMIN)->filter('[data-test="user-status"]')->text());
        self::assertSame('Désactivé', $this->row($crawler, self::MEMBER)->filter('[data-test="user-status"]')->text());
        self::assertCount(0, $this->row($crawler, self::ADMIN)->filter('form, button'), 'No action on your own account.');
    }

    public function testAdminInvitesUserWithoutKnowingTheLink(): void
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/admin/utilisateurs');

        // The form lives in a closed dialog opened by the "Inviter" button
        $dialog = $crawler->filter('dialog#invite-user-dialog');
        self::assertSame('false', $dialog->attr('data-dialog-open-value'));
        self::assertSame('invite-user-dialog', $crawler->filter('button[command="show-modal"]')->first()->attr('commandfor'));

        $this->client->submitForm('Envoyer l’invitation', ['invite_user[email]' => 'new@example.com', 'invite_user[admin]' => true]);

        self::assertResponseRedirects('/admin/utilisateurs');
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('new@example.com', $email->getTo()[0]->getAddress());
        self::assertSame(1, preg_match('#/invitation/([a-f0-9]{64})#', (string) $email->getTextBody(), $matches));

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Invitation envoyée à new@example.com.');
        self::assertStringNotContainsString($matches[1], (string) $this->client->getResponse()->getContent(), 'The admin never sees the token.');
        self::assertSame('Invitation envoyée', $this->row($crawler, 'new@example.com')->filter('[data-test="user-status"]')->text());

        $user = self::findUserByEmail('new@example.com');
        self::assertInstanceOf(User::class, $user);
        self::assertNull($user->getPassword());
        self::assertTrue($user->isAdmin());
    }

    public function testInvitationFormRejectsInvalidAndDuplicateEmails(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/admin/utilisateurs');

        $this->client->submitForm('Envoyer l’invitation', ['invite_user[email]' => 'not-an-email']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('dialog#invite-user-dialog[data-dialog-open-value="true"]', 'The dialog reopens with the errors.');
        self::assertSelectorTextContains('#invite_user_email_errors', 'Cette adresse email n’est pas valide. Vérifie-la.');
        self::assertSelectorExists(
            '#invite_user_email[aria-invalid="true"][aria-describedby="invite_user_email_help invite_user_email_errors"]',
            'Screen readers read both the help and the error.',
        );

        $this->client->submitForm('Envoyer l’invitation', ['invite_user[email]' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#invite_user_email_errors', 'Indique une adresse email.');

        $this->client->submitForm('Envoyer l’invitation', ['invite_user[email]' => self::ADMIN]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('dialog#invite-user-dialog', 'Un utilisateur utilise déjà cet email.');
        self::assertEmailCount(0);
    }

    public function testInviteUrlOpensTheDialogDirectly(): void
    {
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/admin/utilisateurs/inviter');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('dialog#invite-user-dialog[data-dialog-open-value="true"]');
        self::assertSelectorExists('[data-test="users-empty-state"]', 'Only the admin exists: invite the team.');
        self::assertSelectorExists('#invite_user_email[aria-describedby="invite_user_email_help"]', 'The help text is linked to its field.');
        self::assertSelectorExists('#invite_user_admin[aria-describedby="invite_user_admin_help"]');
        self::assertSelectorExists('#invite_user_email[placeholder][autofocus]', 'Linking the help keeps the field’s own attributes.');
    }

    public function testResendInvitationInvalidatesThePreviousLink(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/admin/utilisateurs');
        $this->client->submitForm('Envoyer l’invitation', ['invite_user[email]' => 'new@example.com']);
        $firstLink = $this->invitationPath();

        $crawler = $this->client->followRedirect();
        $this->client->submit($this->actionForm($crawler, 'new@example.com', 'Renvoyer l’invitation'));

        self::assertResponseRedirects('/admin/utilisateurs');
        $secondLink = $this->invitationPath();
        self::assertNotSame($firstLink, $secondLink);

        $this->client->request('GET', $firstLink);
        self::assertResponseStatusCodeSame(410);
        $this->client->request('GET', $secondLink);
        self::assertResponseIsSuccessful();
    }

    public function testAdminChangesRoleAndDisablesAccount(): void
    {
        $member = self::createActiveUser(self::MEMBER);
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/admin/utilisateurs');
        $this->client->submit($this->actionForm($crawler, self::MEMBER, 'Nommer administrateur'));
        self::assertTrue(self::reloadUser($member)->isAdmin());

        $crawler = $this->client->followRedirect();
        $this->client->submit($this->actionForm($crawler, self::MEMBER, 'Désactiver le compte'));
        self::assertFalse(self::reloadUser($member)->isEnabled());

        $crawler = $this->client->followRedirect();
        self::assertSame('Désactivé', $this->row($crawler, self::MEMBER)->filter('[data-test="user-status"]')->text());
        $this->client->submit($this->actionForm($crawler, self::MEMBER, 'Réactiver le compte'));
        self::assertTrue(self::reloadUser($member)->isEnabled());
    }

    public function testDisabledUserCannotLogInAndIsLoggedOut(): void
    {
        $member = self::createActiveUser(self::MEMBER);

        $this->client->loginUser($member);
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        self::reloadUser($member)->setEnabled(false);
        static::getContainer()->get('doctrine')->getManager()->flush();

        $this->client->request('GET', '/');
        self::assertResponseRedirects('/login', message: 'An active session ends once the account is disabled.');

        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', ['_username' => self::MEMBER, '_password' => self::PASSWORD]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="login-error"]', 'Ton compte est désactivé.');
    }

    public function testDeleteIsConfirmedInADialog(): void
    {
        self::createActiveUser(self::MEMBER);
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/admin/utilisateurs');
        $row = $this->row($crawler, self::MEMBER);
        $trigger = $row->filter('button[command="show-modal"]');
        $dialog = $row->filter('dialog#'.$trigger->attr('commandfor'));
        self::assertStringContainsString('sera supprimé définitivement', $dialog->text());
        $description = $dialog->filter('#'.$dialog->attr('aria-describedby'));
        self::assertStringContainsString('irréversible', $description->text(), 'Screen readers announce the consequence when the dialog opens.');
        self::assertNotNull(self::findUserByEmail(self::MEMBER), 'Nothing is deleted before confirmation.');

        $this->client->submit($dialog->selectButton('Supprimer définitivement')->form());

        self::assertResponseRedirects('/admin/utilisateurs');
        self::assertNull(self::findUserByEmail(self::MEMBER));
    }

    public function testAdminCannotManageOwnAccountEvenWithForgedRequest(): void
    {
        $this->client->loginUser($this->admin);
        $id = $this->admin->getId();

        $this->client->request('POST', "/admin/utilisateurs/{$id}/activation");
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', "/admin/utilisateurs/{$id}/supprimer");
        self::assertResponseStatusCodeSame(403);
        self::assertTrue(self::reloadUser($this->admin)->isEnabled());
    }

    public function testActionsRequireValidCsrfToken(): void
    {
        $member = self::createActiveUser(self::MEMBER);
        $this->client->loginUser($this->admin);

        $this->client->request('POST', "/admin/utilisateurs/{$member->getId()}/activation", ['_token' => 'forged']);

        // Symfony treats an invalid CSRF token as an authentication failure: back to the login page
        self::assertResponseRedirects('/login');
        self::assertTrue(self::reloadUser($member)->isEnabled());
    }

    private function row(Crawler $crawler, string $email): Crawler
    {
        $row = $crawler->filter(\sprintf('[data-test="user-row"][data-email="%s"]', $email));
        self::assertCount(1, $row, "Row for {$email}");

        return $row;
    }

    private function actionForm(Crawler $crawler, string $email, string $labelPrefix): \Symfony\Component\DomCrawler\Form
    {
        $button = $this->row($crawler, $email)->filter('button')->reduce(
            static fn (Crawler $button): bool => str_starts_with((string) $button->attr('aria-label'), $labelPrefix)
        );
        self::assertCount(1, $button, "Action \"{$labelPrefix}\" for {$email}");

        return $button->form();
    }

    private function invitationPath(): string
    {
        $messages = self::getMailerMessages();
        $email = end($messages);
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(1, preg_match('#(/invitation/[a-f0-9]{64})#', (string) $email->getTextBody(), $matches));

        return $matches[1];
    }
}
