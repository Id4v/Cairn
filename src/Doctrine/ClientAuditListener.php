<?php

namespace App\Doctrine;

use App\Entity\Client;
use App\Entity\ClientActivity;
use App\Entity\ClientActivityType;
use App\Entity\Contact;
use App\Entity\ContactPhone;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\UnitOfWork;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;

/**
 * Audits clients and their contacts whatever the code path that saves them (controller, command,
 * fixtures): fills in the client's created/updated at/by columns and turns each change set into
 * business events of the client's history (ClientActivity), in the same transaction as the change.
 *
 * The author is the logged-in user, or nobody outside a request (console command).
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class ClientAuditListener
{
    /** Client fields grouped under a single "details updated" event, by change set key prefix */
    private const array CLIENT_DETAIL_FIELDS = ['email' => 'email', 'phone' => 'phone', 'website' => 'website', 'address.' => 'address'];

    /** Contact fields grouped under a single "contact updated" event (the status has its own event) */
    private const array CONTACT_FIELDS = ['firstName' => 'name', 'lastName' => 'name', 'jobTitle' => 'jobTitle', 'email' => 'email'];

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

        /** @var array<int, Contact> $addedContacts */
        $addedContacts = [];
        /** @var array<int, Contact> $removedContacts */
        $removedContacts = [];
        /** @var array<int, array{Contact, array<string, string>}> $updatedContacts changed fields by contact */
        $updatedContacts = [];
        /** @var array<int, array{Contact, array{mixed, mixed}}> $contactStatusChanges */
        $contactStatusChanges = [];

        $touch = static function (?Contact $contact, string $field) use (&$updatedContacts): void {
            if ($contact !== null) {
                $updatedContacts[spl_object_id($contact)][0] = $contact;
                $updatedContacts[spl_object_id($contact)][1][$field] = $field;
            }
        };

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof Client) {
                $entity->markCreated($now, $this->actor($em));
                $uow->recomputeSingleEntityChangeSet($em->getClassMetadata(Client::class), $entity);
                $this->record($em, new ClientActivity($entity, ClientActivityType::Created, $now, $this->actor($em)));
            } elseif ($entity instanceof Contact) {
                $addedContacts[spl_object_id($entity)] = $entity;
            } elseif ($entity instanceof ContactPhone) {
                $touch($entity->getContact(), 'phones');
            }
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof Client) {
                // Only field changes ([old, new] pairs) matter, not the contacts collection
                $events = $this->clientEvents(array_filter($uow->getEntityChangeSet($entity), is_array(...)));
                if ($events !== []) {
                    $this->touchClient($em, $uow, $entity, $now);
                    foreach ($events as [$type, $details]) {
                        $this->record($em, new ClientActivity($entity, $type, $now, $this->actor($em), $details));
                    }
                }
            } elseif ($entity instanceof Contact) {
                $changeSet = array_filter($uow->getEntityChangeSet($entity), is_array(...));
                foreach (array_intersect_key(self::CONTACT_FIELDS, $changeSet) as $field) {
                    $touch($entity, $field);
                }
                if (isset($changeSet['status'])) {
                    $contactStatusChanges[spl_object_id($entity)] = [$entity, $changeSet['status']];
                }
            } elseif ($entity instanceof ContactPhone) {
                $touch($entity->getContact(), 'phones');
            }
        }

        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            if ($entity instanceof Contact) {
                $removedContacts[spl_object_id($entity)] = $entity;
            } elseif ($entity instanceof ContactPhone) {
                $touch($entity->getContact(), 'phones');
            }
        }

        foreach ($addedContacts as $contact) {
            $this->recordContactEvent($em, $uow, $contact, ClientActivityType::ContactAdded, $now);
        }

        foreach ($contactStatusChanges as $id => [$contact, [$from, $to]]) {
            if (!isset($removedContacts[$id])) {
                $this->recordContactEvent($em, $uow, $contact, ClientActivityType::ContactStatusChanged, $now, [
                    'from' => $from instanceof \BackedEnum ? $from->value : $from,
                    'to' => $to instanceof \BackedEnum ? $to->value : $to,
                ]);
            }
        }

        // A new or deleted contact already says it all: its own phone numbers are not "changes"
        foreach (array_diff_key($updatedContacts, $addedContacts, $removedContacts) as [$contact, $fields]) {
            // In the order of the form, whatever the order of the change sets
            $fields = array_values(array_intersect(['name', 'jobTitle', 'email', 'phones'], $fields));
            $this->recordContactEvent($em, $uow, $contact, ClientActivityType::ContactUpdated, $now, ['fields' => $fields]);
        }

        foreach ($removedContacts as $contact) {
            $this->recordContactEvent($em, $uow, $contact, ClientActivityType::ContactRemoved, $now);
        }
    }

    /**
     * @param array<string, array{mixed, mixed}> $changeSet
     *
     * @return list<array{ClientActivityType, array<string, mixed>}>
     */
    private function clientEvents(array $changeSet): array
    {
        $events = [];

        if (isset($changeSet['name'])) {
            $events[] = [ClientActivityType::Renamed, ['from' => $changeSet['name'][0], 'to' => $changeSet['name'][1]]];
        }

        if (isset($changeSet['status'])) {
            [$from, $to] = $changeSet['status'];
            $events[] = [ClientActivityType::StatusChanged, [
                'from' => $from instanceof \BackedEnum ? $from->value : $from,
                'to' => $to instanceof \BackedEnum ? $to->value : $to,
            ]];
        }

        $fields = [];
        foreach (array_keys($changeSet) as $key) {
            foreach (self::CLIENT_DETAIL_FIELDS as $prefix => $field) {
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

        if (\array_key_exists('primaryContact', $changeSet)) {
            [$from, $to] = $changeSet['primaryContact'];
            $events[] = [ClientActivityType::PrimaryContactChanged, [
                'from' => $from instanceof Contact ? $from->getFullName() : null,
                'to' => $to instanceof Contact ? $to->getFullName() : null,
            ]];
        }

        if (isset($changeSet['archivedAt'])) {
            $events[] = [$changeSet['archivedAt'][1] === null ? ClientActivityType::Restored : ClientActivityType::Archived, []];
        }

        return $events;
    }

    /**
     * Records a contact event in its client's history, and marks the client as updated.
     *
     * @param array<string, mixed> $details
     */
    private function recordContactEvent(EntityManagerInterface $em, UnitOfWork $uow, Contact $contact, ClientActivityType $type, \DateTimeImmutable $now, array $details = []): void
    {
        $client = $contact->getClient();
        // A client deleted in the same flush takes its history with it
        if ($uow->isScheduledForDelete($client)) {
            return;
        }

        $this->touchClient($em, $uow, $client, $now);
        $this->record($em, new ClientActivity($client, $type, $now, $this->actor($em), ['contact' => $contact->getFullName()] + $details));
    }

    /**
     * Moves the client's "updated at/by" forward, unless it is being created in this flush.
     */
    private function touchClient(EntityManagerInterface $em, UnitOfWork $uow, Client $client, \DateTimeImmutable $now): void
    {
        if ($uow->isScheduledForInsert($client)) {
            return;
        }

        $client->markUpdated($now, $this->actor($em));
        $uow->recomputeSingleEntityChangeSet($em->getClassMetadata(Client::class), $client);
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
