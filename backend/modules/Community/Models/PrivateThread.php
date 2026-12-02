<?php

declare(strict_types=1);

namespace Modules\Community\Models;

/**
 * Marqueur morph pour les discussions privées (1 à 1).
 * L’identifiant discussable est un ULID de fil ; les participants sont dans discussion_participants.
 */
class PrivateThread
{
    public const MORPH = self::class;
}
