<?php

/**
 * Phase 15C — Participant Review Submission UI. User-facing strings for
 * submitting a Review of a completed Interaction via
 * App\Services\ReviewService::submit(), called from
 * App\Http\Livewire\Interactions\MyInteractions::submitReview(). Every key
 * here corresponds either to a UI state (label/button/success message) or
 * to an App\Exceptions\Review\ReviewException::$reason value — never a raw
 * exception message, and never any phone/Telegram/identity-document detail
 * (Review never stores any of those).
 */
return [
    'open_button' => 'Leave a review',
    'rating_label' => 'Rating',
    'rating_placeholder' => 'Select a rating',
    'body_label' => 'Comments (optional)',
    'body_placeholder' => 'Share details of your experience (optional, up to 2000 characters)...',
    'submit_button' => 'Submit review',
    'cancel_button' => 'Cancel',

    'your_review_label' => 'Your review',
    'review_about_you_label' => 'Review about you',
    'rating_summary' => ':rating / 5',
    'submitted_at_label' => 'Submitted on',

    'submit_success' => 'Thank you, your review has been submitted.',
    'not_authorized' => 'You are not able to submit a review for this interaction.',
    'interaction_not_found' => 'This interaction is no longer available.',
    'interaction_not_completed' => 'A review can only be submitted after the interaction is completed.',
    'duplicate_review' => 'You have already submitted a review for this interaction.',
    'rating_invalid' => 'Please select a rating from 1 to 5.',
    'body_invalid' => 'Please shorten your comments to 2000 characters or fewer.',
];
