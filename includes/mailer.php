<?php
// Overrides wp_mail() to send through the remote mailer API.
// WordPress loads plugins before pluggable.php, so defining wp_mail()
// here replaces the default pluggable implementation.

if (!defined('ABSPATH')) {
  exit;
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

    $to_array = [];
    foreach ((is_array($to) ? $to : [$to]) as $recipient) {
      if (is_string($recipient)) {
        $to_array = array_merge($to_array, wpm_parse_addresses($recipient));
      }
    }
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

    $to_array = wpm_unique_addresses($to_array);
    $cc = wpm_unique_addresses($cc);
    $bcc = wpm_unique_addresses($bcc);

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
      $resp_body = trim(preg_replace('/\s+/', ' ', substr((string) wp_remote_retrieve_body($response), 0, 200)));
      $detail = $resp_body !== '' ? " ($resp_body)" : '';
      error_log("WP Mailer API: server returned HTTP $code$detail");
      return false;
    }
    return true;
  }
}
