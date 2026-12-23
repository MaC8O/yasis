<?php

// The sign-in page (usability review MY-1), in English. lang/my/login.php has the same keys in Myanmar.
return [
    'page_title' => 'Sign in — ISMS',
    'system' => 'Integrated School Management System',
    'title' => 'Sign in to your account',
    'intro' => 'Staff sign in with their e-mail. Parents can use their e-mail or the phone number the school office set up. Students use their student ID.',
    'login' => 'Email, phone number or student ID',
    'password' => 'Password',
    'show' => 'Show',
    'hide' => 'Hide',
    'timed_out' => 'You were signed out because there was no activity for a while. Please sign in again.',
    'forgot' => 'Forgot your password?',
    'have_code' => 'I have a reset code',
    'forgot_ask_office' => 'Forgot password? Ask the office for a reset code',
    'submit' => 'Sign in',
    'new_title' => 'New to the school?',
    'apply' => 'Apply for admission online',
    'check' => 'Check an application',
    'secured' => 'Secured connection · sign-in attempts are monitored and limited',
    'minutes' => ':n minute(s)',
    'seconds' => ':n second(s)',
    'errors' => [
        'required' => 'Enter your e-mail address, phone number or student ID.',
        'failed' => 'These credentials do not match our records.',
        'locked' => 'This account is temporarily locked after too many failed sign-in attempts. Try again in :minutes minute(s), or contact the Admin office.',
        'inactive' => 'This account is not active. Please contact the Admin office.',
        'network' => 'Too many failed sign-in attempts from this network. Try again in :wait.',
        'identifier' => 'Too many failed sign-in attempts for this e-mail, phone number or student ID. Try again in :minutes minute(s), or contact the Admin office.',
    ],
    'attributes' => [
        'email' => 'email, phone number or student ID',
        'password' => 'password',
    ],
];
