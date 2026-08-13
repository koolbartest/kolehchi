<?php

/**
 * Phase 13B — user-facing strings for Contact Request creation. Phase
 * 13C-2 adds the Received/Sent inbox-outbox pages and the accept/decline/
 * cancel lifecycle actions. Phase 13D adds the released-contact-details
 * reveal flow on an accepted request. Every key here corresponds either
 * to a UI state (button/success/pending/status label) or to a
 * ContactRequestException::$reason value thrown by
 * App\Services\ContactRequestService (Phase 13A/13C-1) — never a raw
 * exception message, and never any phone/Telegram detail. The one
 * exception is intentional: 'contact_phone_label'/'contact_telegram_label'
 * are labels only — the actual phone/Telegram value is always
 * interpolated separately by the Blade view from
 * ContactRequestService::releasedContact()'s return value, never stored
 * as a translation string itself.
 */
return [
    'request_button' => 'Request Contact',
    'login_to_request' => 'Log in to request contact',
    'success' => 'Your contact request has been sent.',
    'already_pending' => 'You already have a pending contact request for this advertisement.',
    'not_authorized' => 'You are not able to perform this action for this contact request.',
    'advertisement_not_found' => 'This advertisement is no longer available.',
    'advertisement_not_available' => 'This advertisement is no longer available.',
    'duplicate_pending_request' => 'You already have a pending contact request for this advertisement.',
    'not_pending' => 'This contact request can no longer be updated.',
    'expired' => 'This contact request has expired and can no longer be updated.',
    // Phase 15B-B1 — App\Services\ContactRequestService's guardNotBlocked()
    // reason (request()/accept()/releasedContact()); never mentions which
    // direction blocked the other.
    'blocked' => 'This action is not available between you and this user.',

    'received_title' => 'Received Contact Requests',
    'sent_title' => 'Sent Contact Requests',
    'received_empty' => 'You have not received any contact requests yet.',
    'sent_empty' => 'You have not sent any contact requests yet.',
    'advertisement_unavailable' => 'This advertisement is no longer available.',
    'unknown_user' => 'Unknown user',
    'requested_by' => 'Requested by :name',
    'request_sent_to' => 'Sent to :name',

    'status_pending' => 'Pending',
    'status_accepted' => 'Accepted',
    'status_declined' => 'Declined',
    'status_cancelled' => 'Cancelled',
    'status_expired' => 'Expired',

    'accept_button' => 'Accept',
    'decline_button' => 'Decline',
    'cancel_button' => 'Cancel',
    'accept_success' => 'Contact request accepted.',
    'decline_success' => 'Contact request declined.',
    'cancel_success' => 'Contact request cancelled.',

    'reveal_button' => 'Show contact details',
    'contact_details_title' => 'Contact details',
    'contact_phone_label' => 'Phone',
    'contact_telegram_label' => 'Telegram',
    'contact_email_label' => 'Email',
    'no_contact_method_available' => 'The advertisement owner has not made a contact method available for this request.',
];
