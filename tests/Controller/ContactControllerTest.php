<?php

namespace App\Tests\Controller;

use App\Entity\Client;
use App\Entity\ClientActivityType;
use App\Entity\Contact;
use App\Entity\ContactPhone;
use App\Entity\ContactStatus;
use App\Entity\PhoneType;
use App\Tests\Support\ClientFixturesTrait;
use App\Tests\Support\UserFixturesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class ContactControllerTest extends WebTestCase
{
    use ClientFixturesTrait;
    use UserFixturesTrait;

    private KernelBrowser $browser;
    private Client $acme;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        self::removeAllClients();
        self::removeAllUsers();
        $this->browser->loginUser(self::createActiveUser('member@example.com'));
        $this->acme = self::persistClient('Acme');
    }

    public function testClientPageInvitesToAddTheFirstContact(): void
    {
        $this->browser->request('GET', $this->clientUrl());

        self::assertSelectorExists('[data-test="client-contacts-empty"]');
        self::assertSelectorExists(\sprintf('#contacts a[href="%s/contacts/nouveau"]', $this->clientUrl()));
    }

    public function testAddContactWithSeveralPhoneNumbers(): void
    {
        $crawler = $this->browser->request('GET', $this->clientUrl().'/contacts/nouveau');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('[data-test="phone-row"]'), 'One empty row, usable without JavaScript.');
        self::assertStringContainsString('contact[phones][__name__][number]', (string) $crawler->filter('[data-controller="form-collection"]')->attr('data-form-collection-prototype-value'));

        $this->submit($crawler, 'Ajouter le contact', function (array $values): array {
            $values['contact']['firstName'] = 'Jeanne';
            $values['contact']['lastName'] = 'Martin';
            $values['contact']['jobTitle'] = 'Directrice des achats';
            $values['contact']['email'] = 'jeanne.martin@acme.test';
            $values['contact']['phones'] = [
                0 => ['type' => 'mobile', 'number' => '06 12 34 56 78'],
                // Added in the page: rows keep the index they were given, gaps included
                3 => ['type' => 'direct', 'number' => '+33 4 00 00 00 00'],
                4 => ['type' => 'other', 'number' => '  '],
            ];

            return $values;
        });

        self::assertResponseRedirects($this->clientUrl().'#contacts');
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Contact Jeanne Martin ajouté.');
        $row = $this->contactRow('Jeanne Martin');
        self::assertStringContainsString('Directrice des achats', $row->text());
        self::assertCount(1, $row->filter('a[href="mailto:jeanne.martin@acme.test"]'));
        self::assertCount(1, $row->filter('a[href="tel:0612345678"]'));
        self::assertCount(1, $row->filter('a[href="tel:+33400000000"]'));
        self::assertStringContainsString('Fixe / ligne directe', $row->text());
        self::assertSelectorTextContains('[data-type="contact_added"]', 'Jeanne Martin');

        $contact = $this->findContact('Martin');
        self::assertSame(ContactStatus::Active, $contact->getStatus());
        self::assertSame(
            [[PhoneType::Mobile, '06 12 34 56 78'], [PhoneType::Direct, '+33 4 00 00 00 00']],
            $contact->getPhones()->map(static fn (ContactPhone $phone): array => [$phone->getType(), $phone->getNumber()])->getValues(),
            'The row without a number is ignored.',
        );
    }

    public function testInvalidContactIsRejected(): void
    {
        $crawler = $this->browser->request('GET', $this->clientUrl().'/contacts/nouveau');

        $this->submit($crawler, 'Ajouter le contact', function (array $values): array {
            $values['contact']['lastName'] = '';
            $values['contact']['email'] = 'pas-un-email';
            $values['contact']['phones'] = [0 => ['type' => 'mobile', 'number' => 'appelle-moi']];

            return $values;
        });

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#contact_lastName_errors', 'Indique le nom du contact.');
        self::assertSelectorTextContains('#contact_email_errors', 'Cette adresse email n’est pas valide.');
        self::assertSelectorTextContains('#contact_phones_0_number_errors', 'caractères inattendus');
        self::assertCount(1, self::activitiesOf($this->acme), 'Nothing saved.');
    }

    public function testEditContactMarksDepartureAndRemovesANumber(): void
    {
        $contact = $this->persistContact('Martin', ['06 12 34 56 78', '04 00 00 00 00']);

        $crawler = $this->browser->request('GET', \sprintf('%s/contacts/%d/modifier', $this->clientUrl(), $contact->getId()));
        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('[data-test="phone-row"]'));

        $this->submit($crawler, 'Enregistrer', function (array $values): array {
            $values['contact']['status'] = 'left';
            unset($values['contact']['phones'][0]);

            return $values;
        });

        self::assertResponseRedirects($this->clientUrl().'#contacts');
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-test="contact-left"]', 'A quitté l’entreprise');
        self::assertSelectorTextContains('[data-type="contact_status_changed"]', 'Martin : En poste → A quitté l’entreprise');
        self::assertSelectorTextContains('[data-type="contact_updated"]', 'Martin : téléphones');
        self::assertSame(['04 00 00 00 00'], $this->findContact('Martin')->getPhones()->map(static fn (ContactPhone $phone) => $phone->getNumber())->getValues());
    }

    public function testContactsInPostComeFirst(): void
    {
        $this->persistContact('Zola');
        $this->persistContact('Abel', status: ContactStatus::Left);
        $this->persistContact('Bernard');

        $crawler = $this->browser->request('GET', $this->clientUrl());

        self::assertSame(['Bernard', 'Zola', 'Abel'], $crawler->filter('[data-test="contact-row"]')->each(static fn (Crawler $row): string => (string) $row->attr('data-name')));
        self::assertSelectorTextContains('#client-contacts-title', '(3)');
    }

    public function testChoosePrimaryContactFromTheClientPage(): void
    {
        $this->persistContact('Martin');
        $this->persistContact('Bernard');
        $this->persistContact('Abel', status: ContactStatus::Left);

        $crawler = $this->browser->request('GET', $this->clientUrl());
        self::assertCount(2, $crawler->filter('button[aria-pressed="false"][aria-label^="Faire de"]'), 'Only contacts in post can become primary.');

        $this->browser->submit($crawler->filter('button[aria-label="Faire de Martin le contact principal"]')->form());
        self::assertResponseRedirects($this->clientUrl().'#contacts');
        $crawler = $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Martin est maintenant le contact principal.');
        self::assertSame('Martin', $crawler->filter('[data-test="contact-row"]')->first()->attr('data-name'), 'The primary contact comes first.');
        self::assertSelectorTextContains('[data-test="contact-row"][data-name="Martin"] [data-test="contact-primary"]', 'Contact principal');
        self::assertSelectorTextContains('[data-type="primary_contact_changed"]', 'Martin');

        // Choosing another one replaces it
        $this->browser->submit($crawler->filter('button[aria-label="Faire de Bernard le contact principal"]')->form());
        $crawler = $this->browser->followRedirect();
        self::assertCount(1, $crawler->filter('[data-test="contact-primary"]'));
        self::assertSelectorTextContains('[data-type="primary_contact_changed"]', 'Martin → Bernard');

        $this->browser->request('GET', '/clients');
        self::assertSelectorTextSame('[data-test="client-primary-contact"]', 'Bernard');

        $crawler = $this->browser->request('GET', $this->clientUrl());
        $this->browser->submit($crawler->filter('button[aria-label="Retirer le rôle de contact principal à Bernard"]')->form());
        $this->browser->followRedirect();
        self::assertSelectorNotExists('[data-test="contact-primary"]');
    }

    public function testPrimaryCheckboxOfTheContactForm(): void
    {
        $crawler = $this->browser->request('GET', $this->clientUrl().'/contacts/nouveau');
        $this->submit($crawler, 'Ajouter le contact', function (array $values): array {
            $values['contact']['lastName'] = 'Martin';
            $values['contact']['primary'] = '1';

            return $values;
        });
        $this->browser->followRedirect();
        self::assertSelectorExists('[data-test="contact-row"][data-name="Martin"] [data-test="contact-primary"]');

        $contact = $this->findContact('Martin');
        $crawler = $this->browser->request('GET', \sprintf('%s/contacts/%d/modifier', $this->clientUrl(), $contact->getId()));
        self::assertSelectorExists('#contact_primary[checked]');

        // A contact who left cannot be primary
        $this->submit($crawler, 'Enregistrer', function (array $values): array {
            $values['contact']['status'] = 'left';

            return $values;
        });
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#contact_primary_errors', 'ne peut pas être le contact principal');

        // Unchecking it, the contact leaves and is no longer primary
        $this->submit($crawler, 'Enregistrer', function (array $values): array {
            $values['contact']['status'] = 'left';
            unset($values['contact']['primary']);

            return $values;
        });
        self::assertResponseRedirects($this->clientUrl().'#contacts');
        $this->browser->followRedirect();
        self::assertSelectorNotExists('[data-test="contact-primary"]');
    }

    public function testDeletingThePrimaryContactIsRecorded(): void
    {
        $contact = $this->persistContact('Martin');
        $crawler = $this->browser->request('GET', $this->clientUrl());
        $this->browser->submit($crawler->filter('button[aria-label="Faire de Martin le contact principal"]')->form());
        $this->browser->followRedirect();

        $this->browser->submitForm('Supprimer le contact');
        $this->browser->followRedirect();

        self::assertSelectorTextContains('[data-type="primary_contact_changed"]', 'Martin n’est plus contact principal');
        self::assertSelectorExists('[data-type="contact_removed"]');
        self::assertNull(self::reloadClient($this->acme)?->getPrimaryContact(), (string) $contact->getId());
    }

    public function testDeleteContactKeepsATraceInTheHistory(): void
    {
        $contact = $this->persistContact('Martin', ['06 12 34 56 78']);
        $this->browser->request('GET', $this->clientUrl());
        self::assertSelectorExists(\sprintf('dialog#delete-contact-%d[aria-describedby]', $contact->getId()));

        $this->browser->submitForm('Supprimer le contact');

        self::assertResponseRedirects($this->clientUrl().'#contacts');
        $this->browser->followRedirect();
        self::assertSelectorTextContains('[data-flash-type="success"]', 'Contact Martin supprimé.');
        self::assertSelectorExists('[data-test="client-contacts-empty"]');
        self::assertSelectorTextContains('[data-type="contact_removed"]', 'Martin');
    }

    public function testContactIsOnlyReachableThroughItsClient(): void
    {
        $contact = $this->persistContact('Martin');
        $other = self::persistClient('Autre');

        $this->browser->request('GET', \sprintf('/clients/%d/contacts/%d/modifier', $other->getId(), $contact->getId()));
        self::assertResponseStatusCodeSame(404);

        $this->browser->request('GET', '/clients/999999/contacts/nouveau');
        self::assertResponseStatusCodeSame(404);
    }

    public function testDeleteRequiresAValidCsrfToken(): void
    {
        $contact = $this->persistContact('Martin');

        $this->browser->request('POST', \sprintf('%s/contacts/%d/supprimer', $this->clientUrl(), $contact->getId()), ['_token' => 'invalid']);

        // Symfony treats an invalid CSRF token as an authentication failure: back to the login page
        self::assertResponseRedirects('http://localhost/login');
        self::assertSame(
            [ClientActivityType::Created, ClientActivityType::ContactAdded],
            array_map(static fn ($activity) => $activity->getType(), self::activitiesOf($this->acme)),
        );
    }

    private function clientUrl(): string
    {
        return '/clients/'.$this->acme->getId();
    }

    /**
     * Submits the form of the given button with values edited as arrays: the phone rows added by
     * JavaScript do not exist in the crawled page.
     *
     * @param callable(array<string, mixed>): array<string, mixed> $edit
     */
    private function submit(Crawler $crawler, string $button, callable $edit): void
    {
        $form = $crawler->selectButton($button)->form();
        $this->browser->request($form->getMethod(), $form->getUri(), $edit($form->getPhpValues()));
    }

    /**
     * @param list<string> $numbers
     */
    private function persistContact(string $lastName, array $numbers = [], ContactStatus $status = ContactStatus::Active): Contact
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $client = $em->find(Client::class, $this->acme->getId()) ?? throw new \LogicException();
        $contact = (new Contact($client))->setLastName($lastName)->setStatus($status);
        foreach ($numbers as $number) {
            $contact->addPhone((new ContactPhone())->setNumber($number));
        }
        $em->persist($contact);
        $em->flush();
        // The next request must load the client with its contacts, not reuse this stale instance
        $em->clear();

        return $contact;
    }

    private function findContact(string $lastName): Contact
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->getRepository(Contact::class)->findOneBy(['lastName' => $lastName])
            ?? throw new \RuntimeException(\sprintf('No contact named "%s".', $lastName));
    }

    private function contactRow(string $name): Crawler
    {
        return $this->browser->getCrawler()->filter(\sprintf('[data-test="contact-row"][data-name="%s"]', $name));
    }
}
