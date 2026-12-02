<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Core\Actions\RegisterUserAction;
use Modules\Core\Data\UserData;
use Modules\Core\Http\Requests\LoginRequest;
use Modules\Core\Http\Requests\RegisterRequest;
use Modules\Core\Http\Resources\UserResource;
use Modules\Core\Models\User;
use Modules\Core\Services\AccountDeletion;
use Modules\Core\Services\PasswordResetService;
use Modules\Core\Support\PhoneNumber;

class AuthController extends Controller
{
    public function __construct(
        private readonly RegisterUserAction $registerUserAction
    ) {
    }

    /**
     * Inscription d'un nouvel utilisateur.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $userData = UserData::from([
            'id' => null,
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'phone' => $request->phone,
            'locale' => $request->locale ?? 'fr',
            'timezone' => $request->timezone ?? 'Africa/Dakar',
            'avatar' => null,
        ]);

        $user = $this->registerUserAction->execute($userData, $request->password);

        $token = $user->createToken('auth_token')->plainTextToken;

        return ApiResponse::created([
            'user' => UserResource::make($user),
            'token' => $token,
        ], 'Inscription réussie');
    }

    /**
     * Connexion utilisateur.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $phones = PhoneNumber::storedForms($request->phone);
        $user = User::query()
            ->whereNull('disabled_at')
            ->where(function ($query) use ($request, $phones): void {
                if ($request->filled('email')) {
                    $query->orWhere('email', $request->email);
                }
                if ($phones !== []) {
                    $query->orWhereIn('phone', $phones);
                }
            })
            ->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'credentials' => ['Les identifiants sont incorrects.'],
            ]);
        }

        $user->update(['last_login_at' => now()]);

        $token = $user->createToken('auth_token')->plainTextToken;

        return ApiResponse::success([
            'user' => UserResource::make($user),
            'token' => $token,
        ], 'Connexion réussie');
    }

    /**
     * Déconnexion utilisateur.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return ApiResponse::success(null, 'Déconnexion réussie');
    }

    /**
     * Récupère l'utilisateur authentifié.
     */
    public function user(Request $request): JsonResponse
    {
        return ApiResponse::success(
            UserResource::make($request->user())
        );
    }

    /**
     * Mise à jour du profil : seuls les champs encore vides peuvent être renseignés.
     * La langue reste toujours modifiable.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->anonymized_at !== null) {
            return ApiResponse::error('Ce compte a été anonymisé.', 403);
        }

        $firstMissing = blank($user->first_name);
        $lastMissing = blank($user->last_name);
        $emailMissing = blank($user->email);
        $phoneMissing = blank($user->phone);

        $data = $request->validate([
            'locale' => ['required', 'string', 'in:fr,en,ar'],
            'first_name' => array_values(array_filter([
                $firstMissing ? 'required' : 'prohibited',
                'string',
                'max:100',
            ])),
            'last_name' => array_values(array_filter([
                $lastMissing ? 'required' : 'prohibited',
                'string',
                'max:100',
            ])),
            'phone' => array_values(array_filter([
                $phoneMissing ? 'nullable' : 'prohibited',
                'string',
                'max:20',
            ])),
            'email' => array_values(array_filter([
                $emailMissing ? 'required' : 'prohibited',
                'string',
                'email:filter',
                'max:180',
                $emailMissing ? 'unique:users,email' : null,
            ])),
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'birth_place' => ['nullable', 'string', 'max:180'],
            'card_fonction' => ['nullable', 'string', 'max:120'],
            'card_country' => [
                'nullable',
                'string',
                'size:2',
                'in:SN,MR,ML,GN,GW,GM,CI,BF,NE,TG,BJ,GH,NG,CM,GA,CG,CD,MA,DZ,TN,EG,FR,BE,CH,IT,ES,DE,GB,US,CA,AE,SA,QA,TR',
            ],
        ]);

        $payload = [
            'locale' => $data['locale'],
        ];

        if (array_key_exists('birth_date', $data)) {
            $payload['birth_date'] = $data['birth_date'] ?: null;
        }

        if (array_key_exists('birth_place', $data)) {
            $place = trim((string) ($data['birth_place'] ?? ''));
            $payload['birth_place'] = $place === '' ? null : $place;
        }

        if (array_key_exists('card_fonction', $data)) {
            $fonction = trim((string) ($data['card_fonction'] ?? ''));
            $payload['card_fonction'] = $fonction === '' ? null : $fonction;
        }

        if (array_key_exists('card_country', $data)) {
            $country = strtoupper(trim((string) ($data['card_country'] ?? '')));
            $payload['card_country'] = $country !== '' ? $country : 'SN';
        }

        if ($firstMissing) {
            $payload['first_name'] = trim((string) $data['first_name']);
        }

        if ($lastMissing) {
            $payload['last_name'] = trim((string) $data['last_name']);
        }

        if ($emailMissing) {
            $payload['email'] = strtolower(trim((string) $data['email']));
            $payload['email_verified_at'] = null;
        }

        if ($phoneMissing && array_key_exists('phone', $data)) {
            $rawPhone = trim((string) ($data['phone'] ?? ''));
            $phone = $rawPhone === '' ? null : PhoneNumber::e164($rawPhone);

            if ($rawPhone !== '' && $phone === null) {
                throw ValidationException::withMessages([
                    'phone' => 'Le numéro de téléphone n\'est pas valide.',
                ]);
            }

            if ($phone !== null && User::query()->where('phone', $phone)->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages([
                    'phone' => 'Ce numéro de téléphone est déjà utilisé.',
                ]);
            }

            $finalEmail = $payload['email'] ?? $user->email;
            if ($phone === null && blank($finalEmail)) {
                throw ValidationException::withMessages([
                    'phone' => 'Un téléphone est requis : ce compte n\'a pas d\'adresse e-mail.',
                ]);
            }

            $payload['phone'] = $phone;
            $payload['phone_verified_at'] = null;
        }

        $user->forceFill($payload)->save();

        return ApiResponse::success(
            UserResource::make($user->fresh()),
            'Profil mis à jour'
        );
    }

    /**
     * Photo de profil / carte : le membre peut l’uploader lui-même.
     */
    public function updateAvatar(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->anonymized_at !== null) {
            return ApiResponse::error('Ce compte a été anonymisé.', 403);
        }

