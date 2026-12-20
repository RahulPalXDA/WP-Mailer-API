<?php
/**
 * Plugin Name: WP Mailer API
 * Description: Sends all wp_mail() emails through a remote mailer-php-api endpoint over HTTPS, instead of the local mail server. Useful when the WordPress server's SMTP ports are blocked. If no API is configured, WordPress's default wp_mail() is used.
 * Version: 1.0.0
 * Requires PHP: 7.4
 * License: GPLv2 or later
 */

if (!defined('ABSPATH')) {
  exit;
}

function wpm_api_url() {
  return defined('MAILER_API_URL') ? MAILER_API_URL : get_option('wpm_api_url', '');
}

function wpm_api_token() {
  return defined('MAILER_API_TOKEN') ? MAILER_API_TOKEN : get_option('wpm_api_token', '');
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

    $from_email = null;
    $from_name = '';
    $is_html = false;

    foreach ($header_lines as $header) {
      $header = trim($header);
      if ($header === '') {
        continue;
      }
      if (stripos($header, 'From:') === 0) {
        $value = trim(substr($header, 5));
        if (preg_match('/^(.*)<([^>]+)>$/', $value, $m)) {
          $from_name = trim($m[1], " \t\"'");
          $from_email = trim($m[2]);
        } else {
          $from_email = $value;
        }
      } elseif (stripos($header, 'Content-Type:') === 0) {
        $is_html = stripos($header, 'text/html') !== false;
      } else {
        // Cc, Bcc, Reply-To and custom headers are not supported by the API yet.
        // Fail loudly instead of silently dropping recipients or headers.
        error_log("WP Mailer API: unsupported header '$header', email not sent");
        return false;
      }
    }

    $fields = [
      'to_email' => is_array($to) ? implode(',', $to) : $to,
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

    $attachments = is_array($attachments) ? array_values($attachments) : [$attachments];
    foreach ($attachments as $file) {
      if (!is_string($file) || !is_readable($file)) {
        error_log("WP Mailer API: attachment not readable '$file', email not sent");
        return false;
      }
    }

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
  register_setting('wpm_settings', 'wpm_api_url');
  register_setting('wpm_settings', 'wpm_api_token');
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
    <p>WordPress emails are sent through the remote mailer-php-api endpoint below. Alternatively define <code>MAILER_API_URL</code> and <code>MAILER_API_TOKEN</code> in <code>wp-config.php</code>.</p>
    <form method="post" action="options.php">
      <?php settings_fields('wpm_settings'); ?>
      <table class="form-table">
        <tr>
          <th scope="row"><label for="wpm_api_url">API URL</label></th>
          <td><input class="regular-text" type="url" id="wpm_api_url" name="wpm_api_url" value="<?php echo esc_attr(get_option('wpm_api_url', '')); ?>" placeholder="https://example.com/mailer/index.php" /></td>
        </tr>
        <tr>
          <th scope="row"><label for="wpm_api_token">API token</label></th>
          <td><input class="regular-text" type="text" id="wpm_api_token" name="wpm_api_token" value="<?php echo esc_attr(get_option('wpm_api_token', '')); ?>" /></td>
        </tr>
      </table>
      <?php submit_button(); ?>
    </form>
  </div>
  <?php
}
