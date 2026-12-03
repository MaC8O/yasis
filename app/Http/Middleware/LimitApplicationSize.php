<?php

namespace App\Http\Middleware;

use App\Support\Admissions\ApplicationForm;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The public application form: refuse a request larger than 10 files of 5 MB plus the form (413). */
class LimitApplicationSize
{
    public function handle(Request $request, Closure $next): Response
    {
        if ((int) $request->server('CONTENT_LENGTH', 0) > ApplicationForm::MAX_REQUEST_BYTES) {
            abort(413, __('apply.errors.too_large'));
        }

        return $next($request);
    }
}
