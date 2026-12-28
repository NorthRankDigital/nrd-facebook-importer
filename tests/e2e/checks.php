<?php
/**
 * The checks behind run.sh. Test sites only. `wp eval-file checks.php <step> [arg]`
 */

$step = $args[0];
$file = WP_CONTENT_DIR . '/fake-facebook.json';
$memory = 'nrdfi_e2e_memory';

$check = function ($ok, $what) {
  echo ($ok ? '  ok   ' : '  FAIL ') . $what . "\n";
  if (!$ok) {
    update_option('nrdfi_e2e_failed', 1);
  }
};
$posts = function ($status = array('publish', 'draft', 'pending', 'private', 'trash')) {
  return get_posts(array('post_type' => 'nrd-facebook-event', 'post_status' => $status, 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC'));
};
$pictures = function () {
  return count(get_posts(array('post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => -1)));
};
$snapshot = function () use ($posts) {
  $out = array();
  foreach ($posts() as $p) {
    $out[$p->ID] = array($p->post_status, $p->post_title, get_post_meta($p->ID, 'nrdfi_event_start_time', true), get_post_thumbnail_id($p->ID));
  }
  return $out;
};
$sync = function () {
  $s = new \NrdFacebookImporter\Inc\Base\SchedulerController();
  $s->updateDataFromExternalApi();
};

switch ($step) {
  case 'scenario': // arg: mode, or mode:per_page
    list($mode, $per) = array_pad(explode(':', $args[1]), 2, 4);
    $data = json_decode(file_get_contents(__DIR__ . '/events.json'), true);
    $data['mode'] = $mode;
    $data['per_page'] = (int) $per;
    file_put_contents($file, wp_json_encode($data));
    break;

  case 'fresh':
    $sync();
    $check(count($posts('publish')) === 8, '8 of 9 listed events shown (one is a duplicate), over several pages');
    $check(count($posts('draft')) === 1, 'the duplicate is hidden, not lost');
    $check(count((array) get_option('nrdfi_review_pairs')) === 1, 'one pair needs a look');
    $check($pictures() === 8, 'pictures downloaded (' . $pictures() . ')');
    update_option($memory, array('snapshot' => $snapshot(), 'pictures' => $pictures()));
    $sync();
    $state = get_option('nrdfi_sync_state');
    $check($state['counts'] === array('created' => 0, 'updated' => 0, 'deleted' => 0, 'errors' => 0), 'a second sync changes nothing: ' . wp_json_encode($state['counts']));
    $check($pictures() === 8, 'and downloads nothing again');
    break;

  case 'bad-answer': // arg: what it was
    $before = $snapshot();
    $sync();
    $state = get_option('nrdfi_sync_state');
    $check($snapshot() === $before, $args[1] . ': every event left as it was');
    $check(!$state['ok'] || !empty($state['warnings']), $args[1] . ': reported');
    if ($args[1] === 'expired login') {
      $health = \NrdFacebookImporter\Inc\Admin\Health::connection();
      $check(strpos($health['text'], 'no longer valid') !== false, 'health line says to connect again');
    }
    $log = implode(' ', array_column((array) (new \NrdFacebookImporter\Inc\Base\ImportLogger())->getEntries(200), 'message')) . wp_json_encode($state);
    $check(!preg_match('/FAKE-(USER|PAGE)-TOKEN|fake-app-secret/', $log), $args[1] . ': no token in the log');
    break;

  case 'by-hand': // What a person had on the old version, after its last sync.
    foreach (array('Staff Picnic' => '', 'Copied From Facebook By Hand' => '777000777') as $title => $fb_id) {
      $id = wp_insert_post(array('post_type' => 'nrd-facebook-event', 'post_status' => 'publish', 'post_title' => $title));
      $when = (new DateTime('+20 days', wp_timezone()))->format('Y-m-d');
      update_post_meta($id, 'nrdfi_event_start_time', $when . 'T12:00');
      update_post_meta($id, 'nrdfi_event_end_time', $when . 'T14:00');
      if ($fb_id !== '') {
        update_post_meta($id, 'nrdfi_event_id', $fb_id);
      }
    }
    break;

  case 'remember':
    $options = array();
    foreach (array('nrd_facebook_access_token', 'nrd_facebook_importer', 'nrd_facebook_importer_schedule', 'nrd_facebook_pages', 'nrd_facebook_token_expires') as $name) {
      $options[$name] = get_option($name);
    }
    update_option($memory, array('snapshot' => $snapshot(), 'options' => $options, 'pictures' => $pictures()));
    echo '  old version left ' . count($posts()) . " events\n";
    break;

  case 'after-update': // arg: old version
    $was = get_option($memory);
    wp_cache_flush();
    $check(NRDFI_VERSION === '3.0.0-beta1' && is_plugin_active_for_test(), 'the new version is running');
    $check($snapshot() === $was['snapshot'], 'nothing changed by updating alone');
    foreach ($was['options'] as $name => $value) {
      $check(get_option($name) === $value, "$name untouched");
    }
    $sync();
    $state = get_option('nrdfi_sync_state');
    $check(!empty($state['ok']), 'first sync works with the old login');
    $now = $snapshot();
    $lost = array_diff_key($was['snapshot'], $now);
    $check(!$lost, 'no event lost');
    $trashed = array_filter($now, function ($row) { return $row[0] === 'trash'; });
    $check(!$trashed, 'nothing trashed');
    foreach ($posts() as $p) {
      if (in_array($p->post_title, array('Staff Picnic', 'Copied From Facebook By Hand'), true)) {
        $check($p->post_status === 'publish' && get_post_meta($p->ID, 'nrdfi_source', true) !== 'facebook', "hand-made kept: {$p->post_title}");
      }
    }
    $imported = array_filter($posts(), function ($p) { return get_post_meta($p->ID, 'nrdfi_source', true) === 'facebook'; });
    $check(count($imported) === 9, 'all 9 Facebook events are marked imported (' . count($imported) . ')');
    $ids = array_map(function ($p) { return get_post_meta($p->ID, 'nrdfi_event_id', true); }, $imported);
    $check(count($ids) === count(array_unique($ids)), 'no second copy of an event already there');
    if ($args[1] === '2.0.1') {
      foreach ($was['snapshot'] as $id => $row) {
        if ($row[3] && $now[$id][3] !== $row[3]) {
          $check(false, 'picture downloaded again for ' . $row[1]);
        }
      }
      $check(true, 'existing pictures were kept, not downloaded again');
    }
    global $wpdb;
    $check($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}nrdfi_import_log'") !== null, 'log table exists');
    break;

  case 'keeps': // A person's edits, hide, and a removal, through real WordPress hooks.
    $by_title = function ($title) use ($posts) {
      foreach ($posts() as $p) {
        if ($p->post_title === $title) {
          return $p;
        }
      }
      return null;
    };
    $trivia = $by_title('Trivia Night');
    wp_update_post(array('ID' => $trivia->ID, 'post_title' => 'Trivia (our name)'));
    $check(get_post_meta($trivia->ID, 'nrdfi_keep_title', true) === '1', 'an edited name is noticed');
    $market = $by_title('Spring Makers Market');
    (new \NrdFacebookImporter\Inc\Admin\EventActions())->hide($market->ID);
    wp_update_post(array('ID' => $by_title('Open Mic')->ID, 'post_status' => 'draft'));
    $sync();
    $check(get_the_title($trivia->ID) === 'Trivia (our name)', 'the name survives a sync');
    $check(get_post_status($market->ID) === 'draft', 'hidden stays hidden');
    $check(get_post_status($by_title('Open Mic')->ID) === 'draft', 'a draft made in the editor stays a draft');
    (new \NrdFacebookImporter\Inc\Admin\EventActions())->useFacebookVersion($trivia->ID);
    $check(get_the_title($trivia->ID) === 'Trivia Night', "Facebook's version comes back");
    // One event disappears from Facebook.
    $data = json_decode(file_get_contents($file), true);
    $data['events'] = array_values(array_filter($data['events'], function ($e) { return $e['name'] !== 'Harbor Food Bank Soup Supper'; }));
    file_put_contents($file, wp_json_encode($data));
    $soup = $by_title('Harbor Food Bank Soup Supper');
    $picture = get_post_thumbnail_id($soup->ID);
    $sync();
    $check(get_post_status($soup->ID) === 'trash', 'a cancelled event goes to the trash');
    $check(get_post($picture) !== null, 'its picture is kept');
    wp_delete_post($soup->ID, true);
    $check(get_post($picture) === null, 'and goes when the trash is emptied');
    break;

  case 'editor': // Editors may use the Events screen, not the settings.
    $editor = get_user_by('login', 'e2e-editor');
    $check($editor && user_can($editor, 'edit_others_posts') && !user_can($editor, 'manage_options'), 'editor role as expected');
    break;

  case 'gone':
    global $wpdb;
    $check(!$posts(), 'uninstall: events removed');
    $left = $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE (option_name LIKE 'nrdfi\\_%' OR option_name LIKE 'nrd\\_facebook%') AND option_name NOT LIKE 'nrdfi\\_e2e%'");
    $check(!$left, 'uninstall: no settings left ' . implode(',', $left));
    $check($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}nrdfi_import_log'") === null, 'uninstall: log table gone');
    $check(!wp_next_scheduled('nrd_facebook_import_event'), 'uninstall: nothing scheduled');
    break;

  case 'reset':
    foreach (get_posts(array('post_type' => array('nrd-facebook-event', 'attachment'), 'post_status' => array('publish', 'draft', 'pending', 'private', 'trash', 'inherit', 'auto-draft'), 'numberposts' => -1)) as $p) {
      $p->post_type === 'attachment' ? wp_delete_attachment($p->ID, true) : wp_delete_post($p->ID, true);
    }
    break;

  case 'verdict':
    echo get_option('nrdfi_e2e_failed') ? "SOME CHECKS FAILED\n" : "all checks passed\n";
    delete_option('nrdfi_e2e_failed');
    delete_option($memory);
    break;
}

function is_plugin_active_for_test()
{
  return in_array('nrd-facebook-importer/nrd-facebook-importer.php', (array) get_option('active_plugins'), true);
}
