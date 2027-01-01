<?php

namespace App\Http\Controllers\Tenant\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Per-school login at /s/{school}/login. Staff sign in with email OR mobile
 * number; the account must belong to this school (super admins may enter any).
 */
class LoginController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        $login = trim($credentials['login']);
        $school = tenant()->schoolOrFail();

        $user = str_contains($login, '@')
            ? User::query()->where('email', $login)->where(fn ($q) => $q->where('school_id', $school->id)->orWhereNull('school_id'))->orderByRaw('school_id IS NULL')->first()
            : User::query()->where('school_id', $school->id)->where('phone', Phone::normalize($login))->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password) || ! $user->belongsToSchool($school)) {
            throw ValidationException::withMessages(['login' => 'These credentials do not match our records.']);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages(['login' => 'This account has been deactivated. Please contact the principal.']);
        }

        Auth::login($user, (bool) ($credentials['remember'] ?? false));
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('tenant.home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('tenant.login');
    }
}
