<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Core\Models\User;
use Modules\Core\Services\MembershipCardCheckout;

class MembershipCardOrderController extends Controller
{
    public function __construct(private readonly MembershipCardCheckout $checkout)
    {
    }

    public function offer(): JsonResponse
    {
        return response()->json(['data' => $this->checkout->offer()]);
    }

    public function current(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $order = $this->checkout->currentOrder($user);

        return response()->json([
            'data' => [
                'card_enabled' => (bool) $user->membership_card_enabled,
                'membership_number' => $user->membership_number,
                'order' => $order ? $this->checkout->payload($order) : null,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'birth_date' => ['required', 'date', 'before_or_equal:today'],
            'birth_place' => ['required', 'string', 'max:180'],
            'card_fonction' => ['nullable', 'string', 'max:120'],
            'card_country' => ['required', 'string', 'size:2', Rule::in(MembershipCardCheckout::COUNTRIES)],
            'method' => ['required', 'string', Rule::in(['manual', 'transfer_wave', 'transfer_orange_money', 'wave', 'orange_money', 'stripe', 'paypal'])],
        ]);

        if (blank($user->first_name) && blank($data['first_name'] ?? null)) {
            return response()->json(['message' => 'Le prénom est requis.', 'errors' => ['first_name' => ['Le prénom est requis.']]], 422);
        }
        if (blank($user->last_name) && blank($data['last_name'] ?? null)) {
            return response()->json(['message' => 'Le nom est requis.', 'errors' => ['last_name' => ['Le nom est requis.']]], 422);
        }

        $locale = in_array($request->input('locale'), ['fr', 'en', 'ar'], true)
            ? (string) $request->input('locale')
            : ($user->locale ?: 'fr');

        $result = $this->checkout->start($user, $data, $locale);

        return response()->json($result['body'], $result['status']);
    }

    public function pay(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'method' => ['required', 'string', Rule::in(['wave', 'orange_money', 'stripe', 'paypal'])],
            'locale' => ['nullable', Rule::in(['fr', 'en', 'ar'])],
        ]);

        $result = $this->checkout->payPending($user, $data['method'], $data['locale'] ?? ($user->locale ?: 'fr'));

        return response()->json($result['body'], $result['status']);
    }
}
