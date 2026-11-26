<?php

namespace App\Entity;

/**
 * Commercial status of a client. Archiving is separate (Client::$archivedAt): an archived client keeps its status.
 */
enum ClientStatus: string
{
    case Prospect = 'prospect';
    case Client = 'client';

    public function label(): string
    {
        return match ($this) {
            self::Prospect => 'Prospect',
            self::Client => 'Client',
        };
    }
}
