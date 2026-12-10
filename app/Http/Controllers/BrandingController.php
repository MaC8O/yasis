<?php

namespace App\Http\Controllers;

use App\Services\SchoolLogo;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The school logo and its icons, for everyone (the sign-in page and the error pages show them too).
 * With the current ?v= the browser may keep a file for a year: a new upload changes the version.
 */
class BrandingController extends Controller
{
    public function show(Request $request, string $file): BinaryFileResponse
    {
        $path = SchoolLogo::path($file);
        abort_if($path === null || $file === 'favicon.ico' || ! is_file($path), 404);

        return $this->send($request, $path, 'image/png');
    }

    public function favicon(Request $request): BinaryFileResponse
    {
        return $this->send($request, SchoolLogo::path('favicon.ico'), 'image/x-icon');
    }

    private function send(Request $request, string $path, string $type): BinaryFileResponse
    {
        $current = $request->query('v') === SchoolLogo::version();
        $response = response()->file($path, [
            'Content-Type' => $type,
            'Cache-Control' => $current ? 'public, max-age=31536000, immutable' : 'public, max-age=3600',
        ]);
        $response->setEtag(SchoolLogo::version().'-'.md5_file($path));
        $response->isNotModified($request);

        return $response;
    }
}
