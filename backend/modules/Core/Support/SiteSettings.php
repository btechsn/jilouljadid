<?php

declare(strict_types=1);

namespace Modules\Core\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\Setting;
use Throwable;

/**
 * Clés éditables depuis l'administration.
 * Les secrets restent masqués et ne remplacent la configuration que s'ils sont renseignés.
 */
final class SiteSettings
{
    /**
     * @return array<string, array{
     *     label: string,
     *     section: string,
     *     type: string,
     *     public: bool,
     *     secret: bool,
     *     default: string,
     *     span: string
     * }>
     */
    public static function fields(): array
    {
        return [
            'site.address' => self::field('Adresse', 'contact', default: 'Médina Baye', public: true, span: 'full'),
            'site.city' => self::field('Ville', 'contact', default: 'Kaolack', public: true),
            'site.phone' => self::field('Téléphone', 'contact', default: '+221 77 090 90 65', public: true),
            'site.email' => self::field('E-mail de contact', 'contact', default: 'contact@jilouljadid.com', public: true),
            'site.latitude' => self::field('Latitude', 'contact', type: 'float', default: '14.1676718', public: true),
            'site.longitude' => self::field('Longitude', 'contact', type: 'float', default: '-16.0582136', public: true),
            'site.footer_note' => self::field('Note sous l’adresse', 'footer', type: 'text', public: true, span: 'full'),

            'footer.logo' => self::field('Logo', 'footer', type: 'image', public: true, span: 'full'),
            'footer.title_fr' => self::field('Titre (français)', 'footer', default: 'Jiloul Jadid', public: true),
            'footer.title_en' => self::field('Titre (anglais)', 'footer', default: 'Jiloul Jadid', public: true),
            'footer.title_ar' => self::field('Titre (arabe)', 'footer', default: 'الجيل الجديد', public: true),
            'footer.blurb_fr' => self::field('Description (français)', 'footer', type: 'text', default: 'Mouvement de jeunesse fondé par Seydina Aliou Cissé, fils de l’Imam Cheikh Tidiane Cissé. Ensemble pour le bien.', public: true, span: 'full'),
            'footer.blurb_en' => self::field('Description (anglais)', 'footer', type: 'text', default: 'A youth movement founded by Seydina Aliou Cissé, son of Imam Cheikh Tidiane Cissé. Together for the good.', public: true, span: 'full'),
            'footer.blurb_ar' => self::field('Description (arabe)', 'footer', type: 'text', default: 'حركة شبابية أسسها سيدنا علي سيسي، نجل الإمام الشيخ تجاني سيسي. معاً من أجل الخير.', public: true, span: 'full'),
            'footer.useful_title_fr' => self::field('Titre des liens utiles (français)', 'links', default: 'Liens utiles', public: true),
            'footer.useful_title_en' => self::field('Titre des liens utiles (anglais)', 'links', default: 'Useful links', public: true),
            'footer.useful_title_ar' => self::field('Titre des liens utiles (arabe)', 'links', default: 'روابط مفيدة', public: true),
            'footer.other_title_fr' => self::field('Titre des autres liens (français)', 'links', default: 'Autres liens', public: true),
            'footer.other_title_en' => self::field('Titre des autres liens (anglais)', 'links', default: 'Other links', public: true),
            'footer.other_title_ar' => self::field('Titre des autres liens (arabe)', 'links', default: 'روابط أخرى', public: true),
            'footer.useful_links' => self::field('Liens utiles', 'links', type: 'links', public: true, span: 'full'),
            'footer.other_links' => self::field('Autres liens', 'links', type: 'links', public: true, span: 'full'),
            'footer.newsletter_enabled' => self::field('Newsletter affichée', 'newsletter', type: 'boolean', default: '1', public: true),
            'footer.newsletter_placeholder_fr' => self::field('Champ e-mail (français)', 'newsletter', default: 'Votre e-mail', public: true),
            'footer.newsletter_placeholder_en' => self::field('Champ e-mail (anglais)', 'newsletter', default: 'Your email', public: true),
            'footer.newsletter_placeholder_ar' => self::field('Champ e-mail (arabe)', 'newsletter', default: 'بريدك', public: true),
            'footer.newsletter_button_fr' => self::field('Bouton (français)', 'newsletter', default: 'S\'abonner', public: true),
            'footer.newsletter_button_en' => self::field('Bouton (anglais)', 'newsletter', default: 'Subscribe', public: true),
            'footer.newsletter_button_ar' => self::field('Bouton (arabe)', 'newsletter', default: 'اشترك', public: true),

            'analytics.plausible_domain' => self::field(
                'Domaine Plausible',
                'analytics',
                default: 'jilouljadid.com',
                public: true,
                span: 'full',
            ),

            'mail.host' => self::field('Serveur SMTP', 'mail'),
            'mail.port' => self::field('Port', 'mail', type: 'integer', default: '587'),
            'mail.encryption' => self::field('Chiffrement', 'mail', default: 'tls'),
            'mail.username' => self::field('Utilisateur', 'mail'),
            'mail.password' => self::field('Mot de passe', 'mail', secret: true),
            'mail.from_address' => self::field('Adresse d’expédition', 'mail', default: 'contact@jilouljadid.com'),
            'mail.from_name' => self::field('Nom d’expédition', 'mail', default: 'Jiloul Jadid', span: 'full'),

            'sms.sender_name' => self::field('Nom d’expéditeur', 'sms', default: 'JiloulJadid'),
            'sms.sender_address' => self::field('Adresse d’expéditeur', 'sms'),
            'sms.client_id' => self::field('Client ID', 'sms', secret: true),
            'sms.client_secret' => self::field('Client secret', 'sms', secret: true),

            'wave.key' => self::field('Clé API', 'wave', secret: true),
            'wave.secret' => self::field('Secret', 'wave', secret: true),
            'wave.webhook_secret' => self::field('Secret du webhook', 'wave', secret: true, span: 'full'),
            'wave.payment_phone' => self::field('Numéro Wave pour les cotisations', 'wave', public: true),

            'orange_money.merchant_key' => self::field('Clé marchand', 'orange_money', secret: true, span: 'full'),
            'orange_money.client_id' => self::field('Client ID', 'orange_money', secret: true),
            'orange_money.client_secret' => self::field('Client secret', 'orange_money', secret: true),
            'orange_money.payment_phone' => self::field('Numéro Orange Money pour les cotisations', 'orange_money', public: true),

            'paytech.api_key' => self::field('Clé API (API_KEY)', 'paytech', secret: true, span: 'full', revealable: true),
            'paytech.api_secret' => self::field('Clé secrète (API_SECRET)', 'paytech', secret: true, span: 'full', revealable: true),
            'paytech.env' => self::field('Environnement', 'paytech', default: 'prod'),

            'stripe.secret' => self::field('Clé secrète (sk_live_… ou sk_test_…)', 'stripe', secret: true, span: 'full', revealable: true),
            'stripe.webhook_secret' => self::field('Secret du webhook (whsec_…)', 'stripe', secret: true, span: 'full', revealable: true),
            'stripe.payment_link' => self::field('Lien de paiement fixe pour les dons (facultatif)', 'stripe', span: 'full'),

            'paypal.client_id' => self::field('Client ID', 'paypal', secret: true, span: 'full', revealable: true),
            'paypal.client_secret' => self::field('Secret', 'paypal', secret: true, span: 'full', revealable: true),
            'paypal.mode' => self::field('Environnement', 'paypal', default: 'sandbox'),
            'paypal.webhook_id' => self::field('ID du webhook', 'paypal', span: 'full'),

            'membership_card.price' => self::field('Prix de la carte (FCFA)', 'membership_card', type: 'integer', public: true),
        ];
    }

