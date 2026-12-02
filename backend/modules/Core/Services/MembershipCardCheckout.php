<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\Core\Data\NotificationData;
use Modules\Core\Data\PaymentData;
use Modules\Core\Enums\MembershipStatus;
use Modules\Core\Enums\NotificationChannel;
use Modules\Core\Enums\PaymentMethod;
use Modules\Core\Enums\PaymentStatus;
use Modules\Core\Models\MembershipCardOrder;
use Modules\Core\Models\Payment;
use Modules\Core\Models\User;
use Modules\Core\Notifications\MailNotificationChannel;
use Modules\Core\Notifications\WebPushChannel;
use Modules\Core\Payments\PaymentGatewayManager;
use Modules\Core\Support\MembershipCardNumber;
use Modules\Core\Support\PhoneNumber;
use Modules\Core\Support\SiteSettings;

/**
 * Commande de la carte de membre depuis le site.
 *
 * Paiement en ligne (Wave, Orange Money, Stripe) quand la passerelle est
 * configurée ; sinon règlement manuel confirmé par le bureau. Dans les deux
 * cas, la carte est générée au moment où le paiement est confirmé.
 */
class MembershipCardCheckout
{
    /** Rôles alertés pour imprimer la carte physique. */
    public const STAFF_ROLES = ['admin', 'secretary', 'coordinator'];

