<?php

namespace App\Tests\Doctrine;

use App\Entity\ClientActivityType;
use App\Entity\ContactStatus;
use App\Entity\ProjectActivity;
use App\Entity\ProjectActivityType;
use App\Entity\ProjectStatus;
use App\Entity\User;
use App\Tests\Support\ClientFixturesTrait;
use App\Tests\Support\ProjectFixturesTrait;
use App\Tests\Support\UserFixturesTrait;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class ProjectAuditListenerTest extends KernelTestCase
{
    use ClientFixturesTrait;
    use ProjectFixturesTrait;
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

    public function testCreationFillsTheAuditColumnsAndRecordsTheEventOnBothHistories(): void
    {
        $client = self::persistClient('Acme');
        $this->logIn($this->alice);

        $project = self::persistProject($client, 'Refonte du site');

        self::assertNotNull($project->getCreatedAt());
        self::assertEquals($project->getCreatedAt(), $project->getUpdatedAt());
        self::assertSame($this->alice, $project->getCreatedBy());

        self::assertSame([ProjectActivityType::Created], $this->types($project));
        self::assertSame('alice@example.com', self::projectActivitiesOf($project)[0]->getActorLabel());

        $clientEvent = self::activitiesOf($client)[1];
        self::assertSame(ClientActivityType::ProjectCreated, $clientEvent->getType());
        self::assertSame(['project' => 'Refonte du site'], $clientEvent->getDetails());
    }

    public function testEachChangeBecomesABusinessEvent(): void
    {
        $project = self::persistProject(self::persistClient('Acme'), 'Refonte');
        $bob = self::createActiveUser('bob@example.com');
        $this->logIn($bob);

        $project->setName('Refonte du site')->setStatus(ProjectStatus::InProgress)->setDescription('Nouveau site vitrine.');
        $this->em->flush();

        $activities = self::projectActivitiesOf($project);
        self::assertSame([ProjectActivityType::Created, ProjectActivityType::Renamed, ProjectActivityType::StatusChanged, ProjectActivityType::DescriptionUpdated], $this->types($project));
        self::assertSame(['from' => 'Refonte', 'to' => 'Refonte du site'], $activities[1]->getDetails());
        self::assertSame(['from' => 'discussion', 'to' => 'in_progress'], $activities[2]->getDetails());
        self::assertSame([], $activities[3]->getDetails(), 'The description is not copied into the history.');
        self::assertSame($bob, $project->getUpdatedBy());
    }

    public function testArchiveAndRestoreAreRecordedOnBothHistories(): void
    {
        $client = self::persistClient('Acme');
        $project = self::persistProject($client, 'Refonte');

        $project->archive(new \DateTimeImmutable());
        $this->em->flush();
        $project->restore();
        $this->em->flush();

        self::assertSame([ProjectActivityType::Created, ProjectActivityType::Archived, ProjectActivityType::Restored], $this->types($project));
        self::assertSame(
            [ClientActivityType::Created, ClientActivityType::ProjectCreated, ClientActivityType::ProjectArchived, ClientActivityType::ProjectRestored],
            array_map(static fn ($activity) => $activity->getType(), self::activitiesOf($client)),
        );
    }

    public function testContactChangesAreRecordedOnTheProjectOnly(): void
    {
        $client = self::persistClient('Acme');
        $jeanne = self::persistContact($client, 'Martin', 'Jeanne');
        $paul = self::persistContact($client, 'Bernard', 'Paul');
        $project = self::persistProject($client, 'Refonte');
        $clientHistory = \count(self::activitiesOf($client));
        $updatedAt = $project->getUpdatedAt();
        $this->logIn($this->alice);

        $project->addContact($jeanne)->addContact($paul);
        $this->em->flush();
        $project->setPrimaryContact($jeanne);
        $this->em->flush();
        $project->removeContact($jeanne);
        $this->em->flush();
        $paul->setStatus(ContactStatus::Left);
        $this->em->flush();

        $activities = self::projectActivitiesOf($project);
        self::assertSame([
            ProjectActivityType::Created,
            ProjectActivityType::ContactAdded,
            ProjectActivityType::ContactAdded,
            ProjectActivityType::PrimaryContactChanged,
            ProjectActivityType::PrimaryContactChanged,
            ProjectActivityType::ContactRemoved,
        ], $this->types($project));
        self::assertEqualsCanonicalizing(['Jeanne Martin', 'Paul Bernard'], [$activities[1]->getDetails()['contact'], $activities[2]->getDetails()['contact']]);
        self::assertSame(['from' => null, 'to' => 'Jeanne Martin'], $activities[3]->getDetails());
        self::assertSame(['from' => 'Jeanne Martin', 'to' => null], $activities[4]->getDetails(), 'Removing the primary contact clears it.');
        self::assertSame(['contact' => 'Jeanne Martin'], $activities[5]->getDetails());
        self::assertSame($this->alice, $project->getUpdatedBy());
        self::assertGreaterThanOrEqual($updatedAt, $project->getUpdatedAt());

        // Only the contact's status change, recorded by ClientAuditListener
        self::assertCount($clientHistory + 1, self::activitiesOf($client));
    }

    public function testFlushWithoutChangeRecordsNothing(): void
    {
        $project = self::persistProject(self::persistClient('Acme'), 'Refonte');

        $project->setName('Refonte');
        $this->em->flush();

        self::assertCount(1, self::projectActivitiesOf($project));
    }

    public function testDeletingAProjectDeletesItsHistoryAndLeavesATraceOnTheClient(): void
    {
        $client = self::persistClient('Acme');
        $project = self::persistProject($client, 'Refonte');
        $projectId = $project->getId();

        $client->getProjects()->removeElement($project);
        $this->em->remove($project);
        $this->em->flush();

        self::assertSame([], $this->em->getRepository(ProjectActivity::class)->findBy(['project' => $projectId]));
        $last = self::activitiesOf($client)[2];
        self::assertSame(ClientActivityType::ProjectRemoved, $last->getType());
        self::assertSame(['project' => 'Refonte'], $last->getDetails());
    }

    public function testTheDatabaseRefusesToDeleteAClientWithProjects(): void
    {
        $client = self::persistClient('Acme');
        self::persistProject($client, 'Refonte');

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->em->createQuery('DELETE FROM App\Entity\Client c WHERE c.id = :id')->setParameter('id', $client->getId())->execute();
    }

    /**
     * @return list<ProjectActivityType> oldest first
     */
    private function types(\App\Entity\Project $project): array
    {
        return array_map(static fn (ProjectActivity $activity): ProjectActivityType => $activity->getType(), self::projectActivitiesOf($project));
    }

    private function logIn(User $user): void
    {
        self::getContainer()->get(TokenStorageInterface::class)->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    }
}
