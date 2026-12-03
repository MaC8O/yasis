<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * The language of the public registration pages (/apply, the receipt, /apply/status and "I have a
 * reset code"): English or Myanmar. Chosen with ?lang=my or ?lang=en on any of those pages, then
 * remembered for the visit in the session, with a cookie as a convenience for the next visit.
 * Staff pages never use this middleware and stay in English.
 */
class SetPublicLocale
{
    public const LOCALES = ['en', 'my'];

    public const KEY = 'public_locale';

    private const COOKIE_MINUTES = 60 * 24 * 90;

    public function handle(Request $request, Closure $next): Response
    {
        $chosen = $request->query('lang');
        if (is_string($chosen) && in_array($chosen, self::LOCALES, true)) {
            $request->session()->put(self::KEY, $chosen);
            Cookie::queue(self::KEY, $chosen, self::COOKIE_MINUTES, null, null, null, true, false, 'lax');

            // A clean address: the same page without ?lang (a GET only; forms are never posted with it).
            if ($request->isMethod('GET')) {
                $query = collect($request->query())->except('lang')->all();

                return redirect()->to($request->url().($query ? '?'.http_build_query($query) : ''));
            }
        }

        App::setLocale(self::current($request));

        return $next($request);
    }

    public static function current(Request $request): string
    {
        foreach ([$request->session()->get(self::KEY), $request->cookie(self::KEY)] as $value) {
            if (is_string($value) && in_array($value, self::LOCALES, true)) {
                return $value;
            }
        }

        return 'en';
    }
}
