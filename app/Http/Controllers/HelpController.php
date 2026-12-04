<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * Help (advisor review, 4 December 2026, point 6): the user manual, docs/user-manual.md, rendered
 * from the Markdown inside the app. Every role's menu links to its own section; the public pages
 * link to "Applying online (parents)" and the sign-in page to "Signing in and your account".
 */
class HelpController extends Controller
{
    public const MANUAL = 'docs/user-manual.md';

    /** Role => the manual's section for it (the heading's anchor). */
    public const SECTIONS = [
        'admin' => 'admin',
        'principal' => 'principal',
        'vp_academic' => 'vp-academic',
        'registrar' => 'registrar',
        'teacher' => 'teachers',
        'treasurer' => 'treasurer',
        'hr_office' => 'hr-office',
        'guardian' => 'guardians',
        'student' => 'students',
        'public' => 'applying-online-parents',
        'sign-in' => 'signing-in-and-your-account',
    ];

    public static function urlFor(?string $who): string
    {
        return route('help').'#'.(self::SECTIONS[$who] ?? self::SECTIONS['public']);
    }

    public function show(Request $request)
    {
        [$html, $toc] = self::render();
        $user = $request->user();
        $role = $user?->getRoleNames()->first();

        return view('help.show', [
            'html' => $html,
            'toc' => $toc,
            'role' => $role,
            'signedIn' => $user !== null && $role !== null,
        ]);
    }

    /**
     * The manual as HTML with an id on every h2 and h3, and the h2s as a table of contents. Cached
     * until the file changes. Raw HTML in the Markdown is stripped and unsafe links refused.
     *
     * @return array{0: string, 1: list<array{id: string, text: string}>}
     */
    public static function render(): array
    {
        $path = base_path(self::MANUAL);
        if (! is_file($path)) {
            return ['<p>The user manual isn’t available yet.</p>', []];
        }

        return Cache::remember('help-manual-'.md5_file($path), now()->addDay(), function () use ($path) {
            $converter = new GithubFlavoredMarkdownConverter(['html_input' => 'strip', 'allow_unsafe_links' => false]);
            $html = (string) $converter->convert(file_get_contents($path));

            $toc = [];
            $used = [];
            $html = preg_replace_callback('/<h([23])>(.*?)<\/h\1>/s', function ($m) use (&$toc, &$used) {
                $text = html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5);
                $id = Str::slug($text) ?: 'section';
                $base = $id;
                for ($n = 2; isset($used[$id]); $n++) {
                    $id = "{$base}-{$n}";
                }
                $used[$id] = true;
                if ($m[1] === '2') {
                    $toc[] = ['id' => $id, 'text' => $text];
                }

                return "<h{$m[1]} id=\"{$id}\">{$m[2]}</h{$m[1]}>";
            }, $html);

            return [$html, $toc];
        });
    }
}
