<?php

return [
    // Bot replies
    'start_no_token' => 'Please open this bot using the link from your account settings page.',
    'invalid_or_expired' => 'This link has expired or is invalid. Please generate a new one from your account settings.',
    'already_linked' => 'This Telegram account is already linked to a different user.',
    'link_success' => 'Your Telegram account has been linked successfully.',

    // /browse
    'browse_empty' => 'No advertisements are available right now.',
    'browse_item' => "#:id (:type) :title\n:origin → :destination",

    // Automatic publish broadcast (Slice 11E-1)
    'publish_item' => "New listing published!\n#:id (:type) :title\n:origin → :destination",

    // Personal moderation-result notification (Phase 16B) — sent only to
    // the advertisement's own owner, never the public group/channel; never
    // includes the moderator identity, internal notes, or any internal id.
    'notify_ad_approved' => 'Good news! Your advertisement ":title" has been approved and published.',
    'notify_ad_rejected' => "Your advertisement \":title\" was not approved.\nReason: :reason",
    'notify_ad_rejected_no_reason' => 'No reason was provided.',

    // Personal moderation-result notification (Phase 16C) — sent only to
    // the applicant, never staff; never includes the reviewer identity,
    // internal notes, passport/document data, or any internal id.
    'notify_verification_approved' => 'Good news! Your Registered Traveler request (:origin → :destination) has been approved.',
    'notify_verification_rejected' => "Your Registered Traveler request (:origin → :destination) was not approved.\nReason: :reason",
    'notify_verification_rejected_no_reason' => 'No reason was provided.',

    // /pendingads, /pendingverifications (Slice 11F-1) — Staff-only, read-only
    'staff_not_authorized' => 'You are not authorized to use this command.',
    'staff_pendingads_empty' => 'No advertisements are pending review right now.',
    'staff_pendingads_item' => "#:id (:type) :title\n:origin → :destination\nOwner: :owner",
    'staff_pendingverifications_empty' => 'No traveler verification requests are pending review right now.',
    'staff_pendingverifications_item' => "#:id\n:origin → :destination (:date)\nOwner: :owner",

    // /staffapprovead, /staffrejectad (Slice 11F-2) — Staff-only
    'staff_invalid_advertisement_id' => 'Please provide a valid advertisement id, e.g. /staffapprovead 42.',
    'staff_ad_not_found' => 'No such advertisement was found.',
    'staff_ad_not_pending' => 'This advertisement is not currently pending review.',
    'staff_moderation_in_progress' => 'This advertisement is already being moderated. Please try again shortly.',
    'staff_invalid_reject_reason' => 'That reason is not valid: :error',
    'staff_approve_success' => 'Advertisement #:id has been approved and published.',
    'staff_reject_success' => 'Advertisement #:id has been rejected.',

    // /staffapproveverification, /staffrejectverification (Slice 11F-3) — Staff-only
    'staff_invalid_verification_id' => 'Please provide a valid verification id, e.g. /staffapproveverification 42.',
    'staff_verification_not_found' => 'No such traveler verification request was found.',
    'staff_verification_not_pending' => 'This traveler verification request is not currently pending review.',
    'staff_approve_verification_success' => 'Traveler verification #:id has been approved.',
    'staff_reject_verification_success' => 'Traveler verification #:id has been rejected.',

    // /mystatus
    'not_linked' => 'Your Telegram account is not linked yet. Open your account settings page on the website and use the generated link to connect it.',
    'mystatus_empty' => 'You have no traveler verification requests.',
    'mystatus_item' => "#:id [:status]\n:origin → :destination (:date)",

    // /post (Slice 11C-B-1) — conversation prompts
    'post_draft_already_active' => 'You already have an unfinished advertisement draft. Reply /cancel to discard it, or keep answering to finish it.',
    'post_no_active_draft' => 'You have no advertisement draft in progress.',
    'post_cancelled' => 'Your advertisement draft has been discarded.',
    'post_invalid_value' => 'That value is not valid: :error Please try again.',
    'post_required_field' => 'This field is required and cannot be skipped. Please provide a value.',
    'post_prompt_type' => 'What type of advertisement is this? Reply with: cargo, traveler, or companion.',
    'post_prompt_title' => 'What is the advertisement title?',
    'post_prompt_origin_country' => 'Origin country code (2 letters), or - to skip.',
    'post_prompt_origin_city' => 'Origin city, or - to skip.',
    'post_prompt_destination_country' => 'Destination country code (2 letters), or - to skip.',
    'post_prompt_destination_city' => 'Destination city, or - to skip.',
    'post_prompt_travel_date' => 'Travel date (YYYY-MM-DD), or - to skip.',
    'post_prompt_description' => 'Description, or - to skip.',
    'post_prompt_price' => 'Price, or - to skip.',
    'post_prompt_currency' => 'Currency code (e.g. CAD), or - to skip.',

    // /post — summary shown at the final step
    'post_summary_title' => 'Please review your advertisement:',
    'post_summary_line' => ':field: :value',
    'post_summary_footer' => 'Reply /confirm to submit this advertisement, or /cancel to discard it.',
    'post_field_type' => 'Type',
    'post_field_title' => 'Title',
    'post_field_origin_country' => 'Origin country',
    'post_field_origin_city' => 'Origin city',
    'post_field_destination_country' => 'Destination country',
    'post_field_destination_city' => 'Destination city',
    'post_field_travel_date' => 'Travel date',
    'post_field_description' => 'Description',
    'post_field_price' => 'Price',
    'post_field_currency' => 'Currency',

    // /confirm (Slice 11C-B-2)
    'post_confirm_in_progress' => 'Your previous request is still being processed. Please wait a moment and try /confirm again.',
    'post_confirm_unlinked' => 'Your Telegram account is no longer linked to a website account. Please link it again from your account settings, then start over with /post.',
    'post_not_authorized' => 'Your account is not currently allowed to post advertisements. Please check your account status and try again.',
    'post_invalid_draft' => 'Something is wrong with this draft. Please /cancel it and start over with /post.',

    // /myads, /canceladvertisement, /confirmcancel, /abortcancel (Phase 16D)
    // — owner-only Advertisement cancellation flow
    'myads_title' => 'Your cancellable listings:',
    'myads_empty' => 'You have no advertisements that can currently be cancelled.',
    'myads_item' => "#:id (:type) :title [:status]",
    'myads_footer' => 'Reply /canceladvertisement <id> to start cancelling one of the listings above.',
    'cancel_invalid_id' => 'Please provide a valid advertisement id, e.g. /canceladvertisement 42.',
    'cancel_not_found' => 'No cancellable advertisement was found with that id.',
    'cancel_confirm_prompt' => 'Are you sure you want to cancel ":title"? Reply /confirmcancel to proceed, or /abortcancel to keep it.',
    'cancel_confirm_in_progress' => 'Your previous request is still being processed. Please wait a moment and try /confirmcancel again.',
    'cancel_nothing_pending' => 'You have no pending cancellation to confirm. Use /myads to see your cancellable listings.',
    'cancel_not_authorized' => 'You are not able to cancel this advertisement.',
    'cancel_not_cancelable' => 'This advertisement can no longer be cancelled.',
    'cancel_aborted' => 'Cancellation aborted. Your advertisement was not changed.',
    'cancel_success' => 'Your advertisement ":title" has been cancelled.',

    // /editads, /editad, /confirmedit, /abortedit (Phase 16E) — owner-only
    // Advertisement editing flow
    'edit_title' => 'Your editable listings:',
    'edit_empty' => 'You have no advertisements that can currently be edited.',
    'edit_item' => "#:id (:type) :title [:status]",
    'edit_footer' => 'Reply /editad <id> to start editing one of the listings above.',
    'edit_invalid_id' => 'Please provide a valid advertisement id, e.g. /editad 42.',
    'edit_not_found' => 'No editable advertisement was found with that id.',
    'edit_session_already_active' => 'You already have an unfinished edit in progress. Reply /confirmedit to save it, or /abortedit to discard it.',
    'edit_started' => 'Editing ":title". Reply - at any step to keep the current value.',
    'edit_prompt_type' => "Current type: :current\nNew type (cargo/traveler/companion), or - to keep it.",
    'edit_prompt_title' => "Current title: :current\nNew title, or - to keep it.",
    'edit_prompt_origin_country' => "Current origin country: :current\nNew origin country code (2 letters), or - to keep it.",
    'edit_prompt_origin_city' => "Current origin city: :current\nNew origin city, or - to keep it.",
    'edit_prompt_destination_country' => "Current destination country: :current\nNew destination country code (2 letters), or - to keep it.",
    'edit_prompt_destination_city' => "Current destination city: :current\nNew destination city, or - to keep it.",
    'edit_prompt_travel_date' => "Current travel date: :current\nNew travel date (YYYY-MM-DD), or - to keep it.",
    'edit_prompt_description' => "Current description: :current\nNew description, or - to keep it.",
    'edit_prompt_price' => "Current price: :current\nNew price, or - to keep it.",
    'edit_prompt_currency' => "Current currency: :current\nNew currency code (e.g. CAD), or - to keep it.",
    'edit_invalid_value' => 'That value is not valid: :error Please try again.',
    'edit_no_active_session' => 'You have no advertisement edit in progress.',
    'edit_aborted' => 'Your advertisement edit has been discarded. No changes were saved.',
    'edit_summary_title' => 'Please review your changes:',
    'edit_summary_line' => ':field: :old → :new',
    'edit_summary_no_changes' => 'No fields were changed.',
    'edit_summary_footer' => 'Reply /confirmedit to save these changes, or /abortedit to discard them.',
    'edit_confirm_in_progress' => 'Your previous request is still being processed. Please wait a moment and try /confirmedit again.',
    'edit_nothing_pending' => 'You have no edit in progress to confirm. Use /editads to see your editable listings.',
    'edit_not_authorized' => 'You are not able to edit this advertisement.',
    'edit_not_editable' => 'This advertisement can no longer be edited.',
    'edit_no_changes' => 'No changes were made, so nothing was saved.',
    'edit_success' => 'Your advertisement ":title" has been updated.',
    'edit_blocked_by_ad_draft' => 'You have an unfinished advertisement draft in progress. Finish it with /confirm, or discard it with /cancel, before starting /editad.',
    'edit_blocked_by_verify_draft' => 'You have an unfinished Registered Traveler request in progress. Finish it with /confirmverification, or discard it with /cancelverification, before starting /editad.',

    // /verify (Slice 11D-2) — conversation prompts
    'verify_blocked_by_ad_draft' => 'You have an unfinished advertisement draft in progress. Finish it with /confirm, or discard it with /cancel, before starting /verify.',
    'post_blocked_by_verify_draft' => 'You have an unfinished Registered Traveler request in progress. Finish it with /confirmverification, or discard it with /cancelverification, before starting /post.',
    'post_blocked_by_edit_draft' => 'You have an unfinished advertisement edit in progress. Finish it with /confirmedit, or discard it with /abortedit, before starting /post.',
    'verify_blocked_by_edit_draft' => 'You have an unfinished advertisement edit in progress. Finish it with /confirmedit, or discard it with /abortedit, before starting /verify.',
    'verify_draft_already_active' => 'You already have an unfinished Registered Traveler request. Reply /cancelverification to discard it, or keep answering to finish it.',
    'verify_no_active_draft' => 'You have no Registered Traveler request in progress.',
    'verify_cancelled' => 'Your Registered Traveler request has been discarded.',
    'verify_invalid_value' => 'That value is not valid: :error Please try again.',
    'verify_required_field' => 'This field is required and cannot be skipped. Please provide a value.',
    'verify_prompt_origin_country' => 'Origin country code (2 letters), or - to skip.',
    'verify_prompt_origin_city' => 'Origin city, or - to skip.',
    'verify_prompt_destination_country' => 'Destination country code (2 letters), or - to skip.',
    'verify_prompt_destination_city' => 'Destination city, or - to skip.',
    'verify_prompt_flight_date' => 'Flight date (YYYY-MM-DD).',
    'verify_prompt_contact_phone' => 'Contact phone number, or - to skip.',
    'verify_prompt_notes' => 'Any additional notes, or - to skip.',

    // /verify — summary shown at the final step
    'verify_summary_title' => 'Please review your Registered Traveler request:',
    'verify_summary_line' => ':field: :value',
    'verify_summary_footer' => 'Reply /confirmverification to submit this request, or /cancelverification to discard it.',
    'verify_field_origin_country' => 'Origin country',
    'verify_field_origin_city' => 'Origin city',
    'verify_field_destination_country' => 'Destination country',
    'verify_field_destination_city' => 'Destination city',
    'verify_field_flight_date' => 'Flight date',
    'verify_field_contact_phone' => 'Contact phone',
    'verify_field_notes' => 'Notes',

    // /confirmverification (Slice 11D-3)
    'verify_confirm_in_progress' => 'Your previous request is still being processed. Please wait a moment and try /confirmverification again.',
    'verify_confirm_unlinked' => 'Your Telegram account is no longer linked to a website account. Please link it again from your account settings, then start over with /verify.',
    'verify_not_authorized' => 'Your account is not currently allowed to submit a Registered Traveler request. Please check your account status and try again.',
    'verify_invalid_draft' => 'Something is wrong with this draft. Please /cancelverification it and start over with /verify.',
    'verify_confirm_success' => 'Your Registered Traveler request #:id has been submitted. Current status: :status',

    // /cancelverification — cancelling an already-submitted request (Slice 11D-4)
    'verify_cancel_in_progress' => 'Your previous request is still being processed. Please wait a moment and try /cancelverification again.',
    'verify_nothing_to_cancel' => 'You have no Registered Traveler request that can be cancelled right now.',
    'verify_cancel_multiple' => 'You have more than one request that can be cancelled. Reply with the id you want to cancel, e.g. /cancelverification 42:',
    'verify_cancel_multiple_footer' => 'Reply /cancelverification <id> to cancel one of the requests above.',
    'verify_cancel_candidate_line' => "#:id [:status]\n:origin → :destination (:date)",
    'verify_cancel_not_found' => 'No cancellable Registered Traveler request was found with that id.',
    'verify_cancel_not_cancelable' => 'This request can no longer be cancelled.',
    'verify_cancel_success' => 'Your Registered Traveler request #:id has been cancelled.',

    // Web linking page
    'link_page_title' => 'Link Telegram Account',
    'link_instructions' => 'Generate a one-time link below and open it to connect your Telegram account.',
    'link_button' => 'Generate Link',
    'link_expires_note' => 'This link expires in 10 minutes and can only be used once.',
    'link_unavailable' => 'Telegram linking is not available right now.',
    'status_not_connected' => 'Telegram is not connected',
    'status_connected' => 'Telegram is connected',
    'connect_cta' => 'Connect Telegram',
    'reconnect_cta' => 'Generate a new connection link',
    'reconnect_helper' => 'You can generate a new link to connect another Telegram account. Your current connection remains active until the new link is confirmed.',
    'activate_cta' => 'Activate account with Telegram',

    // Telegram activation page (Slice 4 — Kolehchi registration redesign)
    'activation_page_title' => 'Telegram Activation',
    'activation_intro' => 'Get a one-time code from our Telegram bot to activate your account.',
    'activation_send_button' => 'Send activation code',
    'activation_resend_button' => 'Resend code',
    'activation_code_sent' => 'A code was sent to your Telegram. It expires in 10 minutes.',
    'activation_code_label' => 'Activation code',
    'activation_verify_button' => 'Activate',
    'activation_resend_cooldown' => 'You can request a new code in :seconds seconds.',
    'activation_code_message' => "Your Kolehchi activation code is: :code\nIt expires in :minutes minutes. Do not share this code with anyone.",

    // Activation error messages — see App\Exceptions\Telegram\TelegramActivationException
    'activation_already_activated' => 'Your account is already Telegram-activated.',
    'activation_not_eligible' => 'Please complete email verification and your profile before activating Telegram.',
    'activation_not_linked' => 'Please connect your Telegram account first.',
    'activation_cooldown_active' => 'Please wait before requesting another code.',
    'activation_invalid_or_expired' => 'This code is invalid or has expired. Please request a new one.',
    'activation_invalid_code' => 'Incorrect code. Please try again.',
    'activation_max_attempts_exceeded' => 'Too many incorrect attempts. Please request a new code.',
];
