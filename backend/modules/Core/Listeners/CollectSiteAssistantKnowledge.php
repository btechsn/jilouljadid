<?php

declare(strict_types=1);

namespace Modules\Core\Listeners;

use Modules\Core\Events\AssistantKnowledgeCollecting;
use Modules\Core\Support\EditorialText;
use Modules\Core\Support\SiteSettings;
use Modules\Dahira\Models\DahiraGroup;
use Modules\Mosque\Models\MosqueEvent;
use Throwable;

class CollectSiteAssistantKnowledge
{
    public function handle(AssistantKnowledgeCollecting $event): void
    {
        try {
            $this->collect($event);
        } catch (Throwable) {
            // Les coordonnées par défaut restent utilisables via SiteSettings::value.
        }
    }

    private function collect(AssistantKnowledgeCollecting $event): void
    {
        $payload = SiteSettings::publicPayload();
        $locale = $event->locale;

        $address = trim((string) ($payload['address'] ?? ''));
        $city = trim((string) ($payload['city'] ?? ''));
        $phone = trim((string) ($payload['phone'] ?? ''));
        $email = trim((string) ($payload['email'] ?? ''));
        $place = trim($address.($city !== '' ? ', '.$city : ''));

        $event->add(
            'contact',
            $this->label($locale, 'Coordonnées', 'Contact details', 'بيانات الاتصال'),
            implode("\n", array_filter([
                $place !== '' ? $this->label($locale, 'Adresse : '.$place, 'Address: '.$place, 'العنوان: '.$place) : null,
                $phone !== '' ? $this->label($locale, 'Téléphone : '.$phone, 'Phone: '.$phone, 'الهاتف: '.$phone) : null,
                $email !== '' ? $this->label($locale, 'E-mail : '.$email, 'Email: '.$email, 'البريد: '.$email) : null,
            ])),
            '/'.$locale.'/contact',
        );

        $event->add(
            'movement',
            'Jiloul Jadid',
            match ($locale) {
                'en' => "Jiloul Jadid is a youth movement founded by Seydina Aliou Cissé, son of Imam Cheikh Tidiane Cissé. Motto: together for the good. Its mission is to raise awareness among young people, purify hearts and instil virtues and good values.",
                'ar' => 'جيلول جديد حركة شبابية أسسها سيدنا علي سيسي، نجل الإمام الشيخ تجاني سيسي. شعارها: معاً من أجل الخير. رسالتها توعية الشباب وتزكية النفوس وغرس الفضائل والقيم الحسنة.',
                default => "Jiloul Jadid est un mouvement de jeunesse fondé par Seydina Aliou Cissé, fils de l’Imam Cheikh Tidiane Cissé. Devise : ensemble pour le bien. Sa vocation est de sensibiliser les jeunes, de purifier les âmes et d’y inculquer les vertus et les bonnes valeurs.",
            },
            '/'.$locale,
        );

        $blurb = EditorialText::present(
            is_array($payload['footer_blurb'] ?? null) ? $payload['footer_blurb'] : null,
            $locale,
        )['text'];
        $title = EditorialText::present(
            is_array($payload['footer_title'] ?? null) ? $payload['footer_title'] : null,
            $locale,
        )['text'];
        if ($title !== '' || $blurb !== '') {
            $event->add(
                'institute',
                $title !== '' ? $title : 'Jiloul Jadid',
                $blurb !== '' ? $blurb : '',
                '/'.$locale,
            );
        }

        $event->add(
            'join.index',
            $this->label($locale, 'Rejoindre une section', 'Join a section', 'الانضمام إلى قسم'),
            match ($locale) {
                'en' => "To join Jiloul Jadid:\n1. Open the Community page.\n2. Choose a section.\n3. Submit a join request with your details.\n4. Wait for the secretariat to approve it.\n5. Once accepted, you receive an email/WhatsApp invite, create your password and sign in to chat with members, follow events and watch lives.",
                'ar' => "للانضمام إلى جيلول جديد:\n1. افتح صفحة المجتمع.\n2. اختر قسماً.\n3. أرسل طلب انضمام ببياناتك.\n4. انتظر موافقة السكرتارية.\n5. بعد القبول تصلك دعوة بالبريد/واتساب، أنشئ كلمة المرور وسجّل الدخول للدردشة ومتابعة الفعاليات والمباشر.",
                default => "Pour rejoindre Jiloul Jadid :\n1. Ouvrez la page Communauté.\n2. Choisissez une section.\n3. Déposez une demande d’inscription avec vos coordonnées.\n4. Attendez la validation du secrétariat.\n5. Une fois accepté, vous recevez une invitation e-mail / WhatsApp, créez votre mot de passe et connectez-vous pour discuter, suivre les événements et les directs.",
            },
            '/'.$locale.'/communaute',
        );

        $event->add(
            'live.index',
            $this->label($locale, 'Directs', 'Live streams', 'البث المباشر'),
            match ($locale) {
                'en' => 'Watch Jiloul Jadid live streams and replays on the Live page. When a stream goes live, members with the app can receive a push notification.',
                'ar' => 'شاهد بثوث جيلول جديد المباشرة والإعادة من صفحة المباشر. عند بدء بث يمكن للأعضاء المستفيدين من التطبيق تلقي إشعاراً.',
                default => 'Suivez les directs et replays de Jiloul Jadid sur la page Direct. Quand un direct démarre, les membres avec l’application peuvent recevoir une notification.',
            },
            '/'.$locale.'/direct',
        );

        $event->add(
            'events.index',
            $this->label($locale, 'Événements', 'Events', 'الفعاليات'),
            match ($locale) {
                'en' => 'Upcoming gatherings, meetings and activities of the movement are listed on the Events page. You can register when registration is open.',
                'ar' => 'تجمعات ولقاءات وأنشطة الحركة القادمة مدرجة في صفحة الفعاليات. يمكن التسجيل عند فتح التسجيل.',
                default => 'Les rencontres, réunions et activités à venir du mouvement sont sur la page Événements. Vous pouvez vous inscrire lorsque l’inscription est ouverte.',
            },
            '/'.$locale.'/evenements',
        );

        $wave = trim((string) data_get($payload, 'payment_contacts.wave', ''));
        $orange = trim((string) data_get($payload, 'payment_contacts.orange_money', ''));
        if ($wave !== '' || $orange !== '') {
            $event->add(
                'payments',
                $this->label($locale, 'Soutenir le mouvement', 'Support the movement', 'دعم الحركة'),
                implode("\n", array_filter([
                    $wave !== '' ? 'Wave : '.$wave : null,
                    $orange !== '' ? 'Orange Money : '.$orange : null,
                    match ($locale) {
                        'en' => 'Donations are also possible via the Community page (Stripe, PayPal, Wave, Orange Money).',
                        'ar' => 'يمكن التبرع أيضاً عبر صفحة المجتمع (Stripe وPayPal وWave وOrange Money).',
                        default => 'Les dons sont aussi possibles via la page Communauté (Stripe, PayPal, Wave, Orange Money).',
                    },
                ])),
                '/'.$locale.'/communaute',
            );
        }

        $this->sections($event);
        $this->upcomingEvents($event);
        $this->pageCopy($event, is_array($payload['page_copy'] ?? null) ? $payload['page_copy'] : []);
    }

