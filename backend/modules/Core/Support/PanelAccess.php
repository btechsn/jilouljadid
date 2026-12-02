<?php

declare(strict_types=1);

namespace Modules\Core\Support;

use Modules\Core\Models\User;

/**
 * Accès admin Jiloul Jadid — aligné sur les menus réellement exposés :
 * Administration · Événements · Direct · Réseaux · Communauté · Sections ·
 * Ressources · Annonces · Pages · Paramètres.
 */
final class PanelAccess
{
    public static function allows(string $section): bool
    {
        $user = auth()->user();
        if (!$user instanceof User) {
            return false;
        }

        $roles = $user->activeRoleNames();
        if (in_array('admin', $roles, true)) {
            return true;
        }

        $allowed = match ($section) {
            // Tableau de bord
            'dashboard_activity' => ['coordinator', 'secretary', 'media', 'section_lead'],
            'dashboard_money' => ['coordinator', 'section_lead', 'section_treasurer'],

            // Événements (Imam Day, rencontres…)
            'events' => ['coordinator', 'secretary', 'media'],

            // Direct + réseaux
            'live' => ['coordinator', 'media'],
            'live_setup' => ['coordinator', 'media'],
            'social' => ['coordinator', 'media'],

            // Communauté (messages, galerie, FAQ, dons, partenaires…)
            'community' => ['coordinator', 'secretary', 'media'],

            // Sections régionales
            'dahira_office' => ['coordinator', 'secretary', 'section_lead', 'section_secretary'],
            'dahira_money' => ['coordinator', 'section_lead', 'section_treasurer'],

            // Bibliothèque / médiathèque admin
            'resources' => ['coordinator', 'media'],

            // Annonces bandeau
            'news' => ['coordinator', 'secretary', 'media'],

            // Pages du site + réglages
            'pages' => ['coordinator', 'secretary', 'media'],
            'settings_public' => ['coordinator', 'secretary'],
            'settings_editorial' => ['coordinator', 'media'],
            'newsletter' => ['coordinator', 'secretary', 'media'],

            // Modules hérités non exposés dans le menu JJ (au cas où)
            'education' => ['coordinator'],
            'academics' => ['coordinator'],
            'zawiya' => ['coordinator', 'secretary'], // alias events legacy
            'compliance' => ['coordinator'],

            default => [],
        };

        return array_intersect($roles, $allowed) !== [];
    }

    /**
     * Organisations de section visibles.
     * null = coordination nationale (toutes les sections).
     *
     * @param  list<string>  $roles
     * @return list<string>|null
     */
    public static function dahiraOrganizationIds(array $roles): ?array
    {
        $user = auth()->user();
        if (!$user instanceof User) {
            return [];
        }

        if ($user->hasAnyRole(['admin', 'coordinator', 'secretary'])) {
            return null;
        }

        return $user->memberships()
            ->where('status', 'active')
            ->whereHas('role', fn ($query) => $query->whereIn('name', $roles))
            ->pluck('organization_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
