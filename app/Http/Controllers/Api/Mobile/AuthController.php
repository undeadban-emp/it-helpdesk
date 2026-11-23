<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Enums\TicketPriority;
use App\Http\Controllers\Controller;
use App\Services\CategorySync;
use App\Models\Category;
use App\Models\User;
use App\Support\MobileTicketPresenter;
use App\Support\OfficeDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Token login for the Android app (Sanctum personal access tokens). */
class AuthController extends Controller
{
    public function __construct(private MobileTicketPresenter $present) {}

    public function login(Request $request): JsonResponse
    {
        $request->merge(['username' => Str::lower(trim((string) $request->input('username')))]);
        $data = $request->validate([
            'username' => ['required', 'string', 'max:30'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $key = 'mobile-login:'.$data['username'].'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'username' => trans('auth.throttle', ['seconds' => RateLimiter::availableIn($key), 'minutes' => ceil(RateLimiter::availableIn($key) / 60)]),
            ]);
        }

        $user = User::where('username', $data['username'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key);
            throw ValidationException::withMessages(['username' => trans('auth.failed')]);
        }
        RateLimiter::clear($key);

        $token = $user->createToken($data['device_name'] ?? 'android')->plainTextToken;

        return response()->json(['token' => $token, 'user' => $this->present->user($user)]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    /** Current user + app settings. Called on every app start. */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->present->user($request->user()->fresh()),
            'realtime' => self::realtime(),
        ]);
    }

    /**
     * WebSocket (Laravel Reverb, Pusher protocol) settings for instant alerts, or null when
     * broadcasting is off. The app joins private-App.Models.User.{id}, authorising through
     * POST /api/mobile/broadcasting/auth with its bearer token.
     */
    public static function realtime(): ?array
    {
        if (config('broadcasting.default') !== 'reverb' || ! config('broadcasting.connections.reverb.key')) {
            return null;
        }
        $o = config('broadcasting.connections.reverb.options');

        return [
            'key' => config('broadcasting.connections.reverb.key'),
            'host' => $o['host'] ?? null,
            'port' => (int) ($o['port'] ?? 443),
            'scheme' => $o['scheme'] ?? 'https',
            'auth_url' => route('api.mobile.broadcasting.auth'),
        ];
    }

    /** Lists needed by the New Ticket and status forms. */
    public function meta(Request $request, OfficeDirectory $offices, CategorySync $categories): JsonResponse
    {
        $user = $request->user();
        // Categories come from Accomplishment (is_online = 1); refresh them at most every 10 minutes.
        $categories->syncIfStale();

        return response()->json([
            'offices' => $offices->all(),
            'categories' => Category::active()->forTickets()->get(['id', 'name', 'description', 'default_priority']),
            'priorities' => TicketPriority::options(),
            'defaults' => ['office_code' => $user->office_code, 'contact_phone' => $user->phone],
            'office_locked' => ! $user->isStaff(),
        ]);
    }
}
