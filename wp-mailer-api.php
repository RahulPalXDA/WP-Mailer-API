<?php
/**
 * Plugin Name: WP Mailer API
 * Description: Sends all wp_mail() emails through a remote mailer-php-api endpoint over HTTPS, instead of the local mail server. Useful when the WordPress server's SMTP ports are blocked. If no API is configured, WordPress's default wp_mail() is used.
 * Version: 1.2.0
 * Requires PHP: 7.4
 * License: GPLv2 or later
 */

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

// Only override wp_mail() when an API endpoint is configured.
// Otherwise WordPress's default wp_mail() (pluggable.php) applies.
if (wpm_api_url() !== '' && wpm_api_token() !== '') {

  function wp_mail($to, $subject, $message, $headers = '', $attachments = []) {
    $header_lines = [];
    if (is_array($headers)) {
      $header_lines = $headers;
    } elseif (is_string($headers) && trim($headers) !== '') {
      $header_lines = preg_split('/\r\n|\r|\n/', $headers);
    }

    $to_array = is_array($to) ? array_values($to) : [$to];
    $from_email = null;
    $from_name = '';
    $reply_to_email = null;
    $reply_to_name = '';
    $cc = [];
    $bcc = [];
    $custom_headers = [];
    $is_html = false;

    foreach ($header_lines as $header) {
      $header = trim($header);
      if ($header === '') {
        continue;
      }
      if (stripos($header, 'From:') === 0) {
        [$from_name, $from_email] = wpm_parse_mailbox(substr($header, 5));
      } elseif (stripos($header, 'Reply-To:') === 0) {
        [$reply_to_name, $reply_to_email] = wpm_parse_mailbox(substr($header, 9));
      } elseif (stripos($header, 'Cc:') === 0) {
        $cc = array_merge($cc, wpm_parse_addresses(substr($header, 3)));
      } elseif (stripos($header, 'Bcc:') === 0) {
        $bcc = array_merge($bcc, wpm_parse_addresses(substr($header, 4)));
      } elseif (stripos($header, 'To:') === 0) {
        $to_array = array_merge($to_array, wpm_parse_addresses(substr($header, 3)));
      } elseif (stripos($header, 'Content-Type:') === 0) {
        $is_html = stripos($header, 'text/html') !== false;
      } else {
        $custom_headers[] = $header;
      }
    }

    // Plugin settings override the From header when set.
    $configured_from_email = wpm_from_email();
    $configured_from_name = wpm_from_name();
    if ($configured_from_email !== '') {
      $from_email = $configured_from_email;
      $from_name = $configured_from_name;
    } elseif ($configured_from_name !== '') {
      $from_name = $configured_from_name;
    }

    $fields = [
      'to_email' => implode(',', $to_array),
      'subject' => $subject,
    ];

    if ($is_html) {
      $fields['message_html'] = $message;
      $fields['message_plain'] = trim(strip_tags($message));
    } else {
      $fields['message_plain'] = $message;
    }

    if ($from_email !== null) {
      $fields['from_email'] = $from_email;
      if ($from_name !== '') {
        $fields['from_name'] = $from_name;
      }
    }
    if (count($cc) > 0) {
      $fields['cc_email'] = implode(',', $cc);
    }
    if (count($bcc) > 0) {
      $fields['bcc_email'] = implode(',', $bcc);
    }
    if ($reply_to_email !== null) {
      $fields['reply_to_email'] = $reply_to_email;
      if ($reply_to_name !== '') {
        $fields['reply_to_name'] = $reply_to_name;
      }
    }
    if (count($custom_headers) > 0) {
      $fields['custom_headers'] = implode("\n", $custom_headers);
    }

    $attachments = is_array($attachments) ? array_values($attachments) : [$attachments];
    $upload_dir = wp_upload_dir();
    $uploads_basedir = realpath($upload_dir['basedir'] ?? '');
    $safe_attachments = [];
    foreach ($attachments as $file) {
      $real = is_string($file) ? realpath($file) : false;
      // Only files inside the WordPress uploads directory may be sent,
      // so user-influenced paths cannot exfiltrate arbitrary local files.
      if ($real === false || $uploads_basedir === false || strpos($real, $uploads_basedir . DIRECTORY_SEPARATOR) !== 0 || !is_readable($real)) {
        error_log('WP Mailer API: attachment is outside the uploads directory or not readable, email not sent');
        return false;
      }
      $safe_attachments[] = $real;
    }
    $attachments = $safe_attachments;

    if (count($attachments) > 0) {
      $boundary = 'wpm-' . md5(uniqid((string) mt_rand(), true));
      $body = '';
      foreach ($fields as $name => $value) {
        $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
      }
      foreach ($attachments as $file) {
        $mime = function_exists('mime_content_type') ? mime_content_type($file) : 'application/octet-stream';
        $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"attachment[]\"; filename=\"" . basename($file) . "\"\r\n";
        $body .= "Content-Type: $mime\r\n\r\n" . file_get_contents($file) . "\r\n";
      }
      $body .= "--$boundary--\r\n";
      $content_type = "multipart/form-data; boundary=$boundary";
    } else {
      $body = http_build_query($fields);
      $content_type = 'application/x-www-form-urlencoded';
    }

    $response = wp_remote_post(wpm_api_url(), [
      'timeout' => 30,
      'headers' => [
        'Authorization' => 'Bearer ' . wpm_api_token(),
        'Content-Type' => $content_type,
      ],
      'body' => $body,
    ]);

    if (is_wp_error($response)) {
      error_log('WP Mailer API: ' . $response->get_error_message());
      return false;
    }

    $code = wp_remote_retrieve_response_code($response);
    if ($code !== 200) {
      error_log("WP Mailer API: server returned HTTP $code");
      return false;
    }
    return true;
  }
}

