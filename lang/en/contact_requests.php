<?php

/**
 * Phase 13B — user-facing strings for Contact Request creation. Every key
 * here corresponds either to a UI state (button/success/pending) or to a
 * ContactRequestException::$reason value thrown by
 * App\Services\ContactRequestService::request() (Phase 13A) — never a raw
 * exception message, and never any phone/Telegram detail.
 */
return [
    'request_button' => 'Request Contact',
    'login_to_request' => 'Log in to request contact',
    'success' => 'Your contact request has been sent.',
    'already_pending' => 'You already have a pending contact request for this advertisement.',
    'not_authorized' => 'You are not able to request contact for this advertisement.',
    'advertisement_not_found' => 'This advertisement is no longer available.',
    'advertisement_not_available' => 'This advertisement is no longer available.',
    'duplicate_pending_request' => 'You already have a pending contact request for this advertisement.',
];
