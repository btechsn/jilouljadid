<?php

declare(strict_types=1);

namespace Modules\Core\Notifications;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Core\Support\PhoneNumber;

class WhatsAppCloudChannel
{
    public ?string $lastFailure = null;

    public function isConfigured(): bool
    {
        return (string) config('services.whatsapp.token') !== ''
            && (string) config('services.whatsapp.phone_number_id') !== '';
    }

    public function sendToPhone(?string $phone, string $message, ?string $templateName = null, array $templateParams = []): bool
    {
        $this->lastFailure = null;
        $destination = PhoneNumber::e164($phone);
        if (!$destination) {
            $this->lastFailure = 'missing_phone';
            Log::info('WhatsApp non envoyé : numéro incomplet.');

            return false;
        }

        if (!$this->isConfigured()) {
            $this->lastFailure = 'not_configured';
            Log::info('WhatsApp non envoyé : API Cloud absente.');

            return false;
        }

        $to = ltrim($destination, '+');
        $version = (string) config('services.whatsapp.api_version', 'v21.0');
        $phoneNumberId = (string) config('services.whatsapp.phone_number_id');
        $url = "https://graph.facebook.com/{$version}/{$phoneNumberId}/messages";

        $payload = $templateName
            ? $this->templatePayload($to, $templateName, $templateParams)
            : [
                'messaging_product' => 'whatsapp',
                'to' => $to,
                'type' => 'text',
                'text' => [
                    'preview_url' => true,
                    'body' => mb_substr($message, 0, 4000),
                ],
            ];

        $response = Http::withToken((string) config('services.whatsapp.token'))
            ->acceptJson()
            ->timeout(20)
            ->post($url, $payload);

        if (!$response->successful()) {
            $this->lastFailure = 'gateway_refused';
            Log::warning('WhatsApp Cloud refusé', [
                'status' => $response->status(),
                'body' => $response->json(),
            ]);

            return false;
        }

        return true;
    }

    public function clickToChatUrl(?string $phone, string $message): ?string
    {
        $destination = PhoneNumber::e164($phone);
        if (!$destination) {
            return null;
        }

        $to = ltrim($destination, '+');

        return 'https://wa.me/' . $to . '?text=' . rawurlencode($message);
    }

    private function templatePayload(string $to, string $templateName, array $params): array
    {
        $components = [];
        if ($params !== []) {
            $components[] = [
                'type' => 'body',
                'parameters' => array_map(
                    static fn (string $value): array => [
                        'type' => 'text',
                        'text' => $value,
                    ],
                    array_values($params),
                ),
            ];
        }

        return [
            'messaging_product' => 'whatsapp',
            'to' => $to,
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => [
                    'code' => (string) config('services.whatsapp.template_language', 'fr'),
                ],
                'components' => $components,
            ],
        ];
    }
}