    /**
     * @return array<string, array{title: string, description: string}>
     */
    public static function sections(): array
    {
        return [
            'contact' => [
                'title' => 'Coordonnées',
                'description' => 'Adresse, téléphone et e-mail affichés sur le site. Le lieu se choisit sur la carte.',
            ],
            'footer' => [
                'title' => 'Pied de page',
                'description' => 'Logo, titre et description de Jiloul Jadid. Les textes sont préremplis en français, anglais et arabe.',
            ],
            'links' => [
                'title' => 'Liens',
                'description' => 'Colonnes « Liens utiles » et « Autres liens » du pied de page Jiloul Jadid. Les textes sont préremplis en français, anglais et arabe.',
            ],
            'analytics' => [
                'title' => 'Plausible',
                'description' => 'Domaine du site suivi par Plausible, par exemple jilouljadid.com. Laisser vide pour ne rien charger. Aucun script Google n’est utilisé.',
            ],
            'mail' => [
                'title' => 'E-mail',
                'description' => 'Envoi des messages de Jiloul Jadid (contact, newsletter, notifications). Un champ secret vide conserve la clé déjà enregistrée.',
            ],
            'sms' => [
                'title' => 'SMS',
                'description' => 'Compte Orange SMS utilisé pour les notifications Jiloul Jadid.',
            ],
            'wave' => [
                'title' => 'Paiement Wave',
                'description' => 'Numéro de réception des cotisations et clés API pour les paiements intégrés.',
            ],
            'orange_money' => [
                'title' => 'Paiement Orange Money',
                'description' => 'Numéro de réception des cotisations et clés marchand Orange Money.',
            ],
            'paytech' => [
                'title' => 'Paiement PayTech',
                'description' => 'Wave, Orange Money, Free Money et carte bancaire via PayTech (paytech.sn). Clés dans votre espace PayTech, rubrique API. URL IPN : https://jilouljadid.com/api/v1/payments/paytech/webhook',
            ],
            'stripe' => [
                'title' => 'Paiement Stripe',
                'description' => 'Carte bancaire internationale (diaspora). Une clé sk_test_ active le mode test, sk_live_ la production. Dans Stripe → Développeurs → Webhooks, ajoutez l’URL https://jilouljadid.com/api/v1/payments/stripe/webhook avec les événements checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.async_payment_failed et checkout.session.expired, puis collez ici son secret whsec_. Laissez le lien de paiement vide pour que chaque don soit suivi automatiquement.',
            ],
            'paypal' => [
                'title' => 'Paiement PayPal',
                'description' => 'PayPal n’accepte pas le franc CFA : les montants sont encaissés en euros (1 € = 655,957 FCFA). Clés dans developer.paypal.com → Apps & Credentials (onglet Sandbox pour les tests, Live pour la production). Créez ensuite un webhook vers https://jilouljadid.com/api/v1/payments/paypal/webhook avec les événements Checkout order approved, Payment capture completed, Payment capture denied et Payment capture refunded, puis collez ici son ID.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function formState(): array
    {
        $state = [];

        foreach (self::fields() as $key => $field) {
            if ($field['secret']) {
                $state[$key] = $field['revealable'] ? self::value($key) : '';

                continue;
            }

            $state[$key] = match ($field['type']) {
                'boolean' => self::boolValue($key, $field['default'] === '1'),
                'links' => self::linksValue($key),
                'image' => self::raw($key) ?: null,
                default => self::value($key, $field['default']),
            };
        }

        // Filament lit « site.address » comme data.site.address, pas comme une clé plate.
        return Arr::undot($state);
    }

    public static function hasSecret(string $key): bool
    {
        $stored = self::raw($key);

        return $stored !== null && $stored !== '';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function persist(array $input): void
    {
        foreach (self::fields() as $key => $field) {
            if (! Arr::has($input, $key)) {
                continue;
            }

            $value = data_get($input, $key);

            if ($field['type'] === 'links') {
                data_set($input, $key, json_encode(self::sanitizeLinks(is_array($value) ? $value : []), JSON_UNESCAPED_UNICODE));
            } elseif ($field['type'] === 'image' && is_array($value)) {
                $first = reset($value);
                data_set($input, $key, is_string($first) ? $first : null);
            } elseif ($field['type'] === 'boolean') {
                data_set($input, $key, filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0');
            }
        }

        $input = Arr::dot($input);

        foreach (self::fields() as $key => $field) {
            if (! array_key_exists($key, $input)) {
                continue;
            }

            $value = $input[$key];

            if ($field['secret'] && ($value === null || $value === '')) {
                continue;
            }

            if ($field['type'] === 'image' && ($value === null || $value === '')) {
                $value = null;
            }

            Setting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => $value === null ? null : (string) $value,
                    'type' => match ($field['type']) {
                        'text', 'image' => 'string',
                        'links' => 'json',
                        default => $field['type'],
                    },
                    'group' => $field['section'],
                    'description' => $field['label'],
                    'is_public' => $field['public'],
                ],
            );
        }

        self::apply();
    }

    /**
     * @return array<string, mixed>
     */
    public static function publicPayload(): array
    {
        // Toujours les mêmes défauts que le formulaire « Coordonnées » (admin).
        $latitude = (float) self::value('site.latitude', self::fieldDefault('site.latitude'));
        $longitude = (float) self::value('site.longitude', self::fieldDefault('site.longitude'));

        return [
            'address' => (string) self::value('site.address', self::fieldDefault('site.address')),
            'city' => (string) self::value('site.city', self::fieldDefault('site.city')),
            'phone' => (string) self::value('site.phone', self::fieldDefault('site.phone')),
            'payment_contacts' => [
                'wave' => (string) self::value('wave.payment_phone', ''),
                'orange_money' => (string) self::value('orange_money.payment_phone', ''),
            ],
            'email' => (string) self::value('site.email', self::fieldDefault('site.email')),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'footer_note' => (string) self::value('site.footer_note', ''),
            'plausible_domain' => self::plausibleDomain(),
            'logo_url' => self::logoUrl(),
            'footer_title' => self::localeTrio('footer.title'),
            'footer_blurb' => self::localeTrio('footer.blurb'),
            'footer_useful_title' => self::localeTrio('footer.useful_title'),
            'footer_other_title' => self::localeTrio('footer.other_title'),
            'footer_useful_links' => self::linksPayload('footer.useful_links'),
            'footer_other_links' => self::linksPayload('footer.other_links'),
            'newsletter_enabled' => self::boolValue('footer.newsletter_enabled', true),
            'newsletter_placeholder' => self::localeTrio('footer.newsletter_placeholder'),
            'newsletter_button' => self::localeTrio('footer.newsletter_button'),
            'page_copy' => PlatformPages::publicCopy(),
            'home_image_url' => PlatformPages::imageUrl('home'),
            'centre_image_url' => PlatformPages::imageUrl('centre'),
            'founder_image_url' => PlatformPages::imageUrl('home', 'founder_image')
                ?? PlatformPages::imageUrl('zawiya', 'founder_image'),
            'live_poster_url' => PlatformPages::imageUrl('live', 'poster'),
            'community_image_url' => PlatformPages::imageUrl('community', 'image'),
            'media_image_url' => PlatformPages::imageUrl('media', 'image'),
            'contact_image_url' => PlatformPages::imageUrl('contact', 'image'),
        ];
    }

    public static function apply(): void
    {
        if (! self::tableExists()) {
            return;
        }

        $map = [
            'mail.host' => 'mail.mailers.smtp.host',
            'mail.port' => 'mail.mailers.smtp.port',
            'mail.encryption' => 'mail.mailers.smtp.encryption',
            'mail.username' => 'mail.mailers.smtp.username',
            'mail.password' => 'mail.mailers.smtp.password',
            'mail.from_address' => 'mail.from.address',
            'mail.from_name' => 'mail.from.name',
            'sms.client_id' => 'services.orange_sms.client_id',
            'sms.client_secret' => 'services.orange_sms.client_secret',
            'sms.sender_name' => 'services.orange_sms.sender_name',
            'sms.sender_address' => 'services.orange_sms.sender_address',
            'wave.key' => 'services.wave.key',
            'wave.secret' => 'services.wave.secret',
            'wave.webhook_secret' => 'services.wave.webhook_secret',
            'orange_money.merchant_key' => 'services.orange_money.merchant_key',
            'orange_money.client_id' => 'services.orange_money.client_id',
            'orange_money.client_secret' => 'services.orange_money.client_secret',
            'paytech.api_key' => 'services.paytech.api_key',
            'paytech.api_secret' => 'services.paytech.api_secret',
            'paytech.env' => 'services.paytech.env',
            'stripe.secret' => 'services.stripe.secret',
            'stripe.webhook_secret' => 'services.stripe.webhook_secret',
            'stripe.payment_link' => 'services.stripe.payment_link',
            'paypal.client_id' => 'services.paypal.client_id',
            'paypal.client_secret' => 'services.paypal.client_secret',
            'paypal.mode' => 'services.paypal.mode',
            'paypal.webhook_id' => 'services.paypal.webhook_id',
        ];

        foreach ($map as $settingKey => $configKey) {
            $value = self::raw($settingKey);

            if ($value === null || $value === '') {
                continue;
            }

            $type = self::fields()[$settingKey]['type'] ?? 'string';
            Config::set($configKey, $type === 'integer' ? (int) $value : ($type === 'float' ? (float) $value : $value));
        }
    }

    public static function value(string $key, string $default = ''): string
    {
        $stored = self::raw($key);

        return ($stored === null || $stored === '') ? $default : $stored;
    }

    /** Défaut déclaré dans fields() — une seule source de vérité avec l’admin. */
    public static function fieldDefault(string $key): string
    {
        return (string) (self::fields()[$key]['default'] ?? '');
    }

    private static function raw(string $key): ?string
    {
        if (! self::tableExists()) {
            return null;
        }

        try {
            $value = Setting::query()->where('key', $key)->value('value');
        } catch (Throwable) {
            return null;
        }

        return $value === null ? null : (string) $value;
    }

    private static function plausibleDomain(): string
    {
        $raw = strtolower(trim((string) self::value('analytics.plausible_domain', '')));

        return preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $raw) === 1
            ? $raw
            : '';
    }

    private static function boolValue(string $key, bool $default): bool
    {
        $stored = self::raw($key);

        if ($stored === null || $stored === '') {
            return $default;
        }

        return filter_var($stored, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return array{fr: string, en: string, ar: string}
     */
    private static function localeTrio(string $prefix): array
    {
        $fields = self::fields();
        $trio = [];

        foreach (['fr', 'en', 'ar'] as $locale) {
            $key = "{$prefix}_{$locale}";
            $trio[$locale] = (string) self::value($key, $fields[$key]['default'] ?? '');
        }

        return $trio;
    }

    private static function logoUrl(): ?string
    {
        $path = self::raw('footer.logo');

        if ($path === null || $path === '') {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    /**
     * @return array<int, array{href: string, label_fr: string, label_en: string, label_ar: string}>
     */
    private static function linksValue(string $key): array
    {
        $stored = self::raw($key);

        if ($stored === null || $stored === '') {
            return self::defaultLinks($key);
        }

        $decoded = json_decode($stored, true);

        return is_array($decoded) ? self::sanitizeLinks($decoded) : self::defaultLinks($key);
    }

    /**
     * @return array<int, array{href: string, label: array{fr: string, en: string, ar: string}}>
     */
    private static function linksPayload(string $key): array
    {
        return array_map(fn (array $row): array => [
            'href' => $row['href'],
            'label' => [
                'fr' => $row['label_fr'],
                'en' => $row['label_en'] !== '' ? $row['label_en'] : $row['label_fr'],
                'ar' => $row['label_ar'] !== '' ? $row['label_ar'] : $row['label_fr'],
            ],
        ], self::linksValue($key));
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<int, array{href: string, label_fr: string, label_en: string, label_ar: string}>
     */
    private static function sanitizeLinks(array $rows): array
    {
        $clean = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $href = trim((string) ($row['href'] ?? ''));

            if ($href === '') {
                continue;
            }

            if (! str_starts_with($href, '/') && ! preg_match('#^https?://#i', $href)) {
                $href = '/'.$href;
            }

            $clean[] = [
                'href' => $href,
                'label_fr' => trim((string) ($row['label_fr'] ?? '')),
                'label_en' => trim((string) ($row['label_en'] ?? '')),
                'label_ar' => trim((string) ($row['label_ar'] ?? '')),
            ];
        }

        return $clean;
    }

    /**
     * @return array<int, array{href: string, label_fr: string, label_en: string, label_ar: string}>
     */
    private static function defaultLinks(string $key): array
    {
        $useful = [
            self::link('/accueil', 'Accueil', 'Home', 'الرئيسية'),
            self::link('/evenements', 'Événements', 'Events', 'الفعاليات'),
            self::link('/direct', 'En direct', 'Live', 'البث المباشر'),
            self::link('/communaute', 'Communauté', 'Community', 'المجتمع'),
            self::link('/mediatheque', 'Médiathèque', 'Media library', 'المكتبة الإعلامية'),
            self::link('/mediatheque/bibliotheque', 'Bibliothèque', 'Library', 'المكتبة'),
            self::link('/contact', 'Contact', 'Contact', 'اتصل بنا'),
        ];

        $other = [
            self::link('/rejoindre', 'Rejoindre', 'Join', 'الانضمام'),
            self::link('/soutien', 'Faire un don', 'Donate', 'تبرّع'),
            self::link('/carte-membre', 'Obtenir ma carte de membre', 'Get my membership card', 'احصل على بطاقة العضوية'),
            self::link('/confidentialite', 'Confidentialité', 'Privacy', 'الخصوصية'),
        ];

        return $key === 'footer.other_links' ? $other : $useful;
    }

    /**
     * @return array{href: string, label_fr: string, label_en: string, label_ar: string}
     */
    private static function link(string $href, string $fr, string $en, string $ar): array
    {
        return [
            'href' => $href,
            'label_fr' => $fr,
            'label_en' => $en,
            'label_ar' => $ar,
        ];
    }

    private static function tableExists(): bool
    {
        try {
            return Schema::hasTable('settings');
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array{label: string, section: string, type: string, public: bool, secret: bool, revealable: bool, default: string, span: string}
     */
    private static function field(
        string $label,
        string $section,
        string $type = 'string',
        string $default = '',
        bool $public = false,
        bool $secret = false,
        string $span = '1',
        bool $revealable = false,
    ): array {
        return [
            'label' => $label,
            'section' => $section,
            'type' => $type,
            'public' => $public,
            'secret' => $secret,
            'revealable' => $revealable,
            'default' => $default,
            'span' => $span,
        ];
    }
}