    private function sections(AssistantKnowledgeCollecting $event): void
    {
        try {
            $groups = DahiraGroup::query()
                ->where('is_active', true)
                ->latest('updated_at')
                ->limit(40)
                ->get();
        } catch (Throwable) {
            return;
        }

        if ($groups->isEmpty()) {
            return;
        }

        $lines = [];
        foreach ($groups as $group) {
            $name = $group->name_i18n[$event->locale]
                ?? $group->name_i18n['fr']
                ?? null;
            if (! is_string($name) || trim($name) === '') {
                continue;
            }
            $lines[] = '• '.trim($name);
        }

        if ($lines === []) {
            return;
        }

        $event->add(
            'sections.index',
            match ($event->locale) {
                'en' => 'Sections of the movement',
                'ar' => 'أقسام الحركة',
                default => 'Sections du mouvement',
            },
            implode("\n", $lines),
            '/'.$event->locale.'/communaute',
        );
    }

    private function upcomingEvents(AssistantKnowledgeCollecting $event): void
    {
        try {
            $events = MosqueEvent::query()
                ->where('status', 'upcoming')
                ->where('start_at', '>', now())
                ->orderBy('start_at')
                ->limit(8)
                ->get();
        } catch (Throwable) {
            return;
        }

        foreach ($events as $row) {
            $title = $row->getTitle($event->locale) ?: $row->getTitle('fr');
            if (! $title) {
                continue;
            }
            $when = $row->start_at
                ? $row->start_at->timezone(config('app.timezone') ?: 'Africa/Dakar')->format('d/m/Y H:i')
                : '';
            $event->add(
                'event.'.$row->id,
                $title,
                trim(($when !== '' ? $when."\n" : '').(strip_tags((string) ($row->description_i18n[$event->locale] ?? $row->description_i18n['fr'] ?? '')))),
                '/'.$event->locale.'/evenements/'.$row->id,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $tree
     */
    private function pageCopy(AssistantKnowledgeCollecting $event, array $tree): void
    {
        $paths = [
            'pages.about' => '',
            'pages.community' => '/communaute',
            'pages.live' => '/direct',
            'pages.events' => '/evenements',
            'pages.contact' => '/contact',
            'news' => '/actualites',
        ];

        foreach ($paths as $root => $url) {
            $node = data_get($tree, $root);
            if (! is_array($node)) {
                continue;
            }
            $parts = $this->flattenLocalized($node, $event->locale);
            if ($parts === []) {
                continue;
            }
            $event->add(
                'page.'.str_replace('.', '-', $root),
                $parts[0],
                implode("\n", array_slice($parts, 1)),
                '/'.$event->locale.$url,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<string>
     */
    private function flattenLocalized(array $node, string $locale): array
    {
        $out = [];
        $walk = function (mixed $value) use (&$walk, &$out, $locale): void {
            if (! is_array($value)) {
                return;
            }
            if (array_key_exists('fr', $value) || array_key_exists('en', $value) || array_key_exists('ar', $value)) {
                $text = trim(EditorialText::present($value, $locale)['text']);
                if ($text !== '') {
                    $out[] = $text;
                }

                return;
            }
            foreach ($value as $child) {
                $walk($child);
            }
        };
        $walk($node);

        return array_values(array_unique($out));
    }

    private function label(string $locale, string $fr, string $en, string $ar): string
    {
        return match ($locale) {
            'en' => $en,
            'ar' => $ar,
            default => $fr,
        };
    }
}
