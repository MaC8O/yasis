<?php

namespace Tests\Unit;

use App\Support\LedgerFormat;
use PHPUnit\Framework\TestCase;

/**
 * Usability review ALL-2: one date format ("10 Dec 2026", "10 Dec 2026, 14:05") and one money
 * format ("300,000 Ks", no ".00"; a fraction Sun really has is kept, never rounded away).
 */
class DisplayFormatTest extends TestCase
{
    public function test_money_has_no_decimals_unless_there_is_a_fraction(): void
    {
        $this->assertSame('300,000', LedgerFormat::number('300000.00'));
        $this->assertSame('1,250.50', LedgerFormat::number('-1250.50'));
        $this->assertSame('0', LedgerFormat::number(null));

        $this->assertSame('52,500', LedgerFormat::money('52500.00'));
        $this->assertSame('709,000 Cr', LedgerFormat::money('-709000.00'));
        $this->assertSame('709,000 Ks Cr', LedgerFormat::ks('-709000'));
        $this->assertSame('300,000 Ks', LedgerFormat::ks('300000'));
        $this->assertSame('709,000 Ks in credit', LedgerFormat::family('-709000'));
        $this->assertSame('22,000 Ks', LedgerFormat::family('22000'));
        $this->assertSame('709,000 in credit', LedgerFormat::familyCell('-709000'));
    }

    public function test_suns_printed_stamp_and_periods_read_as_dates(): void
    {
        $this->assertSame('10 Dec 2026, 14:05', LedgerFormat::printed('10/12/2026 14:05'));
        $this->assertSame('10 Dec 2026', LedgerFormat::printed('10/12/2026'));
        $this->assertSame('—', LedgerFormat::printed(null));
        $this->assertSame('99/99/2026', LedgerFormat::printed('99/99/2026'));

        // The financial year 2027 runs April 2026 to March 2027.
        $this->assertSame('Apr 2026 to Mar 2027 (periods 1 to 12)', LedgerFormat::periods('01/2027', '12/2027'));
        $this->assertSame('Apr 2026 to Mar 2027 (periods 1 to 12)', LedgerFormat::periods('001/2027', '012/2027'));
        $this->assertSame('periods x to y', LedgerFormat::periods('x', 'y'));
    }

    public function test_no_page_uses_another_date_format(): void
    {
        // Formal printed documents keep their own layout; CSV files and form values keep Y-m-d.
        $allowed = ['resources/views/documents/pdf/certificate.blade.php', 'app/Services/StatementOfMarksService.php'];
        $banned = "/format\\('(M j, Y|M d, Y|d M Y|F j, Y|d\\/m\\/Y|j M Y H:i|j M Y, g:i A|M j|d M|D, M j(, Y)?)'\\)/";
        $root = dirname(__DIR__, 2);
        $found = [];
        foreach (['app', 'resources/views'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$root}/{$dir}", \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                if ($file->getExtension() === 'php' && ! in_array($path, $allowed, true) && preg_match($banned, file_get_contents($file->getPathname()))) {
                    $found[] = $path;
                }
            }
        }
        $this->assertSame([], $found, 'Use "j M Y" (10 Dec 2026), "j M Y, H:i" or "j M".');
    }
}
