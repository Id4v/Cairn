<?php

namespace App\Entity;

enum UserStatus: string
{
    case Active = 'active';
    case Invited = 'invited';
    case InvitationExpired = 'invitation_expired';
    case Disabled = 'disabled';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Actif',
            self::Invited => 'Invitation envoyée',
            self::InvitationExpired => 'Invitation expirée',
            self::Disabled => 'Désactivé',
        };
    }
}
