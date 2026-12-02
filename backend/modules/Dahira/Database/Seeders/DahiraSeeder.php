<?php

namespace Modules\Dahira\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Core\Enums\OrganizationType;
use Modules\Core\Models\Organization;
use Modules\Dahira\Models\ContributionPlan;
use Modules\Dahira\Models\DahiraGroup;
use Modules\Dahira\Models\Meeting;

/**
 * Sections du mouvement : section principale Jiloul Jadid + sections régionales.
 */
class DahiraSeeder extends Seeder
{
    public function run(): void
    {
        // Les rôles de section sont gérés par Database\Seeders\RolesSeeder.

        Meeting::query()->delete();
        ContributionPlan::query()->delete();
        DahiraGroup::query()->delete();

        // Purger les anciennes orgs thématiques / dahiras démo (héritage hors JJ)
        $obsolete = Organization::query()
            ->whereIn('slug', [
                'section-jeunesse',
                'section-transmission',
                'section-service',
                'section-unite',
                'dahira-jeunes',
                'dahira-femmes',
                'dahira-jiloul-jadid',
            ])
            ->get();
        foreach ($obsolete as $organization) {
            DahiraGroup::query()->where('organization_id', $organization->id)->delete();
            \Modules\Core\Models\Membership::query()->where('organization_id', $organization->id)->delete();
            $organization->delete();
        }

        $sections = array_merge(
            [[
                'slug' => 'section-jiloul-jadid',
                'city' => 'Dakar',
                'name' => [
                    'fr' => 'Section Jiloul Jadid',
                    'en' => 'Jiloul Jadid Section',
                    'ar' => 'قسم جيلول جديد',
                ],
                'description' => [
                    'fr' => 'Section principale du mouvement Jiloul Jadid — coordination nationale.',
                    'en' => 'Main section of the Jiloul Jadid movement — national coordination.',
                    'ar' => 'القسم الرئيسي لحركة جيلول جديد — التنسيق الوطني.',
                ],
            ]],
            array_map(static function (array $region): array {
                $fr = $region['fr'];
                $en = $region['en'];
                $ar = $region['ar'];
                $slug = 'section-'.str($region['slug'])->slug()->toString();

                return [
                    'slug' => $slug,
                    'city' => $fr,
                    'name' => [
                        'fr' => 'Section '.$fr,
                        'en' => $en.' Section',
                        'ar' => 'قسم '.$ar,
                    ],
                    'description' => [
                        'fr' => 'Section régionale de Jiloul Jadid — '.$fr.'.',
                        'en' => 'Regional section of Jiloul Jadid — '.$en.'.',
                        'ar' => 'القسم الإقليمي لجيلول جديد — '.$ar.'.',
                    ],
                ];
            }, [
                ['slug' => 'dakar', 'fr' => 'Dakar', 'en' => 'Dakar', 'ar' => 'داكار'],
                ['slug' => 'thies', 'fr' => 'Thiès', 'en' => 'Thiès', 'ar' => 'تييس'],
                ['slug' => 'diourbel', 'fr' => 'Diourbel', 'en' => 'Diourbel', 'ar' => 'ديوربل'],
                ['slug' => 'fatick', 'fr' => 'Fatick', 'en' => 'Fatick', 'ar' => 'فاتيك'],
                ['slug' => 'kaolack', 'fr' => 'Kaolack', 'en' => 'Kaolack', 'ar' => 'كولخ'],
                ['slug' => 'kaffrine', 'fr' => 'Kaffrine', 'en' => 'Kaffrine', 'ar' => 'كافرين'],
                ['slug' => 'kolda', 'fr' => 'Kolda', 'en' => 'Kolda', 'ar' => 'كولدا'],
                ['slug' => 'louga', 'fr' => 'Louga', 'en' => 'Louga', 'ar' => 'لوغا'],
                ['slug' => 'matam', 'fr' => 'Matam', 'en' => 'Matam', 'ar' => 'ماتام'],
                ['slug' => 'saint-louis', 'fr' => 'Saint-Louis', 'en' => 'Saint-Louis', 'ar' => 'سان لويس'],
                ['slug' => 'sedhiou', 'fr' => 'Sédhiou', 'en' => 'Sédhiou', 'ar' => 'سيديو'],
                ['slug' => 'tambacounda', 'fr' => 'Tambacounda', 'en' => 'Tambacounda', 'ar' => 'تامباكوندا'],
                ['slug' => 'kedougou', 'fr' => 'Kédougou', 'en' => 'Kédougou', 'ar' => 'كيدوغو'],
                ['slug' => 'ziguinchor', 'fr' => 'Ziguinchor', 'en' => 'Ziguinchor', 'ar' => 'زيغينشور'],
            ])
        );

        foreach ($sections as $section) {
            $organization = Organization::query()->firstOrNew(['slug' => $section['slug']]);
            $organization->type = OrganizationType::DAHIRA;
            $organization->country = 'SN';
            $organization->city = $section['city'];
            $organization->is_active = true;
            $organization->setTranslations('name', $section['name']);
            $organization->save();

            DahiraGroup::updateOrCreate(
                ['organization_id' => $organization->id],
                [
                    'name_i18n' => $section['name'],
                    'description_i18n' => $section['description'],
                    'meeting_weekday' => null,
                    'meeting_time' => null,
                    'location' => $section['city'],
                    'is_active' => true,
                ]
            );
        }

        $this->command?->info('✅ Sections Jiloul Jadid + régions du Sénégal.');
    }
}
