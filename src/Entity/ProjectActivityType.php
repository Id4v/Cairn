<?php

namespace App\Entity;

/**
 * Business events recorded in a project's history (see App\Doctrine\ProjectAuditListener).
 */
enum ProjectActivityType: string
{
    /** details: {} */
    case Created = 'created';
    /** details: {from: string, to: string} */
    case Renamed = 'renamed';
    /** details: {from: ProjectStatus value, to: ProjectStatus value} */
    case StatusChanged = 'status_changed';
    /** details: {} (the description is never copied into the history) */
    case DescriptionUpdated = 'description_updated';
    /** details: {} */
    case Archived = 'archived';
    /** details: {} */
    case Restored = 'restored';
    /** details: {contact: full name} */
    case ContactAdded = 'contact_added';
    /** details: {contact: full name} */
    case ContactRemoved = 'contact_removed';
    /** details: {from: full name|null, to: full name|null} */
    case PrimaryContactChanged = 'primary_contact_changed';
    /** details: {tag: name} */
    case TagAdded = 'tag_added';
    /** details: {tag: name} */
    case TagRemoved = 'tag_removed';
    /** details: {} (the content of a note is never copied into the history) */
    case NoteAdded = 'note_added';
    /** details: {} */
    case NoteUpdated = 'note_updated';
    /** details: {} */
    case NoteRemoved = 'note_removed';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Projet créé',
            self::Renamed => 'Projet renommé',
            self::StatusChanged => 'Statut modifié',
            self::DescriptionUpdated => 'Description modifiée',
            self::Archived => 'Projet archivé',
            self::Restored => 'Projet désarchivé',
            self::ContactAdded => 'Contact ajouté au projet',
            self::ContactRemoved => 'Contact retiré du projet',
            self::PrimaryContactChanged => 'Contact principal modifié',
            self::TagAdded => 'Tag ajouté',
            self::TagRemoved => 'Tag retiré',
            self::NoteAdded => 'Note ajoutée',
            self::NoteUpdated => 'Note modifiée',
            self::NoteRemoved => 'Note supprimée',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Created => 'lucide:circle-plus',
            self::Renamed => 'lucide:pencil',
            self::StatusChanged => 'lucide:arrow-right-left',
            self::DescriptionUpdated => 'lucide:text',
            self::Archived => 'lucide:archive',
            self::Restored => 'lucide:archive-restore',
            self::ContactAdded => 'lucide:user-plus',
            self::ContactRemoved => 'lucide:user-minus',
            self::PrimaryContactChanged => 'lucide:star',
            self::TagAdded => 'lucide:tag',
            self::TagRemoved => 'lucide:tag',
            self::NoteAdded => 'lucide:notebook-pen',
            self::NoteUpdated => 'lucide:pencil-line',
            self::NoteRemoved => 'lucide:trash-2',
        };
    }
}
