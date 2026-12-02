<?php

namespace Modules\Community\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Community\Models\Discussion;
use Modules\Community\Models\DiscussionMessage;
use Modules\Community\Models\DiscussionParticipant;
use Modules\Community\Models\DiscussionRead;
use Modules\Community\Models\PrivateThread;
use Modules\Community\Services\DiscussionAccess;
use Modules\Community\Services\PrivateChatNotifier;
use Modules\Community\Services\SectionChatNotifier;
use Modules\Core\Enums\MembershipStatus;
use Modules\Core\Models\Membership;
use Modules\Core\Models\User;
use Modules\Core\Services\ModerationService;
use Modules\Dahira\Models\DahiraGroup;

class DiscussionController extends Controller
{
    public function index(Request $request, DiscussionAccess $access): JsonResponse
    {
        $user = $request->user();
        $this->ensureSectionRooms($user);

        $sectionRooms = Discussion::query()
            ->where('discussable_type', DahiraGroup::class)
            ->with(['messages' => fn ($q) => $q->where('status', 'visible')->latest()->limit(1)->with('user:id,first_name,last_name')])
            ->latest('updated_at')
            ->get()
            ->filter(fn (Discussion $discussion) => $access->canAccess($user, $discussion))
            ->values()
            ->map(fn (Discussion $discussion) => $this->mapRoom($discussion, $user, 'section'));

        $dmRooms = Discussion::query()
            ->where('discussable_type', PrivateThread::MORPH)
            ->whereHas('participants', fn ($q) => $q->where('user_id', $user->id))
            ->with([
                'participants.user:id,first_name,last_name',
                'messages' => fn ($q) => $q->where('status', 'visible')->latest()->limit(1)->with('user:id,first_name,last_name'),
            ])
            ->latest('updated_at')
            ->get()
            ->map(fn (Discussion $discussion) => $this->mapRoom($discussion, $user, 'dm'));

        $discussions = $dmRooms->concat($sectionRooms)->values();
        $totalUnread = $discussions->sum('unread_count');

        return response()->json([
            'data' => $discussions,
            'meta' => ['unread_total' => $totalUnread],
        ]);
    }

    public function members(Request $request): JsonResponse
    {
        $user = $request->user();
        $q = trim((string) $request->query('q', ''));

        // Tout membre actif du mouvement peut écrire à un autre membre actif.
        $query = User::query()
            ->select('id', 'first_name', 'last_name')
            ->whereKeyNot($user->id)
            ->whereHas('memberships', fn ($membership) => $membership->where('status', MembershipStatus::ACTIVE))
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->limit(40);

        if ($q !== '') {
            $like = '%'.$q.'%';
            $query->where(function ($inner) use ($like) {
                $inner->where('first_name', 'ilike', $like)
                    ->orWhere('last_name', 'ilike', $like)
                    ->orWhereRaw("concat(coalesce(first_name, ''), ' ', coalesce(last_name, '')) ilike ?", [$like]);
            });
        }

        $members = $query->get()->map(fn (User $member) => [
            'id' => $member->id,
            'name' => trim(($member->first_name ?? '').' '.($member->last_name ?? '')) ?: 'Membre',
        ]);

        return response()->json(['data' => $members]);
    }

