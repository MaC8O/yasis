<?php

namespace App\Support;

/**
 * The commit the app is running, read from the .git files: staging can't run `git` (exec and
 * proc_open are disabled there). Works with a worktree (.git is then a file naming the real folder)
 * and with packed refs. Null when there is no repository (a copied release).
 */
class GitInfo
{
    /** @return array{commit: string, branch: ?string}|null */
    public static function head(?string $base = null): ?array
    {
        $git = ($base ?? base_path()).'/.git';
        if (is_file($git) && preg_match('/^gitdir:\s*(.+)$/m', (string) file_get_contents($git), $m)) {
            $git = trim($m[1]);
        }
        if (! is_file($git.'/HEAD')) {
            return null;
        }
        $head = trim((string) file_get_contents($git.'/HEAD'));
        if (preg_match('/^[0-9a-f]{40}$/', $head)) {
            return ['commit' => $head, 'branch' => null];
        }
        if (! preg_match('#^ref:\s*(refs/heads/(.+))$#', $head, $m)) {
            return null;
        }
        [$ref, $branch] = [$m[1], $m[2]];
        // A worktree keeps its refs in the main repository's folder.
        $common = is_file($git.'/commondir') ? realpath($git.'/'.trim((string) file_get_contents($git.'/commondir'))) : $git;
        foreach (array_unique([$git, $common]) as $dir) {
            if ($dir && is_file($dir.'/'.$ref)) {
                return ['commit' => trim((string) file_get_contents($dir.'/'.$ref)), 'branch' => $branch];
            }
            if ($dir && is_file($dir.'/packed-refs') && preg_match('#^([0-9a-f]{40}) '.preg_quote($ref, '#').'$#m', (string) file_get_contents($dir.'/packed-refs'), $p)) {
                return ['commit' => $p[1], 'branch' => $branch];
            }
        }

        return null;
    }
}
