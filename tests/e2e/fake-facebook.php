<?php
/**
 * Plugin Name: Fake Facebook (test sites only)
 * Description: Answers the Graph API and picture requests from wp-content/fake-facebook.json.
 *
 * Copy into wp-content/mu-plugins on a throwaway site. Never on a real one.
 */

add_filter('pre_http_request', function ($pre, $args, $url) {
  $host = wp_parse_url($url, PHP_URL_HOST);
  if ($host !== 'graph.facebook.com' && $host !== 'cdn.fake.test' && $host !== 'api.github.com') {
    return $pre;
  }
  $answer = function ($data, $code = 200) {
    return array('headers' => array(), 'body' => wp_json_encode($data), 'response' => array('code' => $code, 'message' => ''), 'cookies' => array(), 'filename' => null);
  };

  if ($host === 'api.github.com') {
    return $answer(array(), 404); // The update checker: no GitHub from a test.
  }

  if ($host === 'cdn.fake.test') {
    // A flat picture whose colour comes from its name.
    $name = basename(wp_parse_url($url, PHP_URL_PATH));
    $image = imagecreatetruecolor(1200, 630);
    $hash = md5($name);
    imagefill($image, 0, 0, imagecolorallocate($image, hexdec(substr($hash, 0, 2)), hexdec(substr($hash, 2, 2)), hexdec(substr($hash, 4, 2))));
    imagefilledellipse($image, 600, 315, 360, 360, imagecolorallocate($image, 250, 245, 230));
    imagepng($image, $args['filename']);
    imagedestroy($image);
    $response = $answer(array());
    $response['filename'] = $args['filename'];
    return $response;
  }

  $scenario = json_decode((string) file_get_contents(WP_CONTENT_DIR . '/fake-facebook.json'), true);
  $mode = isset($scenario['mode']) ? $scenario['mode'] : 'ok';
  $path = wp_parse_url($url, PHP_URL_PATH);
  parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);

  if (strpos($path, '/oauth/access_token') !== false) {
    return $answer(array('access_token' => 'FAKE-USER-TOKEN-abcdefgh'));
  }
  if (strpos($path, '/me/accounts') !== false) {
    return $answer(array('data' => array(array('id' => '420000000000042', 'name' => 'The Copper Lantern', 'access_token' => 'FAKE-PAGE-TOKEN-abcdefgh'))));
  }
  if ($mode === 'down') {
    return new WP_Error('http_request_failed', 'cURL error 28: Operation timed out for ' . $url);
  }
  if ($mode === 'expired') {
    return $answer(array('error' => array('message' => 'Error validating access token: Session has expired', 'type' => 'OAuthException', 'code' => 190)), 401);
  }
  if ($mode === 'refuse_owner' && strpos($query['fields'], 'owner') !== false) {
    return $answer(array('error' => array('message' => 'Unsupported get request', 'code' => 100)), 400);
  }
  if ($mode === 'empty') {
    return $answer(array('data' => array()));
  }

  $items = array();
  foreach ($scenario['events'] as $event) {
    $offset = isset($event['offset']) ? $event['offset'] : (new DateTime('now', wp_timezone()))->modify($event['days'] . ' days')->format('O');
    $day = (new DateTime('now', wp_timezone()))->modify($event['days'] . ' days')->format('Y-m-d');
    $item = array('id' => $event['id'], 'name' => $event['name'], 'start_time' => "{$day}T{$event['start']}:00{$offset}");
    if (!empty($event['end'])) {
      $item['end_time'] = "{$day}T{$event['end']}:00{$offset}";
    }
    if (!empty($event['description'])) {
      $item['description'] = $event['description'];
    }
    if (!empty($event['cover'])) {
      $item['cover'] = array('source' => 'https://cdn.fake.test/v/' . $event['cover'] . '.png?sig=' . wp_rand());
    }
    if (strpos($query['fields'] ?? '', 'owner') !== false) {
      if (!empty($event['owner'])) {
        $item['owner'] = array('id' => $event['owner'][0], 'name' => $event['owner'][1]);
      }
      if (!empty($event['ticket'])) {
        $item['ticket_uri'] = $event['ticket'];
      }
    }
    $items[] = $item;
  }

  $per_page = isset($scenario['per_page']) ? (int) $scenario['per_page'] : 4; // Small, so paging is exercised.
  $after = isset($query['after']) ? (int) $query['after'] : 0;
  if ($mode === 'partial' && $after > 0) {
    return new WP_Error('http_request_failed', 'cURL error 28: Operation timed out');
  }
  $body = array('data' => array_slice($items, $after, $per_page));
  if ($after + $per_page < count($items)) {
    $query['after'] = $after + $per_page;
    $body['paging'] = array('next' => 'https://graph.facebook.com' . $path . '?' . http_build_query($query, '', '&'));
  }
  return $answer($body);
}, 10, 3);
