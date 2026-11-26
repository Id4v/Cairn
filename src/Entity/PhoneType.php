<?php

namespace App\Entity;

enum PhoneType: string
{
    case Mobile = 'mobile';
    case Direct = 'direct';
    case Switchboard = 'switchboard';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Mobile => 'Mobile',
            self::Direct => 'Fixe / ligne directe',
            self::Switchboard => 'Standard',
            self::Other => 'Autre',
        };
    }
}
