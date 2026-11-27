<?php

namespace App\Doctrine;

use App\Entity\ClientActivity;
use App\Entity\ClientActivityType;
use App\Entity\Contact;
use App\Entity\Project;
use App\Entity\ProjectActivity;
use App\Entity\ProjectActivityType;
use App\Entity\ProjectNote;
use App\Entity\Tag;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\UnitOfWork;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;

/**
 * Audits projects whatever the code path that saves them (controller, command, fixtures): fills in
 * the project's created/updated at/by columns and turns each change set into business events of the
 * project's history (ProjectActivity), in the same transaction as the change.
 *
 * Notes (ProjectNote) get the same audit columns; adding, editing or deleting one is recorded in the
 * project's history, without its content.
 *
 * The client's history (ClientActivity) also records when one of its projects is created, archived,
 * restored or deleted; other project changes do not touch the client.
 *
 * The author is the logged-in user, or nobody outside a request (console command).
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class ProjectAuditListener
{
    private ?User $actor = null;
    private bool $actorResolved = false;

    public function __construct(
        private readonly Security $security,
        private readonly ClockInterface $clock,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $now = $this->clock->now();
        $this->actorResolved = false;

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof Project) {
                $entity->markCreated($now, $this->actor($em));
                $uow->recomputeSingleEntityChangeSet($em->getClassMetadata(Project::class), $entity);
                $this->record($em, new ProjectActivity($entity, ProjectActivityType::Created, $now, $this->actor($em)));
                $this->recordOnClient($em, $uow, $entity, ClientActivityType::ProjectCreated, $now);
            } elseif ($entity instanceof ProjectNote) {
                $entity->markCreated($now, $this->actor($em));
                $uow->recomputeSingleEntityChangeSet($em->getClassMetadata(ProjectNote::class), $entity);
                $this->recordAll($em, $uow, $entity->getProject(), [[ProjectActivityType::NoteAdded, []]], $now);
            }
        }

        // Tags are recorded with the contact additions. Contacts are added and removed one by one (Project::addContact() / removeContact()), never
        // cleared. Additions are recorded before the field changes and removals after, so that "added,
        // then made primary" and "no longer primary, then removed" read in that order.
        /** @var list<array{Project, list<array{ProjectActivityType, array<string, mixed>}>}> $removals */
        $removals = [];
        foreach ($uow->getScheduledCollectionUpdates() as $collection) {
            $project = $collection->getOwner();
            if (!$project instanceof Project || $uow->isScheduledForInsert($project) || $uow->isScheduledForDelete($project)) {
                continue;
            }

            if ($collection->getMapping()->fieldName === 'contacts') {
                $this->recordAll($em, $uow, $project, $this->contactEvents($collection->getInsertDiff(), ProjectActivityType::ContactAdded), $now);
                $removals[] = [$project, $this->contactEvents($collection->getDeleteDiff(), ProjectActivityType::ContactRemoved)];
            } elseif ($collection->getMapping()->fieldName === 'tags') {
                $this->recordAll($em, $uow, $project, [
                    ...$this->tagEvents($collection->getInsertDiff(), ProjectActivityType::TagAdded),
                    ...$this->tagEvents($collection->getDeleteDiff(), ProjectActivityType::TagRemoved),
                ], $now);
            }
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof Project) {
                // Only field changes ([old, new] pairs) matter here; contacts are collection updates
                $changeSet = array_filter($uow->getEntityChangeSet($entity), is_array(...));
                $this->recordAll($em, $uow, $entity, $this->projectEvents($changeSet), $now);

                if (isset($changeSet['archivedAt'])) {
                    $this->recordOnClient($em, $uow, $entity, $changeSet['archivedAt'][1] === null ? ClientActivityType::ProjectRestored : ClientActivityType::ProjectArchived, $now);
                }
            } elseif ($entity instanceof ProjectNote && isset($uow->getEntityChangeSet($entity)['content'])) {
                $entity->markUpdated($now, $this->actor($em));
                $uow->recomputeSingleEntityChangeSet($em->getClassMetadata(ProjectNote::class), $entity);
                $this->recordAll($em, $uow, $entity->getProject(), [[ProjectActivityType::NoteUpdated, []]], $now);
            }
        }

        foreach ($removals as [$project, $events]) {
            $this->recordAll($em, $uow, $project, $events, $now);
        }

        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            if ($entity instanceof Project) {
                $this->recordOnClient($em, $uow, $entity, ClientActivityType::ProjectRemoved, $now);
            } elseif ($entity instanceof ProjectNote && !$uow->isScheduledForDelete($entity->getProject())) {
                $this->recordAll($em, $uow, $entity->getProject(), [[ProjectActivityType::NoteRemoved, []]], $now);
            }
        }
    }

    /**
     * @param array<string, array{mixed, mixed}> $changeSet
     *
     * @return list<array{ProjectActivityType, array<string, mixed>}>
     */
    private function projectEvents(array $changeSet): array
    {
        $events = [];

        if (isset($changeSet['name'])) {
            $events[] = [ProjectActivityType::Renamed, ['from' => $changeSet['name'][0], 'to' => $changeSet['name'][1]]];
        }

        if (isset($changeSet['status'])) {
            [$from, $to] = $changeSet['status'];
            $events[] = [ProjectActivityType::StatusChanged, [
                'from' => $from instanceof \BackedEnum ? $from->value : $from,
                'to' => $to instanceof \BackedEnum ? $to->value : $to,
            ]];
        }

        if (isset($changeSet['description'])) {
            $events[] = [ProjectActivityType::DescriptionUpdated, []];
        }

        if (\array_key_exists('primaryContact', $changeSet)) {
            [$from, $to] = $changeSet['primaryContact'];
            $events[] = [ProjectActivityType::PrimaryContactChanged, [
                'from' => $from instanceof Contact ? $from->getFullName() : null,
                'to' => $to instanceof Contact ? $to->getFullName() : null,
            ]];
        }

        if (isset($changeSet['archivedAt'])) {
            $events[] = [$changeSet['archivedAt'][1] === null ? ProjectActivityType::Restored : ProjectActivityType::Archived, []];
        }

        return $events;
    }

    /**
     * @param array<array-key, object> $contacts
     *
     * @return list<array{ProjectActivityType, array<string, mixed>}>
     */
    private function contactEvents(array $contacts, ProjectActivityType $type): array
    {
        $events = [];
        foreach ($contacts as $contact) {
            if ($contact instanceof Contact) {
                $events[] = [$type, ['contact' => $contact->getFullName()]];
            }
        }

        return $events;
    }

    /**
     * @param array<array-key, object> $tags
     *
     * @return list<array{ProjectActivityType, array<string, mixed>}>
     */
    private function tagEvents(array $tags, ProjectActivityType $type): array
    {
        $events = [];
        foreach ($tags as $tag) {
            if ($tag instanceof Tag) {
                $events[] = [$type, ['tag' => $tag->getName()]];
            }
        }

        return $events;
    }

    /**
     * Records the events in the project's history and marks the project as updated.
     *
     * @param list<array{ProjectActivityType, array<string, mixed>}> $events
     */
    private function recordAll(EntityManagerInterface $em, UnitOfWork $uow, Project $project, array $events, \DateTimeImmutable $now): void
    {
        if ($events === []) {
            return;
        }

        $this->touchProject($em, $uow, $project, $now);
        foreach ($events as [$type, $details]) {
            $this->record($em, new ProjectActivity($project, $type, $now, $this->actor($em), $details));
        }
    }

    /**
     * Records a project event in its client's history, unless the client goes in the same flush.
     */
    private function recordOnClient(EntityManagerInterface $em, UnitOfWork $uow, Project $project, ClientActivityType $type, \DateTimeImmutable $now): void
    {
        if ($uow->isScheduledForDelete($project->getClient())) {
            return;
        }

        $this->record($em, new ClientActivity($project->getClient(), $type, $now, $this->actor($em), ['project' => $project->getName()]));
    }

    /**
     * Moves the project's "updated at/by" forward, unless it is being created in this flush.
     */
    private function touchProject(EntityManagerInterface $em, UnitOfWork $uow, Project $project, \DateTimeImmutable $now): void
    {
        if ($uow->isScheduledForInsert($project)) {
            return;
        }

        $project->markUpdated($now, $this->actor($em));
        $uow->recomputeSingleEntityChangeSet($em->getClassMetadata(Project::class), $project);
    }

    private function record(EntityManagerInterface $em, ClientActivity|ProjectActivity $activity): void
    {
        $em->persist($activity);
        $em->getUnitOfWork()->computeChangeSet($em->getClassMetadata($activity::class), $activity);
    }

    /**
     * The logged-in user, as an entity managed by this entity manager (required to store the relation).
     */
    private function actor(EntityManagerInterface $em): ?User
    {
        if (!$this->actorResolved) {
            $user = $this->security->getUser();
            $this->actor = $user instanceof User && $user->getId() !== null
                ? ($em->contains($user) ? $user : $em->getReference(User::class, $user->getId()))
                : null;
            $this->actorResolved = true;
        }

        return $this->actor;
    }
}