    public function openDirect(Request $request, DiscussionAccess $access): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'user_id' => 'required|string|exists:users,id',
        ]);

        $peerId = $data['user_id'];
        if ($peerId === $user->id) {
            return response()->json(['message' => 'Impossible de discuter avec soi-même.'], 422);
        }

        $peer = User::query()->findOrFail($peerId);
        if (! $this->canMessage($user, $peer)) {
            abort(403, 'Ce membre n’est pas joignable.');
        }

        $existing = Discussion::query()
            ->where('discussable_type', PrivateThread::MORPH)
            ->whereHas('participants', fn ($q) => $q->where('user_id', $user->id))
            ->whereHas('participants', fn ($q) => $q->where('user_id', $peerId))
            ->first();

        if ($existing) {
            return response()->json([
                'data' => $this->mapRoom(
                    $existing->load([
                        'participants.user:id,first_name,last_name',
                        'messages' => fn ($q) => $q->where('status', 'visible')->latest()->limit(1)->with('user:id,first_name,last_name'),
                    ]),
                    $user,
                    'dm',
                ),
            ]);
        }

        $peerName = trim($peer->first_name.' '.$peer->last_name) ?: 'Membre';
        $discussion = Discussion::query()->create([
            'discussable_type' => PrivateThread::MORPH,
            'discussable_id' => (string) Str::ulid(),
            'created_by' => $user->id,
            'title' => 'Privé — '.$peerName,
        ]);

        DiscussionParticipant::query()->create([
            'discussion_id' => $discussion->id,
            'user_id' => $user->id,
        ]);
        DiscussionParticipant::query()->create([
            'discussion_id' => $discussion->id,
            'user_id' => $peerId,
        ]);

        $discussion->load([
            'participants.user:id,first_name,last_name',
            'messages' => fn ($q) => $q->where('status', 'visible')->latest()->limit(1)->with('user:id,first_name,last_name'),
        ]);

        return response()->json([
            'data' => $this->mapRoom($discussion, $user, 'dm'),
        ], 201);
    }

    public function messages(Request $request, string $id, DiscussionAccess $access): JsonResponse
    {
        $discussion = Discussion::findOrFail($id);
        if (! $access->canAccess($request->user(), $discussion)) {
            abort(403);
        }

        $after = $request->query('after');
        $query = $discussion->messages()
            ->where('status', 'visible')
            ->with('user:id,first_name,last_name')
            ->oldest();

        if (is_string($after) && $after !== '') {
            $query->where('created_at', '>', $after);
        }

        $messages = $query->limit(200)->get()->map(fn (DiscussionMessage $message) => [
            'id' => $message->id,
            'body' => $message->body,
            'created_at' => $message->created_at?->toISOString(),
            'user' => [
                'id' => $message->user_id,
                'name' => trim(($message->user?->first_name ?? '').' '.($message->user?->last_name ?? '')),
            ],
        ]);

        DiscussionRead::query()->updateOrCreate(
            [
                'discussion_id' => $discussion->id,
                'user_id' => $request->user()->id,
            ],
            ['last_read_at' => now()],
        );

        return response()->json(['data' => $messages]);
    }

    public function post(Request $request, string $id, DiscussionAccess $access): JsonResponse
    {
        $discussion = Discussion::findOrFail($id);
        if (! $access->canAccess($request->user(), $discussion)) {
            abort(403);
        }

        $data = $request->validate(['body' => 'required|string|max:2000']);

        $message = DiscussionMessage::create([
            'discussion_id' => $discussion->id,
            'user_id' => $request->user()->id,
            'body' => $data['body'],
            'status' => 'visible',
        ]);

        $discussion->touch();

        DiscussionRead::query()->updateOrCreate(
            [
                'discussion_id' => $discussion->id,
                'user_id' => $request->user()->id,
            ],
            ['last_read_at' => now()],
        );

        $message->load('user:id,first_name,last_name');

        if ($discussion->isPrivate()) {
            app(PrivateChatNotifier::class)->notifyNewMessage($discussion, $message, $request->user());
        } else {
            app(SectionChatNotifier::class)->notifyNewMessage($discussion, $message, $request->user());
        }

        return response()->json([
            'data' => [
                'id' => $message->id,
                'body' => $message->body,
                'created_at' => $message->created_at?->toISOString(),
                'user' => [
                    'id' => $message->user_id,
                    'name' => trim(($message->user?->first_name ?? '').' '.($message->user?->last_name ?? '')),
                ],
            ],
        ], 201);
    }

    public function markRead(Request $request, string $id, DiscussionAccess $access): JsonResponse
    {
        $discussion = Discussion::findOrFail($id);
        if (! $access->canAccess($request->user(), $discussion)) {
            abort(403);
        }

        DiscussionRead::query()->updateOrCreate(
            [
                'discussion_id' => $discussion->id,
                'user_id' => $request->user()->id,
            ],
            ['last_read_at' => now()],
        );

        return response()->json(['status' => 'ok']);
    }

    public function hide(Request $request, string $messageId, DiscussionAccess $access, ModerationService $moderation): JsonResponse
    {
        $message = DiscussionMessage::with('discussion')->findOrFail($messageId);
        if (! $access->isModerator($request->user(), $message->discussion)) {
            abort(403);
        }

        $message->update(['status' => 'hidden']);
        $moderation->sync($message, 'hidden', $request->user(), 'Masqué par un modérateur');

        return response()->json(['status' => 'hidden']);
    }

    private function mapRoom(Discussion $discussion, User $user, string $kind): array
    {
        $last = $discussion->messages->first();
        $read = DiscussionRead::query()
            ->where('discussion_id', $discussion->id)
            ->where('user_id', $user->id)
            ->value('last_read_at');

        $unread = DiscussionMessage::query()
            ->where('discussion_id', $discussion->id)
            ->where('status', 'visible')
            ->where('user_id', '!=', $user->id)
            ->when($read, fn ($q) => $q->where('created_at', '>', $read))
            ->count();

        if ($kind === 'dm') {
            $peer = $discussion->relationLoaded('participants')
                ? $discussion->participants->first(fn ($p) => $p->user_id !== $user->id)?->user
                : null;
            if (! $peer) {
                $peer = DiscussionParticipant::query()
                    ->where('discussion_id', $discussion->id)
                    ->where('user_id', '!=', $user->id)
                    ->with('user:id,first_name,last_name')
                    ->first()
                    ?->user;
            }
            $label = $peer
                ? trim($peer->first_name.' '.$peer->last_name)
                : ($discussion->title ?: 'Message privé');

            return [
                'id' => $discussion->id,
                'kind' => 'dm',
                'title' => $label,
                'section' => $label,
                'peer_id' => $peer?->id,
                'updated_at' => $discussion->updated_at?->toISOString(),
                'unread_count' => $unread,
                'last_message' => $last ? [
                    'id' => $last->id,
                    'body' => $last->body,
                    'created_at' => $last->created_at?->toISOString(),
                    'user' => [
                        'id' => $last->user?->id,
                        'name' => trim(($last->user?->first_name ?? '').' '.($last->user?->last_name ?? '')),
                    ],
                ] : null,
            ];
        }

        $group = DahiraGroup::query()->find($discussion->discussable_id);

        return [
            'id' => $discussion->id,
            'kind' => 'section',
            'title' => $discussion->title,
            'section' => $group?->name_i18n['fr'] ?? $discussion->title,
            'updated_at' => $discussion->updated_at?->toISOString(),
            'unread_count' => $unread,
            'last_message' => $last ? [
                'id' => $last->id,
                'body' => $last->body,
                'created_at' => $last->created_at?->toISOString(),
                'user' => [
                    'id' => $last->user?->id,
                    'name' => trim(($last->user?->first_name ?? '').' '.($last->user?->last_name ?? '')),
                ],
            ] : null,
        ];
    }

    private function canMessage(User $from, User $to): bool
    {
        $fromActive = $from->hasAnyRole(['admin', 'coordinator', 'secretary', 'media'])
            || Membership::query()
                ->where('user_id', $from->id)
                ->where('status', MembershipStatus::ACTIVE)
                ->exists();

        if (! $fromActive) {
            return false;
        }

        return Membership::query()
            ->where('user_id', $to->id)
            ->where('status', MembershipStatus::ACTIVE)
            ->exists()
            || $to->hasAnyRole(['admin', 'coordinator', 'secretary', 'media']);
    }

    private function ensureSectionRooms(mixed $user): void
    {
        $orgIds = $user->memberships()
            ->where('status', MembershipStatus::ACTIVE)
            ->pluck('organization_id')
            ->filter()
            ->unique();

        if ($user->hasAnyRole(['admin', 'coordinator', 'secretary', 'media'])) {
            $groups = DahiraGroup::query()->where('is_active', true)->get();
        } else {
            $groups = DahiraGroup::query()
                ->where('is_active', true)
                ->whereIn('organization_id', $orgIds)
                ->get();
        }

        foreach ($groups as $group) {
            $title = $group->name_i18n['fr'] ?? 'Section';
            Discussion::query()->firstOrCreate(
                [
                    'discussable_type' => DahiraGroup::class,
                    'discussable_id' => $group->id,
                ],
                [
                    'created_by' => $user->id,
                    'title' => 'Salon — '.$title,
                ],
            );
        }
    }
}
