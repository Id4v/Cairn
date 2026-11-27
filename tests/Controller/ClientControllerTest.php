<?php

namespace App\Tests\Controller;

use App\Entity\Client;
use App\Entity\ClientActivityType;
use App\Entity\ClientStatus;
use App\Entity\User;
use App\Tests\Support\ClientFixturesTrait;
use App\Tests\Support\ProjectFixturesTrait;
use App\Tests\Support\UserFixturesTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class ClientControllerTest extends WebTestCase
{
    use ClientFixturesTrait;
    use ProjectFixturesTrait;
    use UserFixturesTrait;

    private KernelBrowser $browser;
    private User $member;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        self::removeAllClients();
        self::removeAllUsers();
        $this->member = self::createActiveUser('member@example.com');
    }

    public function testAnonymousVisitorIsSentToLogin(): void
    {
        $this->browser->request('GET', '/clients');

        self::assertResponseRedirects('/login');
    }

    public function testEmptyListInvitesToAddTheFirstClient(): void
    {
        $this->browser->loginUser($this->member);

        $this->browser->request('GET', '/clients');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('nav a[aria-current="page"]', 'Clients');
        self::assertSelectorExists('[data-test="client-empty-state"] button[commandfor="new-client-dialog"]');
        self::assertSelectorNotExists('[data-test="client-filters"]');
        self::assertSelectorExists('dialog#new-client-dialog[data-dialog-open-value="false"]');
    }

    public function testListHidesArchivedClientsAndFilters(): void
    {
        self::persistClient('Zèbre Conseil', ClientStatus::Client);
        self::persistClient('acme', ClientStatus::Prospect);
        self::persistClient('Ancien Client', ClientStatus::Client, archived: true);
        $this->browser->loginUser($this->member);

        $crawler = $this->browser->request('GET', '/clients');
        self::assertSame(['acme', 'Zèbre Conseil'], $this->names($crawler), 'Sorted by name, case-insensitive, without archived clients.');
        self::assertSelectorTextContains('[data-test="client-count"]', '2 clients');

        $crawler = $this->browser->request('GET', '/clients?archived=1');
        self::assertSame(['acme', 'Ancien Client', 'Zèbre Conseil'], $this->names($crawler));
        self::assertCount(1, $crawler->filter('[data-test="client-archived"]'));

        $crawler = $this->browser->request('GET', '/clients?status=client&archived=1');
        self::assertSame(['Ancien Client', 'Zèbre Conseil'], $this->names($crawler));
        self::assertSame('client', $crawler->filter('#filter-status option[selected]')->attr('value'));

        $crawler = $this->browser->request('GET', '/clients?q=ACM');
        self::assertSame(['acme'], $this->names($crawler));
        self::assertSelectorExists('a[href="/clients"]', 'Active filters can be cleared.');

        $crawler = $this->browser->request('GET', '/clients?q=%25');
        self::assertSame([], $this->names($crawler), 'LIKE wildcards are searched literally.');
        self::assertSelectorExists('[data-test="client-no-match"]');

        $crawler = $this->browser->request('GET', '/clients?status=inconnu');
        self::assertResponseIsSuccessful();
        self::assertSame(['acme', 'Zèbre Conseil'], $this->names($crawler), 'An unknown status is ignored.');
    }

    public function testCreateClientFromTheDialog(): void
    {
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', '/clients');

        $this->browser->submitForm('Créer le client', ['new_client[name]' => 'Acme', 'new_client[status]' => 'client']);

        $client = $this->findClient('Acme');
        self::assertResponseRedirects('/clients/'.$client->getId());
        self::assertSame(ClientStatus::Client, $client->getStatus());

        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Client « Acme » créé.');
        self::assertSelectorTextSame('h1', 'Acme');
        self::assertSelectorTextSame('[data-test="client-status"]', 'Client');
        self::assertSelectorExists('[data-test="client-details-empty"]');
        self::assertSelectorTextContains('[data-test="client-activity-item"][data-type="created"]', 'par member@example.com');
    }

    public function testCreationErrorsReopenTheDialog(): void
    {
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', '/clients/nouveau');
        self::assertSelectorExists('dialog#new-client-dialog[data-dialog-open-value="true"]', 'A direct link opens the dialog.');

        $this->browser->submitForm('Créer le client', ['new_client[name]' => '  ']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('dialog#new-client-dialog[data-dialog-open-value="true"]');
        self::assertSelectorTextContains('#new_client_name_errors', 'Indique le nom du client.');
        self::assertSelectorExists('#new_client_name[aria-invalid="true"]');
    }

    public function testEditDetailsAndSeeThemInTheHistory(): void
    {
        $client = self::persistClient('Acme');
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', '/clients/'.$client->getId().'/modifier');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#client_address_country option[value="FR"][selected]', 'France by default.');

        $this->browser->submitForm('Enregistrer', [
            'client[name]' => 'Acme SAS',
            'client[status]' => 'client',
            'client[email]' => 'contact@acme.test',
            'client[phone]' => '+33 1 23 45 67 89',
            'client[website]' => 'acme.test',
            'client[address][line1]' => '12 rue des Pierres',
            'client[address][postalCode]' => '69001',
            'client[address][city]' => 'Lyon',
            'client[notes]' => 'Rencontré au salon.',
        ]);

        self::assertResponseRedirects('/clients/'.$client->getId());
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Client enregistré.');
        self::assertSelectorTextContains('[data-test="client-details"]', 'contact@acme.test');
        self::assertSelectorTextContains('[data-test="client-details"]', '69001 Lyon');
        self::assertSelectorTextContains('[data-test="client-details"]', 'France');
        self::assertSelectorExists('[data-test="client-details"] a[href="https://acme.test"][rel="noopener noreferrer"]', 'The protocol is added.');
        self::assertSelectorTextSame('[data-test="client-notes"]', 'Rencontré au salon.');
        self::assertSelectorTextContains('[data-type="renamed"]', '« Acme » devient « Acme SAS »');
        self::assertSelectorTextContains('[data-type="status_changed"]', 'Prospect → Client');
        self::assertSelectorTextContains('[data-type="details_updated"]', 'Email, téléphone, site web et adresse');
        self::assertSelectorExists('[data-type="notes_updated"]');
    }

    public function testEditRejectsInvalidDetails(): void
    {
        $client = self::persistClient('Acme');
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', '/clients/'.$client->getId().'/modifier');

        $this->browser->submitForm('Enregistrer', [
            'client[name]' => '',
            'client[email]' => 'pas-un-email',
            'client[phone]' => 'appelle-moi',
            'client[website]' => 'javascript:alert(1)',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#client_name_errors', 'Indique le nom du client.');
        self::assertSelectorTextContains('#client_email_errors', 'Cette adresse email n’est pas valide.');
        self::assertSelectorTextContains('#client_phone_errors', 'caractères inattendus');
        self::assertSelectorTextContains('#client_website_errors', 'Cette adresse web n’est pas valide.');
        self::assertCount(1, self::activitiesOf($client), 'Nothing saved.');
    }

    public function testArchiveAndRestore(): void
    {
        $client = self::persistClient('Acme', ClientStatus::Client);
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', '/clients/'.$client->getId());

        $this->browser->submitForm('Archiver');
        self::assertResponseRedirects('/clients/'.$client->getId());
        $this->browser->followRedirect();
        self::assertSelectorExists('[data-test="client-archived"]');
        self::assertSelectorTextSame('[data-test="client-status"]', 'Client', 'Archiving keeps the status.');
        $this->browser->request('GET', '/clients');
        self::assertSelectorNotExists('[data-test="client-row"]');

        $this->browser->request('GET', '/clients/'.$client->getId());
        $this->browser->submitForm('Désarchiver');
        $this->browser->followRedirect();
        self::assertSelectorNotExists('[data-test="client-archived"]');

        self::assertSame(
            [ClientActivityType::Created, ClientActivityType::Archived, ClientActivityType::Restored],
            array_map(static fn ($activity) => $activity->getType(), self::activitiesOf($client)),
        );
    }

    public function testArchiveRequiresAValidCsrfToken(): void
    {
        $client = self::persistClient('Acme');
        $this->browser->loginUser($this->member);

        $this->browser->request('POST', '/clients/'.$client->getId().'/archiver', ['_token' => 'invalid']);

        // Symfony treats an invalid CSRF token as an authentication failure: back to the login page
        self::assertResponseRedirects('http://localhost/login');
        self::assertFalse(self::reloadClient($client)?->isArchived());
    }

    public function testOnlyAdminsDeleteClients(): void
    {
        $client = self::persistClient('Acme');
        $this->browser->loginUser($this->member);

        $crawler = $this->browser->request('GET', '/clients/'.$client->getId());
        self::assertSelectorNotExists('#delete-client-dialog');
        $this->browser->request('POST', '/clients/'.$client->getId().'/supprimer', [
            '_token' => $crawler->filter('input[name="_token"]')->attr('value'),
        ]);
        self::assertResponseStatusCodeSame(403);
        self::assertNotNull(self::reloadClient($client));

        $this->browser->loginUser(self::createActiveUser('admin@example.com', admin: true));
        $this->browser->request('GET', '/clients/'.$client->getId());
        self::assertSelectorExists('dialog#delete-client-dialog[aria-describedby="delete-client-description"]');
        $this->browser->submitForm('Supprimer définitivement');

        self::assertResponseRedirects('/clients');
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Client « Acme » supprimé, avec son historique.');
        self::assertNull(self::reloadClient($client));
    }

    public function testClientWithProjectsCannotBeDeleted(): void
    {
        $client = self::persistClient('Acme');
        $admin = self::createActiveUser('admin@example.com', admin: true);
        $this->browser->loginUser($admin);
        // Token taken while the deletion is still possible, as from a page left open
        $token = $this->browser->request('GET', '/clients/'.$client->getId())
            ->filter('form[action$="/supprimer"] input[name="_token"]')->attr('value');
        self::persistProject(self::reloadClient($client) ?? $client, 'Refonte');

        $this->browser->request('GET', '/clients/'.$client->getId());
        self::assertSelectorTextContains('[data-test="client-delete-blocked"]', 'a 1 projet : il ne peut pas être supprimé');
        self::assertSelectorNotExists('form[action$="/supprimer"]', 'No way to confirm the deletion.');

        $this->browser->request('POST', '/clients/'.$client->getId().'/supprimer', ['_token' => $token]);
        self::assertResponseRedirects('/clients/'.$client->getId());
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="warning"]', 'a des projets : il ne peut pas être supprimé. Archive-le plutôt.');
        self::assertNotNull(self::reloadClient($client));
    }

    public function testClientPageListsItsProjectsAndCreatesOne(): void
    {
        $client = self::persistClient('Acme');
        self::persistProject($client, 'Ancien projet', archived: true);
        self::persistProject($client, 'Zèbre');
        self::persistProject(self::persistClient('Autre'), 'Pas le sien');
        $this->browser->loginUser($this->member);

        $crawler = $this->browser->request('GET', '/clients/'.$client->getId());
        self::assertSame(['Zèbre', 'Ancien projet'], $crawler->filter('[data-test="client-project-row"]')->each(static fn (Crawler $row): string => (string) $row->attr('data-name')), 'Archived projects last.');
        self::assertSelectorNotExists('#new_project_client', 'The client is not asked on its own page.');

        $this->browser->submitForm('Créer le projet', ['new_project[name]' => 'Refonte', 'new_project[status]' => 'in_progress']);

        self::assertResponseRedirects();
        $crawler = $this->browser->followRedirect();
        self::assertSelectorTextSame('h1', 'Refonte');
        self::assertSelectorTextSame('[data-test="project-client"]', 'Acme');
        self::assertSelectorTextContains('[data-test="project-status"]', 'En cours');
        $this->browser->request('GET', '/clients/'.$client->getId());
        self::assertSelectorTextContains('[data-test="client-activity-item"][data-type="project_created"]', 'Refonte');
    }

    public function testUnknownClientIsNotFound(): void
    {
        $this->browser->loginUser($this->member);

        $this->browser->request('GET', '/clients/999999');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return list<string>
     */
    private function names(Crawler $crawler): array
    {
        return $crawler->filter('[data-test="client-row"]')->each(static fn (Crawler $row): string => (string) $row->attr('data-name'));
    }

    private function findClient(string $name): Client
    {
        $em = static::getContainer()->get('doctrine')->getManager();
        $em->clear();

        return $em->getRepository(Client::class)->findOneBy(['name' => $name])
            ?? throw new \RuntimeException(\sprintf('No client named "%s".', $name));
    }
}
