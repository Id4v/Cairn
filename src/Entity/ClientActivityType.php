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
    /** details: {contact: full name} */
    case ContactAdded = 'contact_added';
    /** details: {contact: full name, fields: list<"name"|"jobTitle"|"email"|"phones">} */
    case ContactUpdated = 'contact_updated';
    /** details: {contact: full name, from: ContactStatus value, to: ContactStatus value} */
    case ContactStatusChanged = 'contact_status_changed';
    /** details: {contact: full name at the time of deletion} */
    case ContactRemoved = 'contact_removed';
    /** details: {from: full name|null, to: full name|null} */
    case PrimaryContactChanged = 'primary_contact_changed';
    /** details: {project: name} (the project's own history has the rest) */
    case ProjectCreated = 'project_created';
    /** details: {project: name} */
    case ProjectArchived = 'project_archived';
    /** details: {project: name} */
    case ProjectRestored = 'project_restored';
    /** details: {project: name at the time of deletion} */
    case ProjectRemoved = 'project_removed';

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
            self::ContactAdded => 'Contact ajouté',
            self::ContactUpdated => 'Contact modifié',
            self::ContactStatusChanged => 'Statut d’un contact modifié',
            self::ContactRemoved => 'Contact supprimé',
            self::PrimaryContactChanged => 'Contact principal modifié',
            self::ProjectCreated => 'Projet créé',
            self::ProjectArchived => 'Projet archivé',
            self::ProjectRestored => 'Projet désarchivé',
            self::ProjectRemoved => 'Projet supprimé',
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
            self::ContactAdded => 'lucide:user-plus',
            self::ContactUpdated => 'lucide:user-pen',
            self::ContactStatusChanged => 'lucide:user-cog',
            self::ContactRemoved => 'lucide:user-minus',
            self::PrimaryContactChanged => 'lucide:star',
            self::ProjectCreated => 'lucide:folder-plus',
            self::ProjectArchived => 'lucide:archive',
            self::ProjectRestored => 'lucide:archive-restore',
            self::ProjectRemoved => 'lucide:folder-x',
        };
    }
}
