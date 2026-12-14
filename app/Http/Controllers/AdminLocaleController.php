<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AdminLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminLocaleController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in(AdminLocale::supported())],
        ]);

        $locale = (string) $validated['locale'];

        $request->session()->put(AdminLocale::SESSION_KEY, $locale);

        $user = $request->user();
        if ($user instanceof User && $user->locale !== $locale) {
            $user->forceFill(['locale' => $locale])->save();
        }

        $cookie = cookie(
            name: AdminLocale::COOKIE_NAME,
            value: $locale,
            minutes: 60 * 24 * 365,
            httpOnly: false,
        );

        $fallbackUrl = '/admin';

        return redirect()->back(fallback: $fallbackUrl)->withCookie($cookie);
    }
}
