<?php

declare(strict_types=1);

namespace Modules\Core\Support;

use Modules\Core\Models\User;

/**
 * Connexion temporaire au compte d’un membre (site public via Sanctum).
 *
 * La session Filament de l’administrateur n’est pas remplacée : on émet un
 * jeton API limité dans le temps et on redirige vers le tableau de bord.
 */
final class Impersonation
{
    public const TOKEN_NAME = 'impersonation';

    /** @return list<string> */
    public static function allowedRoles(): array
    {
        return ['admin', 'secretary', 'coordinator'];
    }

    public static function actorCanImpersonate(?User $actor): bool
    {
        return $actor !== null
            && $actor->disabled_at === null
            && $actor->hasAnyRole(self::allowedRoles());
    }

    public static function canImpersonate(?User $actor, User $target): bool
    {
        if (! self::actorCanImpersonate($actor)) {
            return false;
        }

        if ($actor->is($target)) {
            return false;
        }

        if ($target->disabled_at !== null) {
            return false;
        }

        return true;
    }

    public static function frontendUrl(User $target): string
    {
        $target->tokens()->where('name', self::TOKEN_NAME)->delete();

        $token = $target->createToken(
            self::TOKEN_NAME,
            ['*'],
            now()->addHours(2),
        )->plainTextToken;

        $frontend = rtrim((string) config('app.frontend_url', config('app.url')), '/');
        $locale = in_array($target->locale, ['fr', 'en', 'ar'], true) ? $target->locale : 'fr';

        return $frontend.'/'.$locale.'/compte/tableau-de-bord?'.http_build_query([
            'impersonate_token' => $token,
            'impersonate_label' => $target->fullName(),
        ]);
    }
}
