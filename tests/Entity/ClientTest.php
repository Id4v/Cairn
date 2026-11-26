<?php

namespace App\Tests\Entity;

use App\Entity\Address;
use App\Entity\Client;
use App\Entity\ClientStatus;
use App\Entity\Contact;
use App\Entity\ContactStatus;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    public function testNewClientIsAnActiveProspectWithAnEmptyAddress(): void
    {
        $client = new Client();

        self::assertSame(ClientStatus::Prospect, $client->getStatus());
        self::assertFalse($client->isArchived());
        self::assertTrue($client->getAddress()->isEmpty(), 'The default country alone is not an address.');
        self::assertSame(Address::DEFAULT_COUNTRY, $client->getAddress()->getCountry());
    }

    public function testArchivingKeepsTheStatusAndTheFirstArchiveDate(): void
    {
        $client = (new Client())->setStatus(ClientStatus::Client);
        $first = new \DateTimeImmutable('2026-01-10 09:00');

        $client->archive($first)->archive(new \DateTimeImmutable('2026-02-01'));

        self::assertTrue($client->isArchived());
        self::assertSame($first, $client->getArchivedAt());
        self::assertSame(ClientStatus::Client, $client->getStatus());

        $client->restore();
        self::assertFalse($client->isArchived());
        self::assertNull($client->getArchivedAt());
    }

    public function testAddressIsNotEmptyAsSoonAsOnePartIsFilledIn(): void
    {
        $address = (new Address())->setCity('Lyon');

        self::assertFalse($address->isEmpty());
    }

    public function testPrimaryContactMustBeAContactInPostOfTheClient(): void
    {
        $client = new Client();
        $jeanne = (new Contact($client))->setLastName('Martin');

        $client->setPrimaryContact($jeanne);
        self::assertTrue($client->isPrimaryContact($jeanne));

        $this->expectException(\InvalidArgumentException::class);
        $client->setPrimaryContact((new Contact(new Client()))->setLastName('Autre'));
    }

    public function testContactWhoLeavesStopsBeingPrimary(): void
    {
        $client = new Client();
        $jeanne = (new Contact($client))->setLastName('Martin');
        $client->setPrimaryContact($jeanne);

        $jeanne->setStatus(ContactStatus::Left);

        self::assertNull($client->getPrimaryContact());
        $this->expectException(\InvalidArgumentException::class);
        $client->setPrimaryContact($jeanne);
    }
}
