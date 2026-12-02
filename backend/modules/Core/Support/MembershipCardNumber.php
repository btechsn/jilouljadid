<?php

declare(strict_types=1);

namespace Modules\Core\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\User;

/**
 * Numérotation des cartes : simple séquence sur deux chiffres minimum.
 * Ex. 01, 02, … 99, 100…
 */
final class MembershipCardNumber
{
    /** Prochain n° sans réserver (affichage admin). */
    public static function peekNext(?string $exceptUserId = null, CarbonInterface|string|null $on = null): string
    {
        return self::format(self::currentMax($exceptUserId) + 1);
    }

    public static function allocateNext(?string $exceptUserId = null, CarbonInterface|string|null $on = null): string
    {
        return DB::transaction(function () use ($exceptUserId): string {
            $query = User::query()
                ->whereNotNull('membership_number')
                ->where('membership_number', '!=', '');

            if ($exceptUserId) {
                $query->whereKeyNot($exceptUserId);
            }

            $query->lockForUpdate()->pluck('membership_number');

            return self::format(self::currentMax($exceptUserId) + 1);
        });
    }

    private static function currentMax(?string $exceptUserId = null): int
    {
        $query = User::query()
            ->whereNotNull('membership_number')
            ->where('membership_number', '!=', '');

        if ($exceptUserId) {
            $query->whereKeyNot($exceptUserId);
        }

        $max = 0;
        foreach ($query->pluck('membership_number') as $raw) {
            $seq = self::sequenceOf((string) $raw);
            if ($seq !== null) {
                $max = max($max, $seq);
            }
        }

        return $max;
    }

    /** Extrait le numéro de séquence en tête (01-30112026 → 1). */
    public static function sequenceOf(string $raw): ?int
    {
        if (preg_match('/^(\d+)/', trim($raw), $m) !== 1) {
            return null;
        }

        return (int) $m[1];
    }

    public static function format(int $n): string
    {
        $n = max(1, $n);

        return $n < 100 ? str_pad((string) $n, 2, '0', STR_PAD_LEFT) : (string) $n;
    }

    /** Garantit un numéro si la carte est activée. */
    public static function ensureFor(User $user): ?string
    {
        if (! $user->membership_card_enabled) {
            return $user->membership_number;
        }

        $patch = [];
        if (blank($user->card_joined_at)) {
            $patch['card_joined_at'] = now()->toDateString();
        }

        if (blank($user->membership_number)) {
            $patch['membership_number'] = self::allocateNext($user->getKey());
        } elseif (preg_match('/^\d+$/', (string) $user->membership_number) !== 1) {
            // Ancien format daté ("01-30112026") → "01"
            $patch['membership_number'] = self::format(self::sequenceOf((string) $user->membership_number) ?? 1);
        }

        if ($patch !== []) {
            $user->forceFill($patch)->save();
        }

        return $user->membership_number;
    }
}