        $request->validate([
            'avatar' => ['required', 'image', 'max:4096', 'mimes:jpeg,jpg,png,webp'],
        ]);

        $path = $request->file('avatar')->store('avatars', 'public');
        if ($path === false || $path === '') {
            return ApiResponse::error('La photo n’a pas pu être enregistrée.', 500);
        }

        $previous = $user->avatar;
        $user->forceFill(['avatar' => $path])->save();

        if (
            is_string($previous)
            && $previous !== ''
            && str_starts_with($previous, 'avatars/')
            && $previous !== $path
            && Storage::disk('public')->exists($previous)
        ) {
            Storage::disk('public')->delete($previous);
        }

        return ApiResponse::success(
            UserResource::make($user->fresh()),
            'Photo de profil mise à jour',
        );
    }

    /**
     * Changement de mot de passe (compte connecté).
     */
    public function changePassword(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->anonymized_at !== null) {
            return ApiResponse::error('Ce compte a été anonymisé.', 403);
        }

        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        if (! Hash::check($data['current_password'], (string) $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Le mot de passe actuel est incorrect.',
            ]);
        }

        $user->forceFill(['password' => $data['password']])->save();

        return ApiResponse::success(null, 'Mot de passe mis à jour.');
    }

    /** Suppression définitive du compte par son propriétaire (exigée par l’App Store et Google Play). */
    public function deleteAccount(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! Hash::check($data['password'], (string) $user->password)) {
            throw ValidationException::withMessages([
                'password' => 'Mot de passe incorrect.',
            ]);
        }

        if ($error = AccountDeletion::delete($user)) {
            return ApiResponse::error($error, 409);
        }

        return ApiResponse::success(null, 'Votre compte a été supprimé.');
    }

    public function forgotPassword(Request $request, PasswordResetService $resets): JsonResponse
    {
        $data = $request->validate([
            'identifier' => 'required|string|max:180',
        ]);

        $link = $resets->request($data['identifier']);

        return ApiResponse::success(
            $link ? ['reset_url' => $link] : null,
            'Si un compte correspond, un message de réinitialisation a été envoyé.',
        );
    }

    public function resetPassword(Request $request, PasswordResetService $resets): JsonResponse
    {
        $data = $request->validate([
            'identifier' => 'required|string|max:180',
            'token' => 'required|string|max:80',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $ok = $resets->reset($data['identifier'], $data['token'], $data['password']);
        if (!$ok) {
            return ApiResponse::error('Le code est invalide ou expiré.', 422);
        }

        return ApiResponse::success(null, 'Mot de passe mis à jour.');
    }
}
