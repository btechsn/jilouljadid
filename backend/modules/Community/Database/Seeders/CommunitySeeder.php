<?php

namespace Modules\Community\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Community\Models\CommunityEvent;
use Modules\Community\Models\Partner;
use Modules\Community\Models\Question;
use Modules\Community\Models\Testimonial;
use Modules\Core\Enums\OrganizationType;
use Modules\Core\Models\Organization;
use Modules\Core\Models\User;
use Modules\Dahira\Models\DahiraGroup;

class CommunitySeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@jilouljadid.com')->first()
            ?? User::query()->where('email', 'admin@jilouljadid.com')->first()
            ?? User::query()->first();

        if (!$admin) {
            $this->command?->warn('Aucun utilisateur pour CommunitySeeder.');

            return;
        }

        CommunityEvent::query()->delete();

        $questions = [
            [
                'slug_key' => 'rejoindre-section',
                'question_i18n' => [
                    'fr' => 'Comment rejoindre une section du mouvement ?',
                    'en' => 'How do I join a section of the movement?',
                    'ar' => 'كيف أنضم إلى قسم من الحركة؟',
                ],
                'answer_i18n' => [
                    'fr' => 'Rendez-vous sur la page Communauté, choisissez la section principale Jiloul Jadid ou une section régionale (Dakar, Thiès, etc.) et envoyez votre demande.',
                    'en' => 'Go to the Community page, choose the main Jiloul Jadid section or a regional section (Dakar, Thiès, etc.) and send your request.',
                    'ar' => 'اذهب إلى صفحة الجماعة، اختر قسم جيلول جديد الرئيسي أو قسماً إقليمياً (داكار، تييس…) وأرسل طلبك.',
                ],
                'topics' => ['sections', 'communaute'],
            ],
            [
                'slug_key' => 'imam-day',
                'question_i18n' => [
                    'fr' => 'Quand a lieu l’Imam Day ?',
                    'en' => 'When is Imam Day?',
                    'ar' => 'متى يوم الإمام؟',
                ],
                'answer_i18n' => [
                    'fr' => 'Le 24 janvier 2027 à l’Hôtel King Fahd Palace, Dakar. Les détails sont sur la page Événements.',
                    'en' => '24 January 2027 at the King Fahd Palace Hotel, Dakar. Details are on the Events page.',
                    'ar' => '24 يناير 2027 بفندق قصر الملك فهد في دكار. التفاصيل في صفحة الفعاليات.',
                ],
                'topics' => ['evenements'],
            ],
            [
                'slug_key' => 'soutien',
                'question_i18n' => [
                    'fr' => 'Comment soutenir Jiloul Jadid ?',
                    'en' => 'How can I support Jiloul Jadid?',
                    'ar' => 'كيف أدعم الجيل الجديد؟',
                ],
                'answer_i18n' => [
                    'fr' => 'Via la page Soutien : Wave, Orange Money, Stripe ou PayPal selon votre situation.',
                    'en' => 'Via the Support page: Wave, Orange Money, Stripe or PayPal as available.',
                    'ar' => 'عبر صفحة الدعم: Wave أو Orange Money أو Stripe أو PayPal.',
                ],
                'topics' => ['soutien'],
            ],
        ];

        foreach ($questions as $index => $item) {
            $existing = Question::query()
                ->where('asker_id', $admin->id)
                ->where('question_i18n->fr', $item['question_i18n']['fr'])
                ->first();

            $recentAt = now()->subDays($index)->subHours($index);
            $payload = [
                'asker_id' => $admin->id,
                'teacher_id' => $admin->id,
                'question_i18n' => $item['question_i18n'],
                'answer_i18n' => $item['answer_i18n'],
                'topics' => $item['topics'],
                'status' => 'published',
                'is_public' => true,
                'answered_at' => $recentAt,
            ];

            if ($existing) {
                $existing->update($payload);
                $existing->created_at = $recentAt;
                $existing->save();
            } else {
                $created = Question::create($payload);
                $created->created_at = $recentAt;
                $created->save();
            }
        }

        Testimonial::query()->delete();

        foreach ([
            [
                'author_name' => 'Babacar Seck',
                'relation' => 'Membre',
                'content_i18n' => [
                    'fr' => 'Jiloul Jadid m’a donné un cadre clair pour servir la jeunesse et rester fidèle à la voie.',
                    'en' => 'Jiloul Jadid gave me a clear framework to serve the youth and stay true to the path.',
                    'ar' => 'منحني جيلول جديد إطاراً واضحاً لخدمة الشباب والثبات على الطريق.',
                ],
            ],
            [
                'author_name' => 'Ibrahima Diankha',
                'relation' => 'Membre',
                'content_i18n' => [
                    'fr' => 'Dans le mouvement, j’ai trouvé des frères engagés, des actions concrètes et une vraie fraternité.',
                    'en' => 'In the movement I found committed brothers, concrete action and true brotherhood.',
                    'ar' => 'وجدت في الحركة إخوة ملتزمين وعملاً ملموساً وأخوة حقيقية.',
                ],
            ],
            [
                'author_name' => 'Ibrahima Deme',
                'relation' => 'Membre',
                'content_i18n' => [
                    'fr' => 'Les sections et les événements de Jiloul Jadid m’aident à avancer, ici à Dakar comme ailleurs.',
                    'en' => 'Jiloul Jadid’s sections and events help me move forward, in Dakar and beyond.',
                    'ar' => 'أقسام جيلول جديد وفعالياته تعينني على التقدم، في دكار وخارجها.',
                ],
            ],
            [
                'author_name' => 'Imam Assane Cissé Gueye',
                'relation' => 'Imam',
                'content_i18n' => [
                    'fr' => 'Ce mouvement porte l’esprit de la Fayda auprès des nouvelles générations, avec sérieux et lumière.',
                    'en' => 'This movement carries the spirit of the Fayda to new generations, with seriousness and light.',
                    'ar' => 'تحمل هذه الحركة روح الفيضة إلى الأجيال الجديدة، بجدية ونور.',
                ],
            ],
            [
                'author_name' => 'Yacine Cissé',
                'relation' => 'Membre',
                'content_i18n' => [
                    'fr' => 'Avec Jiloul Jadid, on apprend à unir les rangs et à servir autour de Seydina Aliou Cissé.',
                    'en' => 'With Jiloul Jadid we learn to unite the ranks and to serve around Seydina Aliou Cissé.',
                    'ar' => 'مع جيلول جديد نتعلم توحيد الصفوف والخدمة حول سيدنا عليو سيسي.',
                ],
            ],
            [
                'author_name' => 'Sophie Sow',
                'relation' => 'Membre',
                'content_i18n' => [
                    'fr' => 'Jiloul Jadid m’a appris à m’engager avec les sœurs et à vivre la voie au quotidien.',
                    'en' => 'Jiloul Jadid taught me to engage with the sisters and to live the path every day.',
                    'ar' => 'علمني جيلول جديد الالتزام مع الأخوات وعيش الطريق يومياً.',
                ],
            ],
        ] as $row) {
            Testimonial::updateOrCreate(
                ['author_name' => $row['author_name']],
                [
                    'relation' => $row['relation'],
                    'content_i18n' => $row['content_i18n'],
                    'status' => 'approved',
                ]
            );
        }

        Partner::query()->delete();

        foreach ([
            [
                'name' => 'Association des Imams du Sénégal',
                'description_i18n' => [
                    'fr' => 'Partenaire pour la formation et l’échange autour de la voie.',
                    'en' => 'Partner for training and exchange around the path.',
                    'ar' => 'شريك للتكوين وتبادل حول الطريق.',
                ],
                'website_url' => null,
                'logo_url' => '/brand/slide-priere.jpg',
                'sort_order' => 1,
            ],
            [
                'name' => 'Collectif des Zawiya de Dakar',
                'description_i18n' => [
                    'fr' => 'Réseau de présence et d’unité autour de la Fayda.',
                    'en' => 'Network of presence and unity around the Fayda.',
                    'ar' => 'شبكة حضور ووحدة حول الفيضة.',
                ],
                'website_url' => null,
                'logo_url' => '/brand/slide-zawiya-soir.png',
                'sort_order' => 2,
            ],
            [
                'name' => 'Fondation Éducation & Coran',
                'description_i18n' => [
                    'fr' => 'Soutien à la transmission et à l’éducation des nouvelles générations.',
                    'en' => 'Support for transmission and education of new generations.',
                    'ar' => 'دعم النقل وتعليم الأجيال الجديدة.',
                ],
                'website_url' => null,
                'logo_url' => '/brand/slide-centre.jpg',
                'sort_order' => 3,
            ],
        ] as $row) {
            Partner::updateOrCreate(
                ['name' => $row['name']],
                [
                    'description_i18n' => $row['description_i18n'],
                    'website_url' => $row['website_url'],
                    'logo_url' => $row['logo_url'],
                    'sort_order' => $row['sort_order'],
                    'is_active' => true,
                ]
            );
        }

        // Sections = Jiloul Jadid (principale) + sections régionales (DahiraSeeder).
        $this->call(\Modules\Dahira\Database\Seeders\DahiraSeeder::class);

        // Médiathèque : plus de photos/vidéos de démo (contenu BO / sync événements uniquement).

        $this->command?->info('✅ Communauté synchronisée.');
    }
}
