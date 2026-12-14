<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\AdminLocale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetAdminLocale
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $sessionLocale = $request->hasSession() ? $request->session()->get(AdminLocale::SESSION_KEY) : null;
        $user = $request->user();
        $userLocale = $user instanceof User ? $user->locale : null;
        $cookieLocale = $request->cookie(AdminLocale::COOKIE_NAME);

        $locale = AdminLocale::DEFAULT;

        if (AdminLocale::isSupported(is_string($sessionLocale) ? $sessionLocale : null)) {
            $locale = (string) $sessionLocale;
        } elseif (AdminLocale::isSupported($userLocale)) {
            $locale = (string) $userLocale;
            if ($request->hasSession()) {
                $request->session()->put(AdminLocale::SESSION_KEY, $locale);
            }
        } elseif (AdminLocale::isSupported(is_string($cookieLocale) ? $cookieLocale : null)) {
            $locale = (string) $cookieLocale;
        }

        App::setLocale($locale);
        Carbon::setLocale(AdminLocale::carbonLocale($locale));

        return $next($request);
    }
}
