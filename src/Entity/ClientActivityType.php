<?php

namespace App\Entity;

/**
 * Business events recorded in a client's history (see App\Doctrine\ClientAuditListener).
 */
enum ClientActivityType: string
{
    /** details: {} */
    case Created = 'created';
    /** details: {from: string, to: string} */
    case Renamed = 'renamed';
    /** details: {from: ClientStatus value, to: ClientStatus value} */
    case StatusChanged = 'status_changed';
    /** details: {fields: list<"email"|"phone"|"website"|"address">} */
    case DetailsUpdated = 'details_updated';
    /** details: {} (the content of the notes is never copied into the history) */
    case NotesUpdated = 'notes_updated';
    /** details: {} */
    case Archived = 'archived';
    /** details: {} */
    case Restored = 'restored';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Client créé',
            self::Renamed => 'Client renommé',
            self::StatusChanged => 'Statut modifié',
            self::DetailsUpdated => 'Coordonnées modifiées',
            self::NotesUpdated => 'Notes modifiées',
            self::Archived => 'Client archivé',
            self::Restored => 'Client désarchivé',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Created => 'lucide:circle-plus',
            self::Renamed => 'lucide:pencil',
            self::StatusChanged => 'lucide:arrow-right-left',
            self::DetailsUpdated => 'lucide:contact',
            self::NotesUpdated => 'lucide:notebook-pen',
            self::Archived => 'lucide:archive',
            self::Restored => 'lucide:archive-restore',
        };
    }
}