    public const COUNTRIES = [
        'SN', 'MR', 'ML', 'GN', 'GW', 'GM', 'CI', 'BF', 'NE', 'TG', 'BJ', 'GH', 'NG', 'CM', 'GA', 'CG', 'CD',
        'MA', 'DZ', 'TN', 'EG', 'FR', 'BE', 'CH', 'IT', 'ES', 'DE', 'GB', 'US', 'CA', 'AE', 'SA', 'QA', 'TR',
    ];

    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly MailNotificationChannel $mail,
        private readonly WebPushChannel $push,
    ) {
    }

    public static function price(): int
    {
        return max(0, (int) SiteSettings::value('membership_card.price', '0'));
    }

    /**
     * Passerelles réellement utilisables pour un montant précis.
     *
     * @return list<string>
     */
    public static function onlineMethods(): array
    {
        $methods = [PaymentMethod::WAVE, PaymentMethod::ORANGE_MONEY, PaymentMethod::STRIPE, PaymentMethod::PAYPAL];

        return array_values(array_map(
            fn (PaymentMethod $method): string => $method->value,
            array_filter($methods, fn (PaymentMethod $method): bool => PaymentGatewayManager::available($method)),
        ));
    }

    /**
     * Numéros affichés pour un transfert Wave / Orange Money confirmé par le bureau.
     *
     * @return array<string, string>
     */
    public static function transferPhones(): array
    {
        return array_filter([
            PaymentMethod::WAVE->value => trim((string) SiteSettings::value('wave.payment_phone', '')),
            PaymentMethod::ORANGE_MONEY->value => trim((string) SiteSettings::value('orange_money.payment_phone', '')),
        ], fn (string $phone): bool => $phone !== '');
    }

    /**
     * @return array<string, mixed>
     */
    public function offer(): array
    {
        $price = self::price();

        return [
            'price_minor' => $price,
            'currency' => 'XOF',
            'available' => $price > 0,
            'online_methods' => self::onlineMethods(),
            'manual' => [
                'wave_phone' => SiteSettings::value('wave.payment_phone') ?: null,
                'orange_money_phone' => SiteSettings::value('orange_money.payment_phone') ?: null,
            ],
        ];
    }

    public function currentOrder(User $user): ?MembershipCardOrder
    {
        return MembershipCardOrder::query()
            ->where('user_id', $user->getKey())
            ->where('status', '!=', MembershipCardOrder::STATUS_CANCELLED)
            ->latest()
            ->first();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{status: int, body: array<string, mixed>}
     */
    public function start(User $user, array $input, string $locale): array
    {
        $price = self::price();
        if ($price <= 0) {
            return ['status' => 422, 'body' => ['message' => 'Le prix de la carte n’est pas encore fixé par le bureau.']];
        }

        if ($user->membership_card_enabled) {
            return ['status' => 409, 'body' => ['message' => 'Votre carte de membre est déjà active.']];
        }

        $online = self::onlineMethods();
        $method = (string) ($input['method'] ?? 'manual');
        $transfers = self::transferPhones();
        $transfer = str_starts_with($method, 'transfer_') ? substr($method, strlen('transfer_')) : null;
        $available = $method === 'manual'
            || ($transfer !== null && isset($transfers[$transfer]))
            || in_array($method, $online, true);
        if (! $available) {
            throw ValidationException::withMessages(['method' => 'Ce moyen de paiement n’est pas disponible.']);
        }

        $profile = $this->applyProfile($user, $input);
        $storedMethod = match (true) {
            $method === 'manual' => PaymentMethod::CASH->value,
            $transfer !== null => $transfer,
            default => $method,
        };

        $order = DB::transaction(function () use ($user, $storedMethod, $price, $profile): MembershipCardOrder {
            $order = MembershipCardOrder::query()
                ->where('user_id', $user->getKey())
                ->where('status', MembershipCardOrder::STATUS_PENDING)
                ->lockForUpdate()
                ->latest()
                ->first();

            $attributes = [
                'method' => $storedMethod,
                'payment_id' => null,
                'amount_minor' => $price,
                'currency' => 'XOF',
                'profile' => $profile,
            ];

            if ($order) {
                $order->update($attributes);

                return $order;
            }

            return MembershipCardOrder::query()->create($attributes + [
                'user_id' => $user->getKey(),
                'status' => MembershipCardOrder::STATUS_PENDING,
            ]);
        });

        if ($method === 'manual' || $transfer !== null) {
            $how = match ($transfer) {
                'wave' => 'par transfert Wave au '.$transfers['wave'],
                'orange_money' => 'par transfert Orange Money au '.$transfers['orange_money'],
                default => 'auprès du bureau',
            };
            $this->alertStaff(
                $order,
                'Nouvelle demande de carte — paiement à confirmer',
                "{$user->fullName()} a demandé sa carte de membre et paiera {$how}.\n"
                    .'Montant : '.number_format($price, 0, ',', ' ')." FCFA.\n"
                    .'Confirmez le paiement dans l’administration pour générer la carte.',
            );

            return [
                'status' => 201,
                'body' => [
                    'order' => $this->payload($order->fresh()),
                    'message' => 'Demande enregistrée. Le bureau confirmera votre paiement puis activera votre carte.',
                ],
            ];
        }

        return $this->openGateway($order, $user, $method, $price, $locale);
    }

    /**
     * Paie en ligne une demande déjà enregistrée (ex. « payer au bureau »), sans retoucher le profil.
     *
     * @return array{status: int, body: array<string, mixed>}
     */
    public function payPending(User $user, string $method, string $locale): array
    {
        if ($user->membership_card_enabled) {
            return ['status' => 409, 'body' => ['message' => 'Votre carte de membre est déjà active.']];
        }
        if (! in_array($method, self::onlineMethods(), true)) {
            throw ValidationException::withMessages(['method' => 'Ce moyen de paiement n’est pas disponible.']);
        }

        $order = MembershipCardOrder::query()
            ->where('user_id', $user->getKey())
            ->where('status', MembershipCardOrder::STATUS_PENDING)
            ->latest()
            ->first();
        if (! $order) {
            return ['status' => 404, 'body' => ['message' => 'Aucune demande de carte en attente.']];
        }

        $price = self::price();
        $order->update(['method' => $method, 'payment_id' => null, 'amount_minor' => $price]);

        return $this->openGateway($order, $user, $method, $price, $locale);
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    private function openGateway(MembershipCardOrder $order, User $user, string $method, int $price, string $locale): array
    {
        $frontend = rtrim((string) config('app.frontend_url', config('app.url')), '/');
        $returnBase = $frontend.'/'.$locale.'/carte-membre';

        $payment = Payment::query()->create([
            'payable_type' => MembershipCardOrder::class,
            'payable_id' => $order->id,
            'user_id' => $user->getKey(),
            'method' => PaymentMethod::from($method),
            'status' => PaymentStatus::PENDING,
            'currency' => 'XOF',
            'amount_minor' => $price,
            'metadata' => [
                'source' => 'membership_card',
                'label' => 'Carte de membre Jiloul Jadid',
                'locale' => $locale,
                'allow_payment_link' => false,
                'success_url' => $returnBase.'?paiement=retour',
                'cancel_url' => $returnBase.'?paiement=annule',
            ],
        ]);
        $order->update(['payment_id' => $payment->id]);

        $result = $this->gateways->for(PaymentMethod::from($method))->initiate(PaymentData::fromPayment($payment));
        if (! ($result['ok'] ?? false) || blank($result['checkout_url'] ?? null)) {
            $payment->markAsFailed($result['error'] ?? 'gateway');

            return [
                'status' => 502,
                'body' => [
                    'order' => $this->payload($order->fresh()),
                    'message' => 'Le paiement n’a pas pu être ouvert. Réessayez ou choisissez le paiement auprès du bureau.',
                    'error' => $result['error'] ?? 'gateway_unavailable',
                ],
            ];
        }

        $payment->update([
            'gateway_transaction_id' => $result['transaction_id'] ?? null,
            'gateway_response' => $result['raw'] ?? null,
            'metadata' => array_merge($payment->metadata ?? [], ['checkout_url' => $result['checkout_url']]),
        ]);

        return [
            'status' => 201,
            'body' => [
                'order' => $this->payload($order->fresh()),
                'checkout_url' => $result['checkout_url'],
                'message' => 'Paiement ouvert. Votre carte sera générée dès la confirmation.',
            ],
        ];
    }

    /**
     * Paiement confirmé (webhook ou bureau) : active et numérote la carte,
     * puis prévient le bureau qu’elle est à imprimer.
     */
    public function fulfill(MembershipCardOrder $order): void
    {
        $fulfilled = DB::transaction(function () use ($order): bool {
            $locked = MembershipCardOrder::query()->whereKey($order->getKey())->lockForUpdate()->first();
            if (! $locked || $locked->isPaid() || $locked->status === MembershipCardOrder::STATUS_CANCELLED) {
                return false;
            }

            $locked->update([
                'status' => MembershipCardOrder::STATUS_PAID,
                'paid_at' => now(),
            ]);

            $user = $locked->user;
            if ($user) {
                $user->forceFill(['membership_card_enabled' => true])->save();
                MembershipCardNumber::ensureFor($user->fresh());
            }

            return true;
        });

        if (! $fulfilled) {
            return;
        }

        $order = $order->fresh(['user']);
        $user = $order->user;
        $this->alertStaff(
            $order,
            'Carte de membre payée — à imprimer',
            ($user?->fullName() ?? 'Un membre')." a payé sa carte de membre.\n"
                .'N° : '.($user?->membership_number ?? '—')."\n"
                .'Imprimez la carte physique depuis l’administration (Cartes de membre).',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(MembershipCardOrder $order): array
    {
        return [
            'id' => $order->id,
            'status' => $order->status,
            'method' => $order->method,
            'manual' => $order->payment_id === null,
            'amount_minor' => $order->amount_minor,
            'currency' => $order->currency,
            'paid_at' => $order->paid_at?->toIso8601String(),
            'printed_at' => $order->printed_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function applyProfile(User $user, array $input): array
    {
        $patch = [];

        foreach (['first_name', 'last_name'] as $field) {
            $value = trim((string) ($input[$field] ?? ''));
            if ($value !== '' && blank($user->{$field})) {
                $patch[$field] = $value;
            }
        }

        $rawPhone = trim((string) ($input['phone'] ?? ''));
        if ($rawPhone !== '' && blank($user->phone)) {
            $phone = PhoneNumber::e164($rawPhone);
            if ($phone === null) {
                throw ValidationException::withMessages(['phone' => 'Le numéro de téléphone n’est pas valide.']);
            }
            if (User::query()->where('phone', $phone)->whereKeyNot($user->getKey())->exists()) {
                throw ValidationException::withMessages(['phone' => 'Ce numéro de téléphone est déjà utilisé.']);
            }
            $patch['phone'] = $phone;
            $patch['phone_verified_at'] = null;
        }

        $patch['birth_date'] = $input['birth_date'] ?: null;
        $patch['birth_place'] = trim((string) ($input['birth_place'] ?? '')) ?: null;
        $patch['card_fonction'] = trim((string) ($input['card_fonction'] ?? '')) ?: null;
        $patch['card_country'] = strtoupper(trim((string) ($input['card_country'] ?? ''))) ?: 'SN';

        $user->forceFill($patch)->save();
        $user->refresh();

        if (blank($user->phone)) {
            throw ValidationException::withMessages(['phone' => 'Un numéro de téléphone est requis pour la carte.']);
        }

        return [
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'phone' => $user->phone,
            'email' => $user->email,
            'birth_date' => $user->birth_date?->format('Y-m-d'),
            'birth_place' => $user->birth_place,
            'card_fonction' => $user->card_fonction,
            'card_country' => $user->card_country,
            'has_photo' => filled($user->avatar),
        ];
    }

    private function alertStaff(MembershipCardOrder $order, string $title, string $message): void
    {
        $staff = User::query()
            ->whereHas('memberships', fn ($query) => $query
                ->where('status', MembershipStatus::ACTIVE)
                ->whereHas('role', fn ($role) => $role->whereIn('name', self::STAFF_ROLES)))
            ->get();

        $adminUrl = rtrim((string) config('app.url'), '/').'/jj/administration/cartes-membre';

        $senders = [
            [NotificationChannel::EMAIL, $this->mail],
            [NotificationChannel::PUSH, $this->push],
        ];

        foreach ($staff as $member) {
            foreach ($senders as [$channel, $sender]) {
                try {
                    $sender->send($member, new NotificationData(
                        user_id: $member->id,
                        type: 'membership_card.order',
                        channel: $channel,
                        title: $title,
                        message: $message."\n\n".$adminUrl,
                        data: ['order_id' => $order->id],
                        action_url: $adminUrl,
                    ));
                } catch (\Throwable $exception) {
                    Log::warning('Alerte carte de membre non envoyée', [
                        'order_id' => $order->id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }
        }
    }
}
