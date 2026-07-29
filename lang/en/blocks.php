<?php

/**
 * Phase 15B-B1 — user-facing strings for Block/Unblock via
 * App\Services\UserBlockService. Every key here corresponds either to a UI
 * state (button/status label) or to an
 * App\Exceptions\UserBlock\UserBlockException::$reason value — never a raw
 * exception message, and never any phone/Telegram/identity-document detail.
 */
return [
    'block_button' => 'Block user',
    'unblock_button' => 'Unblock user',
    'blocked_status_label' => 'You have blocked this user.',
    'confirm_message' => 'Blocking this user will cancel any pending contact requests between you. Accepted contact requests and existing interactions will not be affected. Continue?',
    'block_success' => 'This user has been blocked.',
    'unblock_success' => 'This user has been unblocked.',
    'not_authorized' => 'You cannot block or unblock this user.',
    'target_not_found' => 'This user is no longer available.',
    'not_blocked' => 'This user is not currently blocked.',
];
