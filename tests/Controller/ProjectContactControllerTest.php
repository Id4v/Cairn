<?php

namespace App\Tests\Controller;

use App\Entity\Contact;
use App\Entity\ContactStatus;
use App\Entity\ProjectActivityType;
use App\Entity\User;
use App\Tests\Support\ClientFixturesTrait;
use App\Tests\Support\ProjectFixturesTrait;
use App\Tests\Support\UserFixturesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class ProjectContactControllerTest extends WebTestCase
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

    public function testOnlyClientContactsInPostAndNotOnTheProjectAreOffered(): void
    {
        $client = self::persistClient('Acme');
        $jeanne = self::persistContact($client, 'Martin', 'Jeanne');
        $paul = self::persistContact($client, 'Bernard', 'Paul');
        $left = self::persistContact($client, 'Ancien');
        $left->setStatus(ContactStatus::Left);
        self::persistContact(self::persistClient('Autre'), 'Ailleurs');
        $project = self::persistProject($client, 'Refonte');
        $project->addContact($paul);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->browser->loginUser($this->member);

        $crawler = $this->browser->request('GET', '/projets/'.$project->getId());

        self::assertSelectorExists('button[commandfor="add-contact-dialog"]', 'A single "Ajouter un contact" entry.');
        $candidates = $crawler->filter('#add-contact-dialog [data-test="project-contact-candidate"]');
        self::assertSame(['Jeanne Martin'], $candidates->each(static fn (Crawler $button): string => $button->filter('span')->first()->text()));
        self::assertSame('jeanne martin', $crawler->filter('[data-contact-picker-target="item"]')->attr('data-search'), 'Searched by name, job title and email.');
        self::assertSame(['Paul Bernard'], $this->names($crawler));

        // A click on the contact submits it
        $this->browser->submit($candidates->form());

        self::assertResponseRedirects('/projets/'.$project->getId().'#contacts');
        $crawler = $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Contact Jeanne Martin ajouté au projet.');
        self::assertSame(['Paul Bernard', 'Jeanne Martin'], $this->names($crawler));
        self::assertSelectorTextContains('[data-test="project-contact-no-candidate"]', 'Toutes les personnes en poste chez Acme sont déjà sur le projet.');
        self::assertSelectorTextContains('[data-type="contact_added"]', 'Jeanne Martin');
    }

    public function testAContactOfAnotherClientIsRefused(): void
    {
        $client = self::persistClient('Acme');
        self::persistContact($client, 'Martin');
        $stranger = self::persistContact(self::persistClient('Autre'), 'Ailleurs');
        $project = self::persistProject($client, 'Refonte');
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', '/projets/'.$project->getId());

        $form = $this->browser->getCrawler()->filter('[data-test="project-contact-candidate"]')->form();
        $values = $form->getPhpValues();
        // Not one of the offered choices: forged by hand
        $values['add_project_contact']['contact'] = (string) $stranger->getId();
        $this->browser->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects('/projets/'.$project->getId().'#contacts');
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="warning"]', 'Ce contact ne peut pas être ajouté au projet.');
        self::assertCount(0, self::reloadProject($project)?->getContacts() ?? []);
    }

    public function testCreateAContactFromTheDialogAddsItToTheClient(): void
    {
        $client = self::persistClient('Acme');
        $project = self::persistProject($client, 'Refonte');
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', '/projets/'.$project->getId());
        self::assertSelectorTextContains('[data-test="project-contact-no-candidate"]', 'Acme n’a pas encore de contact.');
        self::assertSelectorExists('dialog#add-contact-dialog[data-dialog-open-value="false"] [data-test="project-contact-create"]');

        $this->browser->submitForm('Ajouter au projet', [
            'quick_contact[firstName]' => 'Jeanne',
            'quick_contact[lastName]' => 'Martin',
            'quick_contact[jobTitle]' => 'Directrice',
            'quick_contact[phone]' => '06 12 34 56 78',
            'quick_contact[primary]' => true,
        ]);

        self::assertResponseRedirects('/projets/'.$project->getId().'#contacts');
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Contact Jeanne Martin ajouté au projet et au client Acme.');
        self::assertSelectorTextContains('[data-test="project-contact-row"]', 'Contact principal');
        self::assertSelectorTextContains('[data-test="project-contact-row"]', '06 12 34 56 78');

        $reloaded = self::reloadProject($project) ?? self::fail('The project still exists.');
        self::assertSame('Jeanne Martin', $reloaded->getPrimaryContact()?->getFullName());
        self::assertNull($reloaded->getClient()->getPrimaryContact(), 'Primary for the project only.');
        self::assertCount(1, $reloaded->getClient()->getContacts());
        self::assertSame(ProjectActivityType::PrimaryContactChanged, self::projectActivitiesOf($project)[2]->getType());
    }

    public function testCreationErrorsReopenTheDialogOnTheForm(): void
    {
        $project = self::persistProject(self::persistClient('Acme'), 'Refonte');
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', '/projets/'.$project->getId());

        $this->browser->submitForm('Ajouter au projet', ['quick_contact[lastName]' => '', 'quick_contact[email]' => 'pas-un-email', 'quick_contact[phone]' => 'appelle-moi']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('dialog#add-contact-dialog[data-dialog-open-value="true"] [data-contact-picker-step-value="create"]');
        self::assertSelectorTextContains('#quick_contact_lastName_errors', 'Indique le nom du contact.');
        self::assertSelectorTextContains('#quick_contact_email_errors', 'Cette adresse email n’est pas valide.');
        self::assertSelectorExists('#quick_contact_phone_errors');
        self::assertCount(0, self::reloadProject($project)?->getClient()->getContacts() ?? []);
    }

    public function testTogglePrimaryAndRemove(): void
    {
        $client = self::persistClient('Acme');
        $jeanne = self::persistContact($client, 'Martin', 'Jeanne');
        $project = self::persistProject($client, 'Refonte');
        $project->addContact($jeanne);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->browser->loginUser($this->member);
        $crawler = $this->browser->request('GET', '/projets/'.$project->getId());

        $this->browser->submit($crawler->filter('button[aria-label="Faire de Jeanne Martin le contact principal du projet"]')->form());
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Jeanne Martin est maintenant le contact principal du projet.');
        self::assertSelectorExists('button[aria-pressed="true"][aria-label^="Retirer le rôle"]');

        $this->browser->request('GET', '/projets');
        self::assertSelectorTextSame('[data-test="project-primary-contact"]', 'Jeanne Martin');

        $crawler = $this->browser->request('GET', '/projets/'.$project->getId());
        $this->browser->submit($crawler->filter('button[aria-label="Retirer Jeanne Martin du projet"]')->form());
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Contact Jeanne Martin retiré du projet.');
        self::assertSelectorExists('[data-test="project-contacts-empty"]');

        $reloaded = self::reloadProject($project) ?? self::fail('The project still exists.');
        self::assertNull($reloaded->getPrimaryContact());
        self::assertCount(1, $reloaded->getClient()->getContacts(), 'Still a contact of the client.');
    }

    public function testActionsOnAContactNotOnTheProjectAreNotFound(): void
    {
        $client = self::persistClient('Acme');
        $jeanne = self::persistContact($client, 'Martin');
        $project = self::persistProject($client, 'Refonte');
        $this->browser->loginUser($this->member);
        // A valid token for the URL, as if the contact had been removed from the project in the meantime
        $project->addContact($jeanne);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $token = $this->browser->request('GET', '/projets/'.$project->getId())
            ->filter('form[action$="/retirer"] input[name="_token"]')->attr('value');
        $project = self::reloadProject($project);
        $project?->removeContact($project->getContacts()->first() ?: throw new \LogicException());
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->browser->request('POST', '/projets/'.$project?->getId().'/contacts/'.$jeanne->getId().'/retirer', ['_token' => $token]);

        self::assertResponseStatusCodeSame(404);
    }

    public function testDeletingAContactTakesItOffItsProjects(): void
    {
        $client = self::persistClient('Acme');
        $jeanne = self::persistContact($client, 'Martin', 'Jeanne');
        $project = self::persistProject($client, 'Refonte');
        $project->addContact($jeanne)->setPrimaryContact($jeanne);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->browser->loginUser($this->member);
        $this->browser->request('GET', '/clients/'.$client->getId());
        self::assertResponseIsSuccessful();

        $this->browser->submitForm('Supprimer le contact');

        self::assertSame(
            [ProjectActivityType::Created, ProjectActivityType::ContactAdded, ProjectActivityType::PrimaryContactChanged, ProjectActivityType::PrimaryContactChanged, ProjectActivityType::ContactRemoved],
            array_map(static fn ($activity) => $activity->getType(), self::projectActivitiesOf($project)),
        );
        self::assertCount(0, self::reloadProject($project)?->getContacts() ?? []);
        self::assertNull(self::getContainer()->get(EntityManagerInterface::class)->find(Contact::class, $jeanne->getId()));
    }

    /**
     * @return list<string>
     */
    private function names(Crawler $crawler): array
    {
        return $crawler->filter('[data-test="project-contact-row"]')->each(static fn (Crawler $row): string => (string) $row->attr('data-name'));
    }
}
