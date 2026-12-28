<?php
/**
 * Phase 1: the sync fixes. Each of these failed on 2.0.1.
 */

use NrdFacebookImporter\Inc\Api\External\FacebookAPI;

test('1: two different events at the same time are both kept', function () {
  sync(array(
    ev(1, 'Trivia Night', at(5), at(5, '21:00')),
    ev(2, 'Live Jazz', at(5), at(5, '21:00')),
  ));
  same(2, count(events('publish')));
});

test('2: sync keeps hand-made events', function () {
  $hand = make_post(array('nrdfi_event_start_time' => at(3), 'nrdfi_event_end_time' => at(3, '21:00')), 'Made by hand');
  sync(array(ev(1, 'From Facebook', at(5))));
  same('publish', get_post_status($hand));
});

test('2: a hand-made event with a Facebook ID filled in is kept', function () {
  $hand = make_post(array('nrdfi_event_id' => '999', 'nrdfi_event_start_time' => at(3), 'nrdfi_event_end_time' => ''), 'Made by hand');
  sync(array(ev(1, 'From Facebook', at(5))));
  same('publish', get_post_status($hand));
});

test('2: after an update, an event Facebook still returns becomes imported', function () {
  $old = make_post(array('nrdfi_event_id' => '1', 'nrdfi_event_start_time' => at(5), 'nrdfi_event_end_time' => ''), 'Old name');
  sync(array(ev(1, 'New name', at(5))));
  same('facebook', get_post_meta($old, 'nrdfi_source', true));
  same('New name', get_the_title($old));
  same(1, count(events()));
});

test('3: an empty answer removes nothing', function () {
  sync(array(ev(1, 'A', at(5)), ev(2, 'B', at(6))));
  sync(array());
  same(2, count(events('publish')));
});

test('3: a failed answer removes nothing', function () {
  sync(array(ev(1, 'A', at(5))));
  sync(array('error' => 'boom'));
  same(1, count(events('publish')));
});

test('3: a partial answer removes nothing', function () {
  sync(array(ev(1, 'A', at(5)), ev(2, 'B', at(6))));
  sync(array('events' => array(ev(1, 'A', at(5))), 'complete' => false));
  same(2, count(events('publish')));
});

test('3: removing a large share of upcoming events is held for a person', function () {
  $all = array();
  for ($i = 1; $i <= 6; $i++) {
    $all[] = ev($i, "Event $i", at($i + 1));
  }
  sync($all);
  sync(array($all[0]));
  same(6, count(events('publish')), 'held');
  same(5, count(get_option('nrdfi_held_removals', array())));
});

test('3: a normal single cancellation is removed', function () {
  $all = array(ev(1, 'A', at(2)), ev(2, 'B', at(3)), ev(3, 'C', at(4)), ev(4, 'D', at(5)));
  sync($all);
  sync(array_slice($all, 0, 3));
  same(3, count(events('publish')));
});

test('4: a changed cover is downloaded, a changed signature is not', function () {
  sync(array(ev(1, 'A', at(5), '', array('image_url' => 'https://cdn.test/v/one.jpg?sig=1'))));
  same(1, count(Stub::$downloads));
  sync(array(ev(1, 'A', at(5), '', array('image_url' => 'https://cdn2.test/v/one.jpg?sig=2'))));
  same(1, count(Stub::$downloads), 'same picture, new signature');
  sync(array(ev(1, 'A', at(5), '', array('image_url' => 'https://cdn.test/v/two.jpg?sig=3'))));
  same(2, count(Stub::$downloads), 'new picture');
  same('/uploads/two.jpg', get_attached_file(get_post_thumbnail_id(id_of(1))));
});

test('4: a failed download keeps the old picture and tries again', function () {
  sync(array(ev(1, 'A', at(5), '', array('image_url' => 'https://cdn.test/one.jpg'))));
  $first = get_post_thumbnail_id(id_of(1));
  Stub::$download_fails = true;
  sync(array(ev(1, 'A', at(5), '', array('image_url' => 'https://cdn.test/two.jpg'))));
  same($first, get_post_thumbnail_id(id_of(1)));
  Stub::$download_fails = false;
  sync(array(ev(1, 'A', at(5), '', array('image_url' => 'https://cdn.test/two.jpg'))));
  same('/uploads/two.jpg', get_attached_file(get_post_thumbnail_id(id_of(1))));
});

test('7: a removed event goes to the trash with its picture', function () {
  $all = array(ev(1, 'A', at(2)), ev(2, 'B', at(3)), ev(3, 'C', at(4)), ev(4, 'D', at(5), '', array('image_url' => 'https://cdn.test/d.jpg')));
  sync($all);
  $gone = id_of(4);
  $picture = get_post_thumbnail_id($gone);
  sync(array_slice($all, 0, 3));
  same('trash', get_post_status($gone));
  check(isset(Stub::$posts[$picture]), 'picture was deleted');
  sync($all);
  same('publish', get_post_status($gone), 'comes back when Facebook returns it');
});

test('7: past imported events are trashed, past hand-made ones become drafts', function () {
  $imported = make_post(array('nrdfi_source' => 'facebook', 'nrdfi_event_id' => '1', 'nrdfi_event_start_time' => at(-3), 'nrdfi_event_end_time' => at(-3, '21:00')), 'Old imported');
  $hand = make_post(array('nrdfi_event_start_time' => at(-3), 'nrdfi_event_end_time' => ''), 'Old hand-made');
  sync(array('error' => 'even when Facebook fails'));
  same('trash', get_post_status($imported));
  same('draft', get_post_status($hand));
});

