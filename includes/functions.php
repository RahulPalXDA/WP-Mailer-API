<?php
// Helper functions: configuration access, URL security and address parsing.

if (!defined('ABSPATH')) {
  exit;
}

function wpm_is_secure_url($url) {
  $parts = parse_url($url);
  $scheme = strtolower($parts['scheme'] ?? '');
  if ($scheme === 'https') {
    return true;
  }
  if ($scheme === 'http') {
    // cleartext is only acceptable for local testing
    return in_array(strtolower($parts['host'] ?? ''), ['localhost', '127.0.0.1', '::1'], true);
  }
  return false;
}

function wpm_api_url() {
  $url = defined('MAILER_API_URL') ? MAILER_API_URL : get_option('wpm_api_url', '');
  // Insecure URLs disable the override entirely, so the API token
  // and email contents are never sent in cleartext.
  return wpm_is_secure_url($url) ? $url : '';
}

function wpm_sanitize_api_url($value) {
  $value = trim($value);
  if (!wpm_is_secure_url($value)) {
    add_settings_error('wpm_settings', 'wpm_api_url', 'API URL must use HTTPS (http:// is allowed only for localhost). The setting was not saved.');
    return '';
  }
  return esc_url_raw($value);
}

function wpm_api_token() {
  return defined('MAILER_API_TOKEN') ? MAILER_API_TOKEN : get_option('wpm_api_token', '');
}

function wpm_from_email() {
  return defined('MAILER_FROM_EMAIL') ? MAILER_FROM_EMAIL : get_option('wpm_from_email', '');
}

function wpm_from_name() {
  return defined('MAILER_FROM_NAME') ? MAILER_FROM_NAME : get_option('wpm_from_name', '');
}

// Parses "Name <email>" or a plain address into [name, email].
function wpm_parse_mailbox($value) {
  if (preg_match('/^(.*)<([^>]+)>$/', trim($value), $m)) {
    return [trim($m[1], " \t\"'"), trim($m[2])];
  }
  return ['', trim($value)];
}

// Parses a comma-separated list of addresses, stripping display names.
function wpm_parse_addresses($value) {
  $addresses = [];
  foreach (explode(',', $value) as $part) {
    $part = trim($part);
    if ($part === '') {
      continue;
    }
    if (preg_match('/<([^>]+)>/', $part, $m)) {
      $addresses[] = trim($m[1]);
    } else {
      $addresses[] = $part;
    }
  }
  return $addresses;
}
