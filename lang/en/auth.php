<?php

return [
    // Registration
    'register_title' => 'Register',
    'name' => 'Name',
    'username' => 'Username',
    'email' => 'Email',
    'phone' => 'Phone Number',
    'password' => 'Password',
    'password_confirmation' => 'Confirm Password',
    'submit_register' => 'Register',
    'have_account' => 'Already have an account?',
    'login_link' => 'Log in',
    'email_domain_not_allowed' => 'Registration is currently only available with a gmail.com, yahoo.com, icloud.com, hotmail.com, or outlook.com email address.',
    'username_reserved' => 'This username is reserved and cannot be used.',
    'username_taken' => 'This username is already taken.',
    'username_format_invalid' => 'Username can only contain English letters, numbers, and _.',

    // Login
    'login_title' => 'Log in',
    'remember_me' => 'Remember me',
    'submit_login' => 'Log in',
    'forgot_password' => 'Forgot your password?',
    'no_account' => "Don't have an account?",
    'register_link' => 'Register',
    'invalid_credentials' => 'These credentials do not match our records.',
    'too_many_attempts' => 'Too many login attempts. Please try again in :seconds seconds.',
    'too_many_attempts_generic' => 'Too many attempts.',
    'too_many_attempts_wait' => 'Too many attempts; please try again in :seconds seconds.',
    'account_not_active' => 'Your account is not active.',

    // Forgot password
    'forgot_password_title' => 'Reset Password',
    'send_reset_link' => 'Send Reset Link',
    'reset_link_sent' => 'If that email exists in our system, a reset link has been sent.',

    // Reset password
    'reset_password_title' => 'Set a New Password',
    'new_password' => 'New Password',
    'submit_new_password' => 'Reset Password',
    'invalid_reset_token' => 'This password reset link is invalid or has expired.',
    'invalid_verification_link' => 'This email verification link is invalid.',
    'unauthenticated' => 'You must be logged in to perform this action.',
    'confirm_loading' => 'Confirming...',

    // Email verification
    'verify_email_title' => 'Verify Email',
    'verify_email_body' => 'Before continuing, please verify your email address. A verification link has been sent to your email.',
    'resend_verification' => 'Resend Verification Email',
    'verification_link_sent' => 'A new verification link has been sent.',
    'logout' => 'Log out',

    // Password confirmation (Re-authentication)
    'confirm_password_title' => 'Confirm Password',
    'confirm_password_body' => 'For your security, please confirm your password to continue.',
    'confirm' => 'Confirm',
    'password_incorrect' => 'The provided password is incorrect.',

    // Account status / access
    'account_suspended_or_banned' => 'Your account is suspended or banned and cannot perform this action.',
    'admin_access_denied' => 'Access to the admin panel is not allowed.',
    // Account verification email (Notification) text — Revision 4 item 12:
    // kept structurally parallel to lang/fa/auth.php so this English variant
    // can be enabled later purely by switching the app's active locale, with
    // no PHP code changes required.
    'verify_email_mail_subject' => 'Verify Email Address',
    'verify_email_mail_greeting' => 'Hello!',
    'verify_email_mail_line1' => 'Please click the button below to verify your email address.',
    'verify_email_mail_action' => 'Verify Email Address',
    'verify_email_mail_line2' => 'If you did not create an account, no further action is required.',
    'verify_email_mail_salutation' => 'Regards,',

    // Password reset notification email text.
    'reset_password_mail_subject' => 'Reset Password Notification',
    'reset_password_mail_greeting' => 'Hello!',
    'reset_password_mail_line1' => 'You are receiving this email because we received a password reset request for your account.',
    'reset_password_mail_action' => 'Reset Password',
    'reset_password_mail_line2' => 'This password reset link will expire in :count minutes.',
    'reset_password_mail_line3' => 'If you did not request a password reset, no further action is required.',
    'reset_password_mail_salutation' => 'Regards,',
];
