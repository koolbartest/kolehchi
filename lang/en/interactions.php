<?php

/**
 * Phase 14C — user-facing strings for the unified "My Interactions" page
 * (App\Http\Livewire\Interactions\MyInteractions). Every key here
 * corresponds either to a UI state (button/status label/timestamp label)
 * or to an App\Exceptions\Interaction\InteractionException::$reason value
 * thrown by App\Services\InteractionService (Phase 14B) — never a raw
 * exception message, and never any phone/Telegram detail (Interaction has
 * no such column at all).
 */
return [
    'page_title' => 'My Interactions',
    'empty' => 'You have no interactions yet.',
    'advertisement_unavailable' => 'This advertisement is no longer available.',
    'unknown_user' => 'Unknown user',

    'role_owner' => 'You are the advertisement owner',
    'role_requester' => 'You are the requester',
    'counterparty_label' => 'With: :name',

    'status_active' => 'Active',
    'status_completed' => 'Completed',
    'status_disputed' => 'Disputed',
    'status_cancelled' => 'Cancelled',

    'created_at_label' => 'Started',
    'own_confirmed_at_label' => 'You confirmed on',
    'other_confirmed_at_label' => 'Other party confirmed on',
    'completed_at_label' => 'Completed on',
    'disputed_at_label' => 'Disputed on',
    'cancelled_at_label' => 'Cancelled on',
    'dispute_reason_label' => 'Dispute reason',

    'confirm_button' => 'Confirm',
    'cancel_button' => 'Cancel',
    'dispute_open_button' => 'Open Dispute',
    'dispute_submit_button' => 'Submit Dispute',
    'dispute_form_cancel_button' => 'Close',
    'dispute_reason_input_label' => 'Reason for dispute',
    'dispute_reason_placeholder' => 'Describe what went wrong (10-1000 characters)...',

    'confirm_success' => 'Your confirmation has been recorded.',
    'cancel_success' => 'The interaction has been cancelled.',
    'dispute_success' => 'The dispute has been opened.',

    'not_authorized' => 'You are not able to perform this action for this interaction.',
    'not_active' => 'This interaction can no longer be updated.',
    'confirmation_exists' => 'This interaction can no longer be cancelled because a party has already confirmed.',
    'dispute_requires_prior_confirmation' => 'A dispute can only be opened after one party has confirmed.',
    'dispute_reason_invalid' => 'Please provide a dispute reason between 10 and 1000 characters.',
];
