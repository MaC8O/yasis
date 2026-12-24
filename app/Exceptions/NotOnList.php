<?php

namespace App\Exceptions;

use Illuminate\Http\RedirectResponse;

/**
 * A teacher's save with a student who isn't on the list (any more): the student left or was moved
 * while the page was open. Nothing is saved. The page comes back with everything that was typed, and
 * what was typed for the students no longer on it is shown under the warning ('not_saved').
 * Thrown by App\Services\ClassCheck, which writes the audit entry first.
 */
class NotOnList extends ActionRefused
{
    /** @param  list<array{name: string, typed: string}>  $typed */
    public function __construct(string $message, private readonly array $typed = [], private readonly ?string $to = null)
    {
        parent::__construct($message);
    }

    public function render(): RedirectResponse
    {
        return ($this->to ? redirect($this->to)->withInput()->with('warning', $this->getMessage()) : parent::render())->with('not_saved', $this->typed);
    }
}
