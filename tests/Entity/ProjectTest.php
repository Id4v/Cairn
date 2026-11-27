<?php

namespace App\Tests\Entity;

use App\Entity\Client;
use App\Entity\Contact;
use App\Entity\ContactStatus;
use App\Entity\Project;
use App\Entity\ProjectStatus;
use App\Entity\Tag;
use PHPUnit\Framework\TestCase;

final class ProjectTest extends TestCase
{
    public function testNewProjectIsAnActiveDiscussionOfItsClient(): void
    {
        $client = new Client();
        $project = new Project($client);

        self::assertSame(ProjectStatus::Discussion, $project->getStatus());
        self::assertFalse($project->isArchived());
        self::assertSame($client, $project->getClient());
        self::assertTrue($client->getProjects()->contains($project));
    }

    public function testArchivingKeepsTheStatusAndTheFirstArchiveDate(): void
    {
        $project = (new Project(new Client()))->setStatus(ProjectStatus::Done);
        $first = new \DateTimeImmutable('2026-01-10 09:00');

        $project->archive($first)->archive(new \DateTimeImmutable('2026-02-01'));

        self::assertSame($first, $project->getArchivedAt());
        self::assertSame(ProjectStatus::Done, $project->getStatus());

        $project->restore();
        self::assertFalse($project->isArchived());
    }

    public function testContactsComeFromTheProjectsClient(): void
    {
        $client = new Client();
        $project = new Project($client);
        $jeanne = (new Contact($client))->setLastName('Martin');

        $project->addContact($jeanne)->addContact($jeanne);

        self::assertCount(1, $project->getContacts());
        self::assertTrue($jeanne->getProjects()->contains($project), 'Both sides are kept in sync.');

        $this->expectException(\InvalidArgumentException::class);
        $project->addContact((new Contact(new Client()))->setLastName('Autre'));
    }

    public function testPrimaryContactMustBeAProjectContactInPost(): void
    {
        $client = new Client();
        $project = new Project($client);
        $jeanne = (new Contact($client))->setLastName('Martin');

        try {
            $project->setPrimaryContact($jeanne);
            self::fail('A contact of the client who is not on the project cannot be primary.');
        } catch (\InvalidArgumentException) {
        }

        $project->addContact($jeanne)->setPrimaryContact($jeanne);
        self::assertTrue($project->isPrimaryContact($jeanne));

        $paul = (new Contact($client))->setLastName('Bernard')->setStatus(ContactStatus::Left);
        $project->addContact($paul);
        $this->expectException(\InvalidArgumentException::class);
        $project->setPrimaryContact($paul);
    }

    public function testRemovingThePrimaryContactClearsIt(): void
    {
        $client = new Client();
        $project = new Project($client);
        $jeanne = (new Contact($client))->setLastName('Martin');
        $project->addContact($jeanne)->setPrimaryContact($jeanne);

        $project->removeContact($jeanne);

        self::assertNull($project->getPrimaryContact());
        self::assertFalse($project->hasContact($jeanne));
        self::assertFalse($jeanne->getProjects()->contains($project));
    }

    public function testContactWhoLeavesStaysOnTheProjectButStopsBeingPrimary(): void
    {
        $client = new Client();
        $project = new Project($client);
        $jeanne = (new Contact($client))->setLastName('Martin');
        $project->addContact($jeanne)->setPrimaryContact($jeanne);

        $jeanne->setStatus(ContactStatus::Left);

        self::assertNull($project->getPrimaryContact());
        self::assertTrue($project->hasContact($jeanne));
    }

    public function testSortedContactsPutThePrimaryFirstAndThoseWhoLeftLast(): void
    {
        $client = new Client();
        $project = new Project($client);
        $left = (new Contact($client))->setLastName('Ancien')->setStatus(ContactStatus::Left);
        $other = (new Contact($client))->setLastName('Bernard');
        $primary = (new Contact($client))->setLastName('Martin');
        $project->addContact($left)->addContact($other)->addContact($primary)->setPrimaryContact($primary);

        self::assertSame([$primary, $other, $left], $project->getSortedContacts());
    }

    public function testTagNamesAreCleanedAndComparedWithoutCaseOrSpacing(): void
    {
        $tag = new Tag("  Appel \t d’offres ");
        self::assertSame('Appel d’offres', $tag->getName());
        self::assertSame('appel d’offres', $tag->getNormalizedName());

        $project = (new Project(new Client()))->addTag($tag)->addTag(new Tag('APPEL D’OFFRES'));
        self::assertCount(1, $project->getTags());

        $this->expectException(\InvalidArgumentException::class);
        new Tag('   ');
    }
}
