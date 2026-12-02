<?php

namespace Modules\Dahira\Services;

/**
 * Rôles de bureau pour les sections régionales Jiloul Jadid.
 */
final class DahiraAccess
{
    public const OFFICER_ROLES = ['section_lead', 'section_secretary'];

    public const TREASURER_ROLES = ['section_lead', 'section_treasurer'];

    public const PAYMENT_RECORDER_ROLES = ['section_lead', 'section_treasurer', 'section_secretary'];
}
