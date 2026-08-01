<?php

/**
 * Phase 15B-B1 — user-facing strings for Report submission (Advertisement/
 * Interaction/User targets) via App\Services\ReportService::submit(). Every
 * key here corresponds either to a UI state (category option label/button/
 * success message) or to an App\Exceptions\Report\ReportException::$reason
 * value — never a raw exception message, and never any phone/Telegram/
 * identity-document detail (Report never stores any of those).
 */
return [
    'category_abuse' => 'Abuse',
    'category_fraud' => 'Fraud',
    'category_impersonation' => 'Impersonation',
    'category_harassment' => 'Harassment',
    'category_unsafe_behavior' => 'Unsafe behavior',
    'category_policy_violation' => 'Policy violation',
    'category_other' => 'Other',

    'category_label' => 'Reason',
    'category_placeholder' => 'Select a reason',
    'category_required' => 'Please select a reason.',
    'explanation_label' => 'Additional details (optional)',
    'explanation_placeholder' => 'Describe what happened (optional, up to 2000 characters)...',

    'report_advertisement_button' => 'Report this advertisement',
    'report_user_button' => 'Report this user',
    'report_interaction_button' => 'Report',
    'report_review_button' => 'Report this review',
    'submit_button' => 'Submit report',
    'cancel_button' => 'Cancel',

    'submit_success' => 'Thank you, your report has been submitted for review.',
    'duplicate_open_report' => 'You already have an open report for this. Our team is already reviewing it.',
    'explanation_invalid' => 'Please shorten your explanation to 2000 characters or fewer.',
    'reportable_not_found' => 'This can no longer be reported.',
    'not_authorized' => 'You are not able to report this.',
];
