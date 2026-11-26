<?php

namespace App\Doctrine;

use App\Entity\Client;
use App\Entity\ClientActivity;
use App\Entity\ClientActivityType;
use App\Entity\ClientStatus;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;

/**
 * Audits clients whatever the code path that saves them (controller, command, fixtures):
 * fills in the created/updated at/by columns and turns each change set into business events
 * of the client's history (ClientActivity), in the same transaction as the change itself.
 *
 * The author is the logged-in user, or nobody outside a request (console command).
 */
#[AsDoctrineListener(event: Events::onFlush)]
final readonly class ClientAuditListener
{
    /** Client fields grouped under a single "details updated" event, by change set key prefix */
    private const array DETAIL_FIELDS = ['email' => 'email', 'phone' => 'phone', 'website' => 'website', 'address.' => 'address'];

    public function __construct(
        private Security $security,
        private ClockInterface $clock,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $now = $this->clock->now();
        $actor = null;
        $actorResolved = false;

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if (!$entity instanceof Client) {
                continue;
            }
            if (!$actorResolved) {
                [$actor, $actorResolved] = [$this->actor($em), true];
            }

            $entity->markCreated($now, $actor);
            $uow->recomputeSingleEntityChangeSet($em->getClassMetadata(Client::class), $entity);
            $this->record($em, new ClientActivity($entity, ClientActivityType::Created, $now, $actor));
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if (!$entity instanceof Client) {
                continue;
            }
            if (!$actorResolved) {
                [$actor, $actorResolved] = [$this->actor($em), true];
            }

            // Clients have no collection: only field changes ([old, new] pairs) matter
            $events = $this->events(array_filter($uow->getEntityChangeSet($entity), is_array(...)));
            if ($events === []) {
                continue;
            }

            $entity->markUpdated($now, $actor);
            $uow->recomputeSingleEntityChangeSet($em->getClassMetadata(Client::class), $entity);
            foreach ($events as [$type, $details]) {
                $this->record($em, new ClientActivity($entity, $type, $now, $actor, $details));
            }
        }
    }

    /**
     * @param array<string, array{mixed, mixed}> $changeSet
     *
     * @return list<array{ClientActivityType, array<string, mixed>}>
     */
    private function events(array $changeSet): array
    {
        $events = [];

        if (isset($changeSet['name'])) {
            $events[] = [ClientActivityType::Renamed, ['from' => $changeSet['name'][0], 'to' => $changeSet['name'][1]]];
        }

        if (isset($changeSet['status'])) {
            [$from, $to] = $changeSet['status'];
            $events[] = [ClientActivityType::StatusChanged, [
                'from' => $from instanceof ClientStatus ? $from->value : $from,
                'to' => $to instanceof ClientStatus ? $to->value : $to,
            ]];
        }

        $fields = [];
        foreach (array_keys($changeSet) as $key) {
            foreach (self::DETAIL_FIELDS as $prefix => $field) {
                if ($key === $prefix || (str_ends_with($prefix, '.') && str_starts_with($key, $prefix))) {
                    $fields[$field] = $field;
                }
            }
        }
        if ($fields !== []) {
            $events[] = [ClientActivityType::DetailsUpdated, ['fields' => array_values($fields)]];
        }

        if (isset($changeSet['notes'])) {
            $events[] = [ClientActivityType::NotesUpdated, []];
        }

        if (isset($changeSet['archivedAt'])) {
            $events[] = [$changeSet['archivedAt'][1] === null ? ClientActivityType::Restored : ClientActivityType::Archived, []];
        }

        return $events;
    }

    private function record(EntityManagerInterface $em, ClientActivity $activity): void
    {
        $em->persist($activity);
        $em->getUnitOfWork()->computeChangeSet($em->getClassMetadata(ClientActivity::class), $activity);
    }

    /**
     * The logged-in user, as an entity managed by this entity manager (required to store the relation).
     */
    private function actor(EntityManagerInterface $em): ?User
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || $user->getId() === null) {
            return null;
        }

        return $em->contains($user) ? $user : $em->getReference(User::class, $user->getId());
    }
}
