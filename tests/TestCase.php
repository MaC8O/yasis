<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The Sun ledger import sets a 120-second limit for web requests; in a test run that limit
        // would carry over to the rest of the PHPUnit process, so each test starts without one.
        set_time_limit(0);
    }

    /**
     * Pretend real mail is set up (R3: invites and reset links go out only then). A complete,
     * invented SMTP configuration; tests still fake notifications and mail, so nothing is sent.
     */
    protected function useRealMail(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.test',
            'mail.mailers.smtp.port' => 465,
            'mail.mailers.smtp.username' => 'noreply@example.test',
            'mail.mailers.smtp.password' => 'not-a-real-password',
            'mail.from.address' => 'noreply@example.test',
        ]);
    }
}
