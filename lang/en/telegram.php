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

    // /mystatus
    'not_linked' => 'Your Telegram account is not linked yet. Open your account settings page on the website and use the generated link to connect it.',
    'mystatus_empty' => 'You have no traveler verification requests.',
    'mystatus_item' => "#:id [:status]\n:origin → :destination (:date)",

    // Web linking page
    'link_page_title' => 'Link Telegram Account',
    'link_instructions' => 'Generate a one-time link below and open it to connect your Telegram account.',
    'link_button' => 'Generate Link',
    'link_expires_note' => 'This link expires in 10 minutes and can only be used once.',
    'link_unavailable' => 'Telegram linking is not available right now.',
];
