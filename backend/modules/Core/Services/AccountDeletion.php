<?php

declare(strict_types=1);

namespace Modules\Core\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Models\User;

/**
 * Suppression définitive d’un compte (par l’admin ou par le membre lui-même).
 * Les paiements restent dans l’historique, détachés du compte.
 */
final class AccountDeletion
{
    /** Raison qui empêche la suppression, ou null si elle est possible. */
    public static function blocker(User $user): ?string
    {
        if (self::isLastAdmin($user)) {
            return 'Impossible de supprimer le dernier administrateur.';
        }

        // Ces enregistrements seraient effacés en cascade avec le compte.
        $linked = array_filter([
            'articles publiés' => DB::table('articles')->where('author_id', $user->getKey())->count(),
            'écritures de trésorerie' => DB::table('treasury_entries')->where('recorded_by', $user->getKey())->count(),
            'cotisations saisies' => DB::table('contributions')->where('recorded_by', $user->getKey())->count(),
        ]);
        if ($linked !== []) {
            $list = implode(', ', array_map(
                fn (string $label, int $n): string => $n.' '.$label,
                array_keys($linked),
                $linked,
            ));

            return 'Ce compte a enregistré des données qui seraient perdues ('.$list.'). Il doit être désactivé par l’administration.';
        }

        return null;
    }

    /** Supprime le compte ; renvoie un message d’erreur si c’est refusé. */
    public static function delete(User $user): ?string
    {
        if ($blocker = self::blocker($user)) {
            return $blocker;
        }

        $avatar = $user->avatar;
        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->delete();
        });

        if (filled($avatar) && ! str_starts_with((string) $avatar, 'http')
            && ! User::query()->where('avatar', $avatar)->exists()) {
            Storage::disk('public')->delete($avatar);
        }

        return null;
    }

    private static function isLastAdmin(User $user): bool
    {
        $adminRole = fn (Builder $query): Builder => $query
            ->where('status', 'active')
            ->whereHas('role', fn (Builder $roleQuery): Builder => $roleQuery->where('name', 'admin'));

        if (! $user->memberships()->where($adminRole)->exists()) {
            return false;
        }

        return ! User::query()
            ->whereKeyNot($user->getKey())
            ->whereNull('disabled_at')
            ->whereHas('memberships', $adminRole)
            ->exists();
    }
}
