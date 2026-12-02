<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Models\User;
use Modules\Mosque\Models\MosqueEvent;
use Throwable;

/**
 * Compteurs publics pour les raccourcis d’accueil.
 */
class PublicStatsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'dahiras' => $this->safeCount('organizations', activeOnly: true, type: 'dahira'),
                'lives' => $this->safeCount('live_streams'),
                // Les événements publics du site sont dans mosque_events (pas la table events).
                'events' => $this->mosqueEventsCount(),
                'organizations' => $this->safeCount('organizations', activeOnly: true),
                'members' => $this->membersCount(),
                'aims' => 4,
            ],
        ]);
    }

    /** Uniquement les comptes avec le rôle « Membre de section » actif. */
    private function membersCount(): int
    {
        return (int) User::query()
            ->whereNull('disabled_at')
            ->whereHas('memberships', fn ($query) => $query
                ->where('status', 'active')
                ->whereHas('role', fn ($roleQuery) => $roleQuery->where('name', 'section_member')))
            ->count();
    }

    private function mosqueEventsCount(): int
    {
        try {
            if (! class_exists(MosqueEvent::class) || ! Schema::hasTable('mosque_events')) {
                return $this->safeCount('events');
            }

            return (int) MosqueEvent::query()->publicList()->count();
        } catch (Throwable) {
            return $this->safeCount('mosque_events');
        }
    }

    private function safeCount(string $table, bool $activeOnly = false, ?string $type = null): int
    {
        try {
            if (! Schema::hasTable($table)) {
                return 0;
            }

            $query = DB::table($table);
            if ($activeOnly && Schema::hasColumn($table, 'is_active')) {
                $query->where('is_active', true);
            }
            if ($type !== null && Schema::hasColumn($table, 'type')) {
                $query->where('type', $type);
            }
            if (Schema::hasColumn($table, 'deleted_at')) {
                $query->whereNull('deleted_at');
            }

            return (int) $query->count();
        } catch (Throwable) {
            return 0;
        }
    }
}