function wpm_register_settings() {
  register_setting('wpm_settings', 'wpm_api_url', ['sanitize_callback' => 'wpm_sanitize_api_url']);
  register_setting('wpm_settings', 'wpm_api_token', ['sanitize_callback' => 'sanitize_text_field']);
  register_setting('wpm_settings', 'wpm_from_email', ['sanitize_callback' => 'sanitize_email']);
  register_setting('wpm_settings', 'wpm_from_name', ['sanitize_callback' => 'sanitize_text_field']);
}
add_action('admin_init', 'wpm_register_settings');

function wpm_add_settings_page() {
  add_options_page('Mailer API', 'Mailer API', 'manage_options', 'wpm-mailer-api', 'wpm_settings_page');
}
add_action('admin_menu', 'wpm_add_settings_page');

function wpm_settings_page() {
  if (!current_user_can('manage_options')) {
    return;
  }
  ?>
  <div class="wrap">
    <h1>Mailer API</h1>
    <p>WordPress emails are sent through the remote mailer-php-api endpoint below. Alternatively define <code>MAILER_API_URL</code>, <code>MAILER_API_TOKEN</code>, <code>MAILER_FROM_EMAIL</code> and <code>MAILER_FROM_NAME</code> in <code>wp-config.php</code>.</p>
    <form method="post" action="options.php">
      <?php settings_fields('wpm_settings'); ?>
      <table class="form-table">
        <tr>
          <th scope="row"><label for="wpm_api_url">API URL</label></th>
          <td>
            <input class="regular-text" type="url" id="wpm_api_url" name="wpm_api_url" value="<?php echo esc_attr(get_option('wpm_api_url', '')); ?>" placeholder="https://example.com/mailer/index.php" />
            <p class="description">Must use HTTPS (http:// is allowed only for localhost).</p>
          </td>
        </tr>
        <tr>
          <th scope="row"><label for="wpm_api_token">API token</label></th>
          <td><input class="regular-text" type="password" id="wpm_api_token" name="wpm_api_token" value="<?php echo esc_attr(get_option('wpm_api_token', '')); ?>" autocomplete="off" /></td>
        </tr>
        <tr>
          <th scope="row"><label for="wpm_from_email">From email</label></th>
          <td>
            <input class="regular-text" type="email" id="wpm_from_email" name="wpm_from_email" value="<?php echo esc_attr(get_option('wpm_from_email', '')); ?>" placeholder="noreply@example.com" />
            <p class="description">Optional. Overrides the From address of outgoing emails when set.</p>
          </td>
        </tr>
        <tr>
          <th scope="row"><label for="wpm_from_name">From name</label></th>
          <td>
            <input class="regular-text" type="text" id="wpm_from_name" name="wpm_from_name" value="<?php echo esc_attr(get_option('wpm_from_name', '')); ?>" placeholder="My Site" />
            <p class="description">Optional. Overrides the From name of outgoing emails when set.</p>
          </td>
        </tr>
      </table>
      <?php submit_button(); ?>
    </form>
  </div>
  <?php
}
