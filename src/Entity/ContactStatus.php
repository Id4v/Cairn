<?php

namespace App\Entity;

/**
 * Whether a contact still works at the client. A contact who left stays on the client, for the record.
 */
enum ContactStatus: string
{
    case Active = 'active';
    case Left = 'left';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'En poste',
            self::Left => 'A quitté l’entreprise',
        };
    }
}
