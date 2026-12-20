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

// Trims standard whitespace and common invisible Unicode characters (NBSP, zero-width, BOM).
function wpm_clean_text($value) {
  return preg_replace('/^[\s\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+|[\s\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+$/u', '', (string) $value);
}

// Parses "Name <email>" or a plain address into [name, email].
function wpm_parse_mailbox($value) {
  $value = wpm_clean_text($value);
  if (preg_match('/^(.*)<([^>]+)>$/', $value, $m)) {
    return [trim(wpm_clean_text($m[1]), " \t\"'"), wpm_clean_text($m[2])];
  }
  return ['', $value];
}

// Parses a comma- or semicolon-separated list of addresses (respecting quoted display names),
// stripping display names and invisible whitespace.
function wpm_parse_addresses($value) {
  $addresses = [];
  $parts = [];
  $current = '';
  $in_quotes = false;
  $escaped = false;
  $raw = (string) $value;
  $len = strlen($raw);
  for ($i = 0; $i < $len; $i++) {
    $ch = $raw[$i];
    if ($escaped) {
      $current .= $ch;
      $escaped = false;
      continue;
    }
    if ($ch === '\\' && $in_quotes) {
      $current .= $ch;
      $escaped = true;
      continue;
    }
    if ($ch === '"') {
      $in_quotes = !$in_quotes;
      $current .= $ch;
      continue;
    }
    if (!$in_quotes && ($ch === ',' || $ch === ';')) {
      $parts[] = $current;
      $current = '';
      continue;
    }
    $current .= $ch;
  }
  $parts[] = $current;

  foreach ($parts as $part) {
    $part = wpm_clean_text($part);
    if ($part === '') {
      continue;
    }
    if (preg_match('/<([^>]+)>/', $part, $m)) {
      $addresses[] = wpm_clean_text($m[1]);
    } else {
      $addresses[] = $part;
    }
  }
  return $addresses;
}

// Deduplicates email addresses case-insensitively while preserving order and original casing.
function wpm_unique_addresses($addresses) {
  $unique = [];
  $seen = [];
  foreach ($addresses as $address) {
    $key = strtolower($address);
    if ($address === '' || isset($seen[$key])) {
      continue;
    }
    $seen[$key] = true;
    $unique[] = $address;
  }
  return $unique;
}
