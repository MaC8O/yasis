<?php

// Error pages (advisor review, 4 December 2026, point 5). Public pages show them in the visitor's
// language (English or Myanmar); staff pages in English.
return [
    'code' => 'Error :code',
    '403' => ['title' => 'You can’t open this page', 'body' => 'This page is for another role, or what you asked for isn’t yours to see.'],
    '404' => ['title' => 'Page not found', 'body' => 'The address may be mistyped, or the page has moved.'],
    '419' => ['title' => 'This page has expired', 'body' => 'For your security, the page expired after a while without use. Go back, reload the page and try again.'],
    '500' => ['title' => 'Something went wrong', 'body' => 'The school system had a problem with this request. Please try again in a few minutes. If it keeps happening, tell the school office.'],
    'dashboard' => 'Back to your dashboard',
    'home' => 'Go to the home page',
    'registration' => 'Go to online registration',
];
