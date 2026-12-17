<?php

declare(strict_types=1);

return [
    'login_title' => 'Sign in · Qidus Finance & Asset',
    'brand_eyebrow' => 'FINANCE · ASSETS · INVENTORY',
    'brand_headline_1' => 'Good decisions',
    'brand_headline_2' => 'start with a',
    'brand_headline_accent' => 'clear picture.',
    'brand_lead' => 'One dependable place to manage your organization’s money and resources.',
    'brand_footer' => 'Standalone by design. Ready to work together.',
    'workspace_eyebrow' => 'YOUR ORGANIZATION WORKSPACE',
    'welcome_back' => 'Welcome back',
    'login_subtitle' => 'Sign in with your Qidus account to continue.',
    'username' => 'Username',
    'username_placeholder' => 'Enter your username',
    'password' => 'Password',
    'password_placeholder' => 'Enter your password',
    'password_reset_hint' => 'Contact your Super Administrator to reset access.',
    'security_note' => 'Your connection is protected. Access is managed by your organization.',
    'copyright' => '© :year Qidus Finance & Asset',

    // Login errors
    'err_csrf' => 'Your sign-in form expired. Refresh the page and try again.',
    'err_invalid_input' => 'Enter a valid username and password.',
    'err_empty_input' => 'Enter your username and password.',
    'err_rate_limit' => 'Too many sign-in attempts. Please wait before trying again.',
    'err_bad_credentials' => 'Username or password is incorrect.',
    'err_unavailable' => 'Sign-in is temporarily unavailable. Please try again.',
    'setup_complete_notice' => 'Initial setup is complete. Sign in with the Super Administrator account you just created.',

    // Installer
    'install_title' => 'Initial setup · Qidus',
    'install_eyebrow' => 'ONE-TIME INITIAL SETUP',
    'install_headline_1' => 'Start with a',
    'install_headline_accent' => 'secure foundation.',
    'install_lead' => 'Create the first technical administrator for this installation. This setup becomes unavailable after completion.',
    'install_brand_footer' => 'One organization · Standalone by design',
    'install_form_eyebrow' => 'INSTALLATION',
    'install_heading' => 'Create Super Administrator',
    'install_subtitle' => 'This account can manage identities and platform access. It does not receive Finance, Asset, Inventory, Procurement, approval, or business-report access.',
    'install_key' => 'One-time installation key',
    'admin_name' => 'Administrator name',
    'email' => 'Email',
    'email_optional_note' => '(optional; not used to sign in)',
    'password_min_note' => '(at least 12 characters)',
    'confirm_password' => 'Confirm password',
    'complete_setup' => 'Complete setup',
    'install_security_note' => 'Keep the installation key outside the public web root. Setup is permanently disabled after the first administrator is created.',
    'install_footer_right' => 'Initial setup',

    // Installer errors
    'install_err_csrf' => 'Setup form expired. Reload and try again.',
    'install_err_key' => 'Setup could not be authorized. Check the installation instructions.',
    'install_err_rate' => 'Too many setup attempts. Wait before trying again.',
    'install_err_fields' => 'Complete all required fields with valid text.',
    'install_err_email_type' => 'Email must be text.',
    'install_err_username' => 'Choose a username of 3–64 letters, numbers, dots, dashes or underscores.',
    'install_err_display_name' => 'Display name is required and must be 160 characters or fewer.',
    'install_err_email' => 'Email address is invalid.',
    'install_err_confirm' => 'Password confirmation does not match.',
    'install_err_failed' => 'Setup could not be completed. Verify the database and installation settings.',
];
