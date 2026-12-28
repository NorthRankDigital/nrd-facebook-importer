<?php
/**
 * Tiny test runner and helpers. No dependencies: `php tests/run.php`.
 */

$GLOBALS['tests'] = array();

function test($name, $fn) { $GLOBALS['tests'][] = array($name, $fn); }

function check($condition, $message = 'check failed')
{
  if (!$condition) {
    throw new Exception($message);
  }
}

function same($expected, $actual, $message = '')
{
  if ($expected !== $actual) {
    throw new Exception(($message ? $message . ': ' : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
  }
}

/** A time N days from now at the given hour, in the plugin's stored format. */
function at($days, $time = '19:00')
{
  $d = new DateTime('now', wp_timezone());
  $d->modify(($days >= 0 ? '+' : '') . $days . ' days');
  return $d->format('Y-m-d') . 'T' . $time;
}

/** An event in the shape the Facebook client hands to the sync. */
function ev($id, $name, $start, $end = '', $more = array())
{
  return array_merge(array(
    'id' => (string) $id,
    'name' => $name,
    'description' => '',
    'start_time' => $start,
    'end_time' => $end,
    'image_url' => '',
    'event_url' => 'https://facebook.com/events/' . $id,
  ), $more);
}

/** An event post as it already sits in the database. */
function make_post($meta, $title = 'Event', $status = 'publish', $content = '')
{
  $id = wp_insert_post(array('post_title' => $title, 'post_content' => $content, 'post_status' => $status, 'post_type' => 'nrd-facebook-event'));
  foreach ($meta as $key => $value) {
    update_post_meta($id, $key, $value);
  }
  return $id;
}

function events($status = null)
{
  $out = array();
  foreach (Stub::$posts as $id => $post) {
    if ($post['post_type'] === 'nrd-facebook-event' && ($status === null || $post['post_status'] === $status)) {
      $out[$id] = $post['post_title'];
    }
  }
  return $out;
}

function id_of($fb_id)
{
  foreach (Stub::$posts as $id => $post) {
    if ($post['post_type'] === 'nrd-facebook-event' && get_post_meta($id, 'nrdfi_event_id', true) === (string) $fb_id) {
      return $id;
    }
  }
  return 0;
}

function sync($data)
{
  $api = new \NrdFacebookImporter\Inc\Api\CreatePostApi();
  $api->setLogger(new \NrdFacebookImporter\Inc\Base\ImportLogger());
  return $api->syncPosts($data, 'nrd-facebook-event');
}

/** A JSON answer from the fake Facebook. */
function answer($data, $code = 200) { return array('code' => $code, 'body' => json_encode($data)); }
