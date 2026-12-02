<?php

declare(strict_types=1);

namespace Modules\Dahira\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Core\Data\NotificationData;
use Modules\Core\Enums\NotificationChannel as Channel;
use Modules\Core\Models\PasswordReset;
use Modules\Core\Models\User;
use Modules\Core\Notifications\MailNotificationChannel;
use Modules\Core\Notifications\WhatsAppCloudChannel;
use Modules\Dahira\Models\DahiraJoinRequest;

class JoinApprovalNotifier
{
    public function __construct(
        private readonly MailNotificationChannel $mail,
        private readonly WhatsAppCloudChannel $whatsapp,
    ) {
    }

    /**
     * @return array{email: bool, whatsapp: bool, setup_link: string, whatsapp_url: ?string}
     */
    public function notify(DahiraJoinRequest $request, User $user): array
    {
        $groupName = $request->group?->name_i18n['fr'] ?? 'votre section';
        $locale = $user->locale ?: 'fr';
        $identifier = $user->email ?: ($user->phone ?: $request->phone);
        $setup = $this->issueSetupLink($user, $identifier, $locale);

        $title = 'Adhésion acceptée — Jiloul Jadid';
        $body = "Assalamou aleykoum {$user->first_name},\n\n"
            . "Votre demande pour rejoindre {$groupName} a été acceptée.\n\n"
            . "Créez votre mot de passe pour vous connecter :\n{$setup['link']}\n\n"
            . "Identifiant : {$identifier}\n"
            . "Ensuite : Communauté → Discussions.";

        $emailSent = false;
        if ($user->email) {
            $emailSent = $this->mail->send($user, new NotificationData(
                user_id: $user->id,
                type: 'dahira.join_approved',
                channel: Channel::EMAIL,
                title: $title,
                message: $body,
                action_url: $setup['link'],
            ));
        }

        $whatsappSent = $this->whatsapp->sendToPhone(
            $user->phone ?: $request->phone,
            $body,
            config('services.whatsapp.invite_template') ?: null,
            array_values(array_filter([
                (string) $user->first_name,
                (string) $groupName,
                (string) $setup['link'],
            ])),
        );

        $whatsappUrl = $this->whatsapp->clickToChatUrl($user->phone ?: $request->phone, $body);

        if (!$emailSent && !$whatsappSent) {
            Log::info('Invitation adhésion : aucun canal auto, lien wa.me disponible', [
                'user_id' => $user->id,
                'join_request_id' => $request->id,
            ]);
        }

        return [
            'email' => $emailSent,
            'whatsapp' => $whatsappSent,
            'setup_link' => $setup['link'],
            'whatsapp_url' => $whatsappUrl,
        ];
    }

    /**
     * @return array{token: string, link: string}
     */
    private function issueSetupLink(User $user, string $identifier, string $locale): array
    {
        $token = Str::random(64);

        PasswordReset::query()->create([
            'user_id' => $user->id,
            'channel' => $user->email ? 'email' : 'sms',
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(7),
        ]);

        $base = rtrim((string) config('app.frontend_url'), '/');
        if ($base === '' || $base === rtrim((string) config('app.url'), '/')) {
            $base = 'https://jilouljadid.com';
        }

        $link = $base . '/' . $locale . '/reinitialiser?token=' . urlencode($token)
            . '&identifier=' . urlencode($identifier);

        return ['token' => $token, 'link' => $link];
    }
}
