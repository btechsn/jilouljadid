<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Role;

/**
 * Rôles Jiloul Jadid — menus admin / dashboard compte.
 *
 * admin            → tout
 * coordinator      → Événements, Direct, Réseaux, Communauté, Sections, Ressources, Annonces, Pages, Paramètres
 * secretary        → Événements, Communauté, Sections (bureau), Annonces, Pages, Paramètres publics
 * media            → Direct, Réseaux, Communauté (galerie), Ressources, Annonces, Pages éditoriales
 * section_lead     → Sections (sa section) + cotisations
 * section_secretary→ Demandes d’adhésion / réunions de sa section
 * section_treasurer→ Cotisations / caisse de sa section
 * section_member   → Pas d’admin ; compte : profil, notifications, ma section
 */
class RolesSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            'admin' => [
                'display_name' => 'Administrateur',
                'description' => 'Accès total à l’administration Jiloul Jadid.',
            ],
            'coordinator' => [
                'display_name' => 'Coordinateur national',
                'description' => 'Pilotage national : événements, diffusion, communauté, sections, contenu.',
            ],
            'secretary' => [
                'display_name' => 'Secrétaire général',
                'description' => 'Secrétariat : événements, communauté, adhésions de sections, pages.',
            ],
            'media' => [
                'display_name' => 'Communication & médias',
                'description' => 'Directs, réseaux sociaux, médiathèque / bibliothèque, annonces.',
            ],
            'section_lead' => [
                'display_name' => 'Responsable de section',
                'description' => 'Gère sa section régionale (adhésions, réunions, cotisations).',
            ],
            'section_secretary' => [
                'display_name' => 'Secrétaire de section',
                'description' => 'Demandes d’adhésion et vie de bureau de sa section.',
            ],
            'section_treasurer' => [
                'display_name' => 'Trésorier de section',
                'description' => 'Cotisations et caisse de sa section.',
            ],
            'section_member' => [
                'display_name' => 'Membre de section',
                'description' => 'Membre accepté : compte (profil, notifications, ma section, discussions).',
            ],
        ];

        foreach ($roles as $name => $meta) {
            Role::query()->updateOrCreate(
                ['name' => $name],
                [
                    'display_name' => $meta['display_name'],
                    'description' => $meta['description'],
                    'is_system' => true,
                ],
            );
        }

        $aliases = [
            'director' => 'coordinator',
            'teacher' => 'media',
            'academic_admin' => 'coordinator',
            'zawiya' => 'secretary',
            'dahira_muqaddam' => 'section_lead',
            'dahira_secretary' => 'section_secretary',
            'dahira_treasurer' => 'section_treasurer',
            'dahira_member' => 'section_member',
        ];

        foreach ($aliases as $old => $new) {
            $oldRole = Role::query()->where('name', $old)->first();
            $newRole = Role::query()->where('name', $new)->first();
            if (! $oldRole || ! $newRole || $oldRole->id === $newRole->id) {
                continue;
            }

            DB::table('memberships')
                ->where('role_id', $oldRole->id)
                ->update(['role_id' => $newRole->id]);

            $oldPerms = DB::table('role_permission')->where('role_id', $oldRole->id)->pluck('permission_id');
            foreach ($oldPerms as $permissionId) {
                DB::table('role_permission')->insertOrIgnore([
                    'role_id' => $newRole->id,
                    'permission_id' => $permissionId,
                ]);
            }
            DB::table('role_permission')->where('role_id', $oldRole->id)->delete();
            $oldRole->delete();
        }

        $dupes = DB::table('memberships')
            ->select('user_id', 'organization_id', 'role_id', DB::raw('MIN(id) as keep_id'), DB::raw('COUNT(*) as c'))
            ->groupBy('user_id', 'organization_id', 'role_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($dupes as $dupe) {
            DB::table('memberships')
                ->where('user_id', $dupe->user_id)
                ->where('organization_id', $dupe->organization_id)
                ->where('role_id', $dupe->role_id)
                ->where('id', '!=', $dupe->keep_id)
                ->delete();
        }

        // Supprimer tout rôle hors catalogue JJ
        Role::query()->whereNotIn('name', array_keys($roles))->where('is_system', true)->delete();

        $this->command?->info('   '.count($roles).' rôles Jiloul Jadid prêts.');
    }
}