test('8: two syncs never overlap', function () {
  update_option('nrdfi_sync_lock', (string) time());
  sync(array(ev(1, 'A', at(5))));
  same(0, count(events()));
});

test('8: an event in another time zone is not treated as past too early', function () {
  // Ends in two hours, written as wall time nine hours behind the site.
  $there = new DateTime('+2 hours', new DateTimeZone('-12:00'));
  sync(array(ev(1, 'Far away', $there->format('Y-m-d\TH:i'), $there->format('Y-m-d\TH:i'), array('utc_offset' => '-12:00'))));
  same(1, count(events('publish')));
});

test('8: a backslash in a name survives', function () {
  sync(array(ev(1, 'AC\\DC tribute', at(5))));
  same('AC\\DC tribute', get_the_title(id_of(1)));
});

test('5: the API version is v25.0', function () {
  same('v25.0', FacebookAPI::API_VERSION);
});

function connect_fake_page()
{
  update_option('nrd_facebook_importer', array('nrdfi_facebook_app_id' => '111111111111111', 'nrdfi_facebook_app_secret' => 'sssssssssssssssssssssssssssssssss'));
  update_option('nrd_facebook_importer_schedule', array('selected_page' => '42'));
  update_option('nrd_facebook_pages', array(array('id' => '42', 'name' => 'The Copper Lantern', 'access_token' => 'PAGETOKEN123')));
  update_option('nrd_facebook_access_token', 'USERTOKEN456');
}

function graph_item($id, $days = 5)
{
  return array('id' => (string) $id, 'name' => "Event $id", 'start_time' => at($days) . ':00-0600', 'end_time' => at($days, '21:00') . ':00-0600');
}

test('6: paging is followed to the end', function () {
  connect_fake_page();
  Stub::$http = function ($url) {
    if (strpos($url, 'after=2') !== false) {
      return answer(array('data' => array(graph_item(3))));
    }
    return answer(array('data' => array(graph_item(1), graph_item(2)), 'paging' => array('next' => 'https://graph.facebook.com/v25.0/42/events?access_token=PAGETOKEN123&after=2')));
  };
  sync((new FacebookAPI())->fetchPageEvents());
  same(3, count(events('publish')));
});

test('6: a failure on a later page is a partial answer', function () {
  connect_fake_page();
  sync(array(ev(9, 'Already here', at(9))));
  Stub::$http = function ($url) {
    if (strpos($url, 'after=2') !== false) {
      return new WP_Error('http', 'timed out');
    }
    return answer(array('data' => array(graph_item(1)), 'paging' => array('next' => 'https://graph.facebook.com/v25.0/42/events?access_token=PAGETOKEN123&after=2')));
  };
  sync((new FacebookAPI())->fetchPageEvents());
  same(2, count(events('publish')));
});

test('8: tokens and secrets never reach the log', function () {
  connect_fake_page();
  Stub::$http = function ($url) {
    return new WP_Error('http', 'could not fetch ' . $url);
  };
  sync((new FacebookAPI())->fetchPageEvents());
  $log = json_encode(Stub::$log) . json_encode(Stub::$options['nrdfi_sync_state'] ?? '');
  check(count(Stub::$log) > 0, 'nothing was logged');
  foreach (array('PAGETOKEN123', 'USERTOKEN456', 'sssssssssssssssssssssssssssssssss', hash_hmac('sha256', 'PAGETOKEN123', 'sssssssssssssssssssssssssssssssss')) as $secret) {
    check(strpos($log, $secret) === false, 'a secret is in the log');
  }
});

test('8: every request has a timeout', function () {
  connect_fake_page();
  Stub::$http = function () {
    return answer(array('data' => array()));
  };
  (new FacebookAPI())->fetchPageEvents();
  foreach (Stub::$requests as list($url, $args)) {
    check(!empty($args['timeout']), 'no timeout');
  }
});

test('7: the picture goes when the trash is emptied', function () {
  (new \NrdFacebookImporter\Inc\Base\Lifecycle())->register();
  sync(array(ev(1, 'A', at(2), '', array('image_url' => 'https://cdn.test/a.jpg'))));
  $id = id_of(1);
  $picture = get_post_thumbnail_id($id);
  wp_trash_post($id);
  check(isset(Stub::$posts[$picture]), 'deleted too early');
  wp_delete_post($id, true);
  check(!isset(Stub::$posts[$picture]), 'left behind');
});

test('3: held removals can be confirmed or kept', function () {
  $all = array(ev(1, 'A', at(2)), ev(2, 'B', at(3)), ev(3, 'C', at(4)), ev(4, 'D', at(5)));
  sync($all);
  sync(array($all[0]));
  (new \NrdFacebookImporter\Inc\Base\HeldRemovals())->answer('keep');
  sync(array($all[0]));
  same(4, count(events('publish')), 'kept and not asked again');
  same(array(), get_option('nrdfi_held_removals'));
  sync($all);
  sync(array($all[0]));
  (new \NrdFacebookImporter\Inc\Base\HeldRemovals())->answer('remove');
  same(3, count(events('trash')));
});
