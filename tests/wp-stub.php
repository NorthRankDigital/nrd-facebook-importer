<?php
/**
 * A small in-memory stand-in for WordPress, for the unit tests only.
 * It implements just what the plugin's sync code calls.
 */

define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('MINUTE_IN_SECONDS', 60);

class Stub
{
  public static $options = array();
  public static $posts = array();
  public static $meta = array();
  public static $next_id = 100;
  public static $downloads = array();
  public static $deleted = array();
  public static $mail = array();
  public static $log = array();
  public static $hooks = array();
  public static $timezone = 'America/Chicago';
  /** @var callable|null fake HTTP handler: fn(string $url, array $args): array|WP_Error */
  public static $http = null;
  public static $requests = array();
  public static $download_fails = false;

  public static function reset()
  {
    self::$options = array();
    self::$posts = array();
    self::$meta = array();
    self::$next_id = 100;
    self::$downloads = array();
    self::$deleted = array();
    self::$mail = array();
    self::$log = array();
    self::$hooks = array();
    self::$timezone = 'America/Chicago';
    self::$http = null;
    self::$requests = array();
    self::$download_fails = false;
  }
}

class WP_Error
{
  private $code;
  private $message;
  public function __construct($code = '', $message = '')
  {
    $this->code = $code;
    $this->message = $message;
  }
  public function get_error_message() { return $this->message; }
  public function get_error_code() { return $this->code; }
}

function is_wp_error($thing) { return $thing instanceof WP_Error; }

function add_action($hook, $callback, $priority = 10, $args = 1) { Stub::$hooks[$hook][] = array($callback, $args); }
function add_filter($hook, $callback, $priority = 10, $args = 1) { add_action($hook, $callback, $priority, $args); }
function do_action($hook, ...$values)
{
  foreach (isset(Stub::$hooks[$hook]) ? Stub::$hooks[$hook] : array() as $entry) {
    call_user_func_array($entry[0], array_slice($values, 0, $entry[1]));
  }
}
function apply_filters($hook, $value, ...$rest)
{
  foreach (isset(Stub::$hooks[$hook]) ? Stub::$hooks[$hook] : array() as $entry) {
    $value = call_user_func_array($entry[0], array_slice(array_merge(array($value), $rest), 0, $entry[1]));
  }
  return $value;
}

function get_option($name, $default = false) { return array_key_exists($name, Stub::$options) ? Stub::$options[$name] : $default; }
function update_option($name, $value, $autoload = null) { Stub::$options[$name] = $value; return true; }
function add_option($name, $value = '', $deprecated = '', $autoload = null)
{
  if (array_key_exists($name, Stub::$options)) {
    return false;
  }
  Stub::$options[$name] = $value;
  return true;
}
function delete_option($name) { unset(Stub::$options[$name]); return true; }
function wp_cache_delete($key, $group = '') { return true; }

function wp_slash($value) { return is_array($value) ? array_map('wp_slash', $value) : (is_string($value) ? addslashes($value) : $value); }
function wp_unslash($value) { return is_array($value) ? array_map('wp_unslash', $value) : (is_string($value) ? stripslashes($value) : $value); }
function wp_strip_all_tags($text) { return trim(strip_tags((string) $text)); }
function wp_kses_post($text) { return preg_replace('#<script\b.*?</script>#is', '', (string) $text); }
function sanitize_text_field($text) { return trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $text))); }
function sanitize_file_name($name) { return preg_replace('/[^A-Za-z0-9._-]/', '-', $name); }
function esc_url_raw($url) { return (string) $url; }
function esc_url($url) { return (string) $url; }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function esc_attr($text) { return esc_html($text); }
function __($text, $domain = null) { return $text; }
function remove_accents($text) { return strtr($text, array('é' => 'e', 'è' => 'e', 'á' => 'a', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'É' => 'E', 'ü' => 'u', 'ö' => 'o', 'ä' => 'a')); }
function wp_json_encode($data) { return json_encode($data); }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function wp_timezone() { return new DateTimeZone(Stub::$timezone); }
function current_time($format) { return (new DateTime('now', wp_timezone()))->format($format === 'mysql' ? 'Y-m-d H:i:s' : $format); }
function admin_url($path = '') { return 'https://venue.test/wp-admin/' . $path; }
function home_url($path = '') { return 'https://venue.test' . $path; }
function get_bloginfo($key = '') { return 'Test Venue'; }
function wp_mail($to, $subject, $message) { Stub::$mail[] = compact('to', 'subject', 'message'); return true; }

