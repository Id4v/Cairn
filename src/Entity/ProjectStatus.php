<?php

namespace App\Entity;

/**
 * Where a project stands. Independent of archiving (see Project::archive()).
 */
enum ProjectStatus: string
{
    /** Commercial phase: nothing signed yet, a quote may have been sent */
    case Discussion = 'discussion';
    /** Signed, work under way */
    case InProgress = 'in_progress';
    /** Paused, because of the client, the team or an external event */
    case OnHold = 'on_hold';
    /** Finished: no pending request, nothing waiting */
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Discussion => 'En discussion',
            self::InProgress => 'En cours',
            self::OnHold => 'En attente',
            self::Done => 'Terminé',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Discussion => 'lucide:message-circle',
            self::InProgress => 'lucide:circle-play',
            self::OnHold => 'lucide:circle-pause',
            self::Done => 'lucide:circle-check',
        };
    }
}
