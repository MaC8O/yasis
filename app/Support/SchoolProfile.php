<?php

namespace App\Support;

use App\Models\SystemSetting;
use Throwable;

/**
 * The school's profile (System Settings › School profile): one name everywhere (owner's decision,
 * 10 December): the PDFs, the e-mails, the page titles, the sign-in and /apply headers. The Myanmar
 * name is shown on web pages only: dompdf can't lay out Myanmar script.
 *
 * Read once per request (a scoped instance). When the database can't be reached (an error page),
 * the defaults are used.
 */
class SchoolProfile
{
    public const DEFAULTS = [
        'institution_name' => 'Yangon Adventist Seminary',
        'institution_name_my' => '',
        'institution_address' => '34, Natmauk Lane (1) Bahan, Yangon 11201',
        'institution_phone' => '09 787 6666 19',
        'institution_email' => 'info@yasis.education',
    ];

    /** @var array<string, string> */
    private array $values;

    public function __construct(bool $read = true)
    {
        $values = self::DEFAULTS;
        if ($read) {
            try {
                foreach (SystemSetting::whereIn('key', array_keys(self::DEFAULTS))->pluck('value', 'key') as $key => $value) {
                    $values[$key] = (string) $value;
                }
            } catch (Throwable) {
                // No database (an error page while it is down): the defaults.
            }
        }
        $this->values = $values;
    }

    public static function current(): self
    {
        return app(self::class);
    }

    /** The defaults, without reading the database: for the 500 page (the database may be what failed). */
    public static function useDefaults(): void
    {
        app()->instance(self::class, new self(false));
    }

    /** After a save, so the rest of the request sees the new values. */
    public static function refresh(): void
    {
        app()->forgetInstance(self::class);
    }

    public function nameEn(): string
    {
        return trim($this->values['institution_name']) !== '' ? $this->values['institution_name'] : self::DEFAULTS['institution_name'];
    }

    public function nameMy(): ?string
    {
        return trim($this->values['institution_name_my']) !== '' ? $this->values['institution_name_my'] : null;
    }

    public function address(): string
    {
        return $this->values['institution_address'];
    }

    public function phone(): string
    {
        return $this->values['institution_phone'];
    }

    public function email(): string
    {
        return $this->values['institution_email'];
    }

    /** "Address · Phone … · e-mail", the parts that are filled in. */
    public function contactLine(string $phoneLabel = 'Phone'): string
    {
        return implode(' · ', array_filter([
            $this->address(),
            $this->phone() !== '' ? $phoneLabel.' '.$this->phone() : '',
            $this->email(),
        ], fn ($part) => $part !== ''));
    }
}
