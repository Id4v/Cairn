<?php

namespace App\Tests\Doctrine;

use App\Entity\Client;
use App\Entity\ClientActivityType;
use App\Entity\ClientStatus;
use App\Entity\Contact;
use App\Entity\ContactPhone;
use App\Entity\ContactStatus;
use App\Entity\PhoneType;
use App\Entity\User;
use App\Tests\Support\ClientFixturesTrait;
use App\Tests\Support\UserFixturesTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class ClientAuditListenerTest extends KernelTestCase
{
    use ClientFixturesTrait;
    use UserFixturesTrait;

    private EntityManagerInterface $em;
    private User $alice;

    protected function setUp(): void
    {
        self::bootKernel();
        self::removeAllClients();
        self::removeAllUsers();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->alice = self::createActiveUser('alice@example.com');
    }

    public function testCreationFillsTheAuditColumnsAndRecordsTheEvent(): void
    {
        $this->logIn($this->alice);

        $client = self::persistClient('Acme');

        self::assertNotNull($client->getCreatedAt());
        self::assertEquals($client->getCreatedAt(), $client->getUpdatedAt());
        self::assertSame($this->alice, $client->getCreatedBy());
        self::assertSame($this->alice, $client->getUpdatedBy());

        $activities = self::activitiesOf($client);
        self::assertCount(1, $activities);
        self::assertSame(ClientActivityType::Created, $activities[0]->getType());
        self::assertSame('alice@example.com', $activities[0]->getActorLabel());
    }

    public function testEachChangeBecomesABusinessEvent(): void
    {
        $client = self::persistClient('Acme');
        $bob = self::createActiveUser('bob@example.com');
        $this->logIn($bob);

        $client->setName('Acme SAS')
            ->setStatus(ClientStatus::Client)
            ->setPhone('01 23 45 67 89')
            ->setNotes('Rencontré au salon.');
        $client->getAddress()->setCity('Lyon')->setPostalCode('69001');
        $this->em->flush();

        $events = array_slice(self::activitiesOf($client), 1);
        self::assertSame(
            [ClientActivityType::Renamed, ClientActivityType::StatusChanged, ClientActivityType::DetailsUpdated, ClientActivityType::NotesUpdated],
            array_map(static fn ($activity) => $activity->getType(), $events),
        );
        self::assertSame(['from' => 'Acme', 'to' => 'Acme SAS'], $events[0]->getDetails());
        self::assertSame(['from' => 'prospect', 'to' => 'client'], $events[1]->getDetails());
        self::assertSame(['fields' => ['phone', 'address']], $events[2]->getDetails(), 'One event for all the contact details, address parts grouped.');
        self::assertSame([], $events[3]->getDetails(), 'The content of the notes is not copied into the history.');
        self::assertSame('bob@example.com', $events[0]->getActorLabel());
        self::assertSame($bob, $client->getUpdatedBy());
        self::assertNull($client->getCreatedBy(), 'Created outside a session: no author.');
    }

    public function testArchiveAndRestoreAreRecorded(): void
    {
        $client = self::persistClient('Acme');

        $client->archive(new \DateTimeImmutable());
        $this->em->flush();
        $client->restore();
        $this->em->flush();

        self::assertSame(
            [ClientActivityType::Created, ClientActivityType::Archived, ClientActivityType::Restored],
            array_map(static fn ($activity) => $activity->getType(), self::activitiesOf($client)),
        );
    }

    public function testFlushWithoutChangeRecordsNothing(): void
    {
        $client = self::persistClient('Acme');
        $updatedAt = $client->getUpdatedAt();

        $client->setName('Acme');
        $this->em->flush();

        self::assertCount(1, self::activitiesOf($client));
        self::assertSame($updatedAt, $client->getUpdatedAt());
    }

    public function testHistoryKeepsTheAuthorEmailAfterTheAccountIsDeleted(): void
    {
        $this->logIn($this->alice);
        $client = self::persistClient('Acme');
        $this->logOut();

        $this->em->remove($this->alice);
        $this->em->flush();

        $reloaded = self::reloadClient($client);
        self::assertInstanceOf(Client::class, $reloaded);
        self::assertNull($reloaded->getCreatedBy());
        $activity = self::activitiesOf($reloaded)[0];
        self::assertNull($activity->getActor());
        self::assertSame('alice@example.com', $activity->getActorLabel());
    }

    public function testDeletingAClientDeletesItsHistory(): void
    {
        $client = self::persistClient('Acme');
        $id = $client->getId();

        $this->em->remove($client);
        $this->em->flush();

        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM client_activity WHERE client_id = ?', [$id]));
    }

    public function testContactLifecycleIsRecordedInTheClientHistory(): void
    {
        $client = self::persistClient('Acme');
        $this->logIn($this->alice);

        $contact = (new Contact($client))->setFirstName('Jeanne')->setLastName('Martin')
            ->addPhone((new ContactPhone())->setNumber('06 12 34 56 78'));
        $this->em->persist($contact);
        $this->em->flush();

        $contact->setLastName('Durand')->setJobTitle('Acheteuse');
        $contact->addPhone((new ContactPhone())->setType(PhoneType::Direct)->setNumber('04 00 00 00 00'));
        $this->em->flush();

        $contact->removePhone($contact->getPhones()->first() ?: throw new \LogicException());
        $this->em->flush();

        $contact->setStatus(ContactStatus::Left);
        $this->em->flush();

        $this->em->remove($contact);
        $this->em->flush();

        $events = array_slice(self::activitiesOf($client), 1);
        self::assertSame(
            [
                ClientActivityType::ContactAdded,
                ClientActivityType::ContactUpdated,
                ClientActivityType::ContactUpdated,
                ClientActivityType::ContactStatusChanged,
                ClientActivityType::ContactRemoved,
            ],
            array_map(static fn ($activity) => $activity->getType(), $events),
        );
        self::assertSame(['contact' => 'Jeanne Martin'], $events[0]->getDetails(), 'The phones of a new contact are not reported as changes.');
        self::assertSame(['contact' => 'Jeanne Durand', 'fields' => ['name', 'jobTitle', 'phones']], $events[1]->getDetails());
        self::assertSame(['contact' => 'Jeanne Durand', 'fields' => ['phones']], $events[2]->getDetails());
        self::assertSame(['contact' => 'Jeanne Durand', 'from' => 'active', 'to' => 'left'], $events[3]->getDetails());
        self::assertSame(['contact' => 'Jeanne Durand'], $events[4]->getDetails());
        self::assertSame('alice@example.com', $events[4]->getActorLabel());
        self::assertSame($this->alice, $client->getUpdatedBy(), 'A contact change updates its client.');
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM contact_phone'));
    }

    public function testPrimaryContactChangesAreRecorded(): void
    {
        $client = self::persistClient('Acme');
        $jeanne = (new Contact($client))->setFirstName('Jeanne')->setLastName('Martin');
        $paul = (new Contact($client))->setFirstName('Paul')->setLastName('Bernard');
        $this->em->persist($jeanne);
        $this->em->persist($paul);
        $client->setPrimaryContact($jeanne);
        $this->em->flush();

        $client->setPrimaryContact($paul);
        $this->em->flush();
        $client->setPrimaryContact(null);
        $this->em->flush();

        $events = array_values(array_filter(
            self::activitiesOf($client),
            static fn ($activity): bool => $activity->getType() === ClientActivityType::PrimaryContactChanged,
        ));
        self::assertSame(
            [['from' => null, 'to' => 'Jeanne Martin'], ['from' => 'Jeanne Martin', 'to' => 'Paul Bernard'], ['from' => 'Paul Bernard', 'to' => null]],
            array_map(static fn ($activity) => $activity->getDetails(), $events),
        );
    }

    public function testDeletingAClientWithAPrimaryContact(): void
    {
        $client = self::persistClient('Acme');
        $jeanne = (new Contact($client))->setLastName('Martin');
        $this->em->persist($jeanne);
        $client->setPrimaryContact($jeanne);
        $this->em->flush();

        $this->em->remove($client);
        $this->em->flush();

        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM client'));
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM contact'));
    }

    public function testDeletingAClientDeletesItsContacts(): void
    {
        $client = self::persistClient('Acme');
        $this->em->persist((new Contact($client))->setLastName('Martin')->addPhone((new ContactPhone())->setNumber('0102030405')));
        $this->em->flush();

        $this->em->remove($client);
        $this->em->flush();

        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM contact'));
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM contact_phone'));
    }

    private function logIn(User $user): void
    {
        self::getContainer()->get(TokenStorageInterface::class)->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    }

    private function logOut(): void
    {
        self::getContainer()->get(TokenStorageInterface::class)->setToken(null);
    }
}