function wp_insert_post($data)
{
  $data = wp_unslash($data);
  $id = Stub::$next_id++;
  Stub::$posts[$id] = array_merge(array('post_title' => '', 'post_content' => '', 'post_status' => 'draft', 'post_type' => 'post'), $data);
  Stub::$posts[$id]['ID'] = $id;
  return $id;
}
function wp_update_post($data)
{
  $data = wp_unslash($data);
  $id = $data['ID'];
  if (!isset(Stub::$posts[$id])) {
    return new WP_Error('missing', 'No such post');
  }
  Stub::$posts[$id] = array_merge(Stub::$posts[$id], $data);
  return $id;
}
function get_post($id) { return isset(Stub::$posts[$id]) ? (object) Stub::$posts[$id] : null; }
function get_the_title($id) { return isset(Stub::$posts[$id]) ? Stub::$posts[$id]['post_title'] : ''; }
function get_post_status($id) { return isset(Stub::$posts[$id]) ? Stub::$posts[$id]['post_status'] : false; }
function get_post_type($id) { return isset(Stub::$posts[$id]) ? Stub::$posts[$id]['post_type'] : false; }
function wp_delete_post($id, $force = false)
{
  if (!isset(Stub::$posts[$id])) {
    return false;
  }
  do_action('before_delete_post', $id);
  Stub::$deleted[] = $id;
  unset(Stub::$posts[$id], Stub::$meta[$id]);
  return true;
}
function wp_trash_post($id)
{
  if (!isset(Stub::$posts[$id])) {
    return false;
  }
  Stub::$posts[$id]['post_status'] = 'trash';
  return true;
}
function wp_untrash_post($id)
{
  if (!isset(Stub::$posts[$id])) {
    return false;
  }
  Stub::$posts[$id]['post_status'] = 'draft';
  return true;
}
function get_post_meta($id, $key = '', $single = false)
{
  if ($key === '') {
    $all = array();
    foreach (isset(Stub::$meta[$id]) ? Stub::$meta[$id] : array() as $k => $v) {
      $all[$k] = array($v);
    }
    return $all;
  }
  return isset(Stub::$meta[$id][$key]) ? Stub::$meta[$id][$key] : '';
}
function update_post_meta($id, $key, $value) { Stub::$meta[$id][$key] = wp_unslash($value); return true; }
function delete_post_meta($id, $key) { unset(Stub::$meta[$id][$key]); return true; }
function metadata_exists($type, $id, $key) { return isset(Stub::$meta[$id][$key]); }

class WP_Query
{
  public $posts = array();
  public function __construct($args = array())
  {
    $status = isset($args['post_status']) ? (array) $args['post_status'] : array('publish');
    foreach (Stub::$posts as $id => $post) {
      if (isset($args['post_type']) && $post['post_type'] !== $args['post_type']) {
        continue;
      }
      if (!in_array('any', $status, true) && !in_array($post['post_status'], $status, true)) {
        continue;
      }
      if (in_array('any', $status, true) && $post['post_status'] === 'trash') {
        continue;
      }
      $ok = true;
      foreach (isset($args['meta_query']) ? $args['meta_query'] : array() as $clause) {
        if (is_array($clause) && get_post_meta($id, $clause['key'], true) != $clause['value']) {
          $ok = false;
        }
      }
      if ($ok) {
        $this->posts[] = $id;
      }
    }
    if (isset($args['posts_per_page']) && $args['posts_per_page'] > 0) {
      $this->posts = array_slice($this->posts, 0, $args['posts_per_page']);
    }
  }
  public function have_posts() { return !empty($this->posts); }
}
function wp_reset_postdata() {}

function has_post_thumbnail($id) { return !empty(get_post_meta($id, '_thumbnail_id', true)); }
function get_post_thumbnail_id($id) { return (int) get_post_meta($id, '_thumbnail_id', true); }
function set_post_thumbnail($id, $attachment) { update_post_meta($id, '_thumbnail_id', $attachment); return true; }
function get_attached_file($id) { return isset(Stub::$posts[$id]['file']) ? Stub::$posts[$id]['file'] : ''; }
function download_url($url, $timeout = 300)
{
  if (Stub::$download_fails) {
    return new WP_Error('http', 'Download failed for ' . $url);
  }
  Stub::$downloads[] = $url;
  return '/tmp-stub/' . md5($url);
}
function media_handle_sideload($file, $post_id)
{
  $id = wp_insert_post(array('post_type' => 'attachment', 'post_status' => 'inherit', 'post_parent' => $post_id));
  Stub::$posts[$id]['file'] = '/uploads/' . $file['name'];
  return $id;
}
function wp_delete_attachment($id, $force = false) { Stub::$deleted[] = $id; unset(Stub::$posts[$id]); return true; }

function wp_remote_get($url, $args = array())
{
  Stub::$requests[] = array($url, $args);
  if (!Stub::$http) {
    return new WP_Error('http', 'No fake HTTP handler');
  }
  return call_user_func(Stub::$http, $url, $args);
}
function wp_remote_retrieve_body($response) { return isset($response['body']) ? $response['body'] : ''; }
function wp_remote_retrieve_response_code($response) { return isset($response['code']) ? $response['code'] : 200; }

class StubDb
{
  public $prefix = 'wp_';
  public $options = 'wp_options';
  public function insert($table, $data, $format = null) { Stub::$log[] = $data; return 1; }
  public function prepare($query, ...$args)
  {
    foreach ($args as $arg) {
      $query = preg_replace('/%[sd]/', is_int($arg) ? (string) $arg : "'" . addslashes($arg) . "'", $query, 1);
    }
    return $query;
  }
  public function query($sql)
  {
    if (preg_match("/^INSERT IGNORE INTO wp_options .*VALUES \('((?:[^'\\\\]|\\\\.)*)', '?([^',]*)'?/s", $sql, $m)) {
      return add_option(stripslashes($m[1]), $m[2]) ? 1 : 0;
    }
    return 0;
  }
  public function get_var($sql) { return null; }
  public function get_row($sql) { return null; }
  public function get_results($sql) { return array(); }
}
$GLOBALS['wpdb'] = new StubDb();

function wp_create_nonce($action) { return 'nonce'; }

function delete_post_thumbnail($id) { return delete_post_meta($id, '_thumbnail_id'); }
function wp_get_attachment_url($id) { return isset(Stub::$posts[$id]) ? 'https://venue.test' . Stub::$posts[$id]['file'] : false; }

function current_user_can($capability, ...$args) { return true; }
function wp_verify_nonce($nonce, $action) { return $nonce === 'nonce:' . $action; }
