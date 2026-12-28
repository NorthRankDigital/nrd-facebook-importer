<?php
/**
 * Phase 2: hosted and co-hosted, and one event listed twice.
 */

use NrdFacebookImporter\Inc\Sync\Decisions;
use NrdFacebookImporter\Inc\Sync\Matcher;
use NrdFacebookImporter\Inc\Sync\Repository;

function listing($id, array $spec)
{
  list(list($owner, $owner_name), $name, $start, $more) = $spec;
  $days = 10 + (isset($more['days']) ? $more['days'] : 0);
  $record = Repository::blank();
  return array_merge($record, array(
    'fb_id' => (string) $id,
    'owner_id' => $owner,
    'owner_name' => $owner_name,
    'title' => $name,
    'start' => at($days, $start),
    'end' => isset($more['end']) ? at($days, $more['end']) : '',
    'content' => isset($more['desc']) ? $more['desc'] : '',
    'ticket' => isset($more['ticket']) ? $more['ticket'] : '',
    'img_url' => isset($more['cover']) ? $more['cover'] : '',
  ));
}

function matcher()
{
  return new Matcher(array('page_id' => '42', 'venue_name' => 'The Copper Lantern', 'default_image' => ''), wp_timezone());
}

/** @return array rows of (label, truth, verdict, score) */
function judge_pairs()
{
  $rows = array();
  foreach (require __DIR__ . '/pairs.php' as $i => list($label, $truth, $a, $b)) {
    $result = matcher()->compare(listing(1000 + 2 * $i, $a), listing(1001 + 2 * $i, $b));
    $back = matcher()->compare(listing(1001 + 2 * $i, $b), listing(1000 + 2 * $i, $a));
    same($result['verdict'], $back['verdict'], "$label depends on the order");
    $rows[] = array($label, $truth, $result['verdict'], $result['score']);
  }
  return $rows;
}

test('match: no two different events are ever merged', function () {
  $rows = judge_pairs();
  check(count($rows) >= 30, 'fewer than 30 pairs');
  foreach ($rows as list($label, $truth, $verdict)) {
    check(!($truth === 'different' && $verdict === 'sure'), "wrong merge: $label");
  }
});

test('match: a real duplicate is merged or asked about, never ignored', function () {
  $sure = 0;
  foreach (judge_pairs() as list($label, $truth, $verdict)) {
    check(!($truth === 'same' && $verdict === 'different'), "missed: $label");
    $sure += $truth === 'same' && $verdict === 'sure';
  }
  check($sure >= 7, "only $sure duplicates merged without asking");
});

function owned($id, $name, $owner, $owner_name, $more = array())
{
  return ev($id, $name, at(10, '19:00'), '', array_merge(array('owner_id' => $owner, 'owner_name' => $owner_name), $more));
}

function hosting_setup()
{
  update_option('nrd_facebook_importer_schedule', array('selected_page' => '42'));
  update_option('nrd_facebook_pages', array(array('id' => '42', 'name' => 'The Copper Lantern', 'access_token' => 'x')));
}

function meta_of($fb_id, $key) { return get_post_meta(id_of($fb_id), $key, true); }
function status_of($fb_id) { return get_post_status(id_of($fb_id)); }

test('host: hosted, co-hosted and unknown are told apart', function () {
  hosting_setup();
  sync(array(owned(1, 'Ours', '42', 'The Copper Lantern'), owned(2, 'Theirs', '501', 'The Blue Trio'), ev(3, 'Who knows', at(12))));
  same('hosted', meta_of(1, 'nrdfi_host_type'));
  same('cohosted', meta_of(2, 'nrdfi_host_type'));
  same('The Blue Trio', meta_of(2, 'nrdfi_owner_name'));
  same('unknown', meta_of(3, 'nrdfi_host_type'));
  same(3, count(events('publish')), 'nothing is hidden by default');
});

test('host: switching co-hosted events off hides only those, and back on shows them', function () {
  hosting_setup();
  sync(array(owned(1, 'Ours', '42', 'The Copper Lantern'), owned(2, 'Theirs', '501', 'The Blue Trio'), ev(3, 'Who knows', at(12))));
  update_option('nrd_facebook_importer_options', array('show_cohosted' => '0'));
  (new \NrdFacebookImporter\Inc\Api\CreatePostApi())->reconcile();
  same(array('publish', 'draft', 'publish'), array(status_of(1), status_of(2), status_of(3)));
  update_option('nrd_facebook_importer_options', array('show_cohosted' => '1'));
  (new \NrdFacebookImporter\Inc\Api\CreatePostApi())->reconcile();
  same('publish', status_of(2));
});

test('host: a refused owner field is retried without it and reported', function () {
  connect_fake_page();
  Stub::$http = function ($url) {
    if (strpos($url, 'owner') !== false) {
      return answer(array('error' => array('message' => 'Unsupported get request', 'code' => 100)), 400);
    }
    return answer(array('data' => array(graph_item(1))));
  };
  sync((new \NrdFacebookImporter\Inc\Api\External\FacebookAPI())->fetchPageEvents());
  same('publish', status_of(1));
  same('unknown', meta_of(1, 'nrdfi_host_type'));
  same(true, get_option('nrdfi_sync_state')['fields_fallback']);
});

function duplicate_pair()
{
  $text = 'An evening of standards and original tunes from a three piece band led by pianist Rosa Vale with a guest saxophone.';
  return array(
    owned(1, 'Blue Trio at The Copper Lantern', '501', 'The Blue Trio', array('description' => $text)),
    owned(2, 'The Blue Trio Live', '42', 'The Copper Lantern', array('description' => $text)),
  );
}

test('merge: a sure pair shows the hosted version and says why', function () {
  hosting_setup();
  sync(duplicate_pair());
  same('draft', status_of(1));
  same('publish', status_of(2));
  same('2', meta_of(1, 'nrdfi_merged_into'));
  check(strpos(meta_of(1, 'nrdfi_merge_reason'), 'Names share') !== false, 'no reason recorded');
  sync(duplicate_pair());
  same('draft', status_of(1), 'stable on the next sync');
});

test('merge: saying "different" shows both and is remembered after edits; undo restores', function () {
  hosting_setup();
  sync(duplicate_pair());
  Decisions::answer('1', '2', 'different');
  same(2, count(events('publish')));
  $edited = duplicate_pair();
  $edited[0]['name'] = 'Renamed by the partner';
  sync($edited);
  same(2, count(events('publish')));
  same(array(), get_option('nrdfi_review_pairs'), 'never asked again');
  sync(duplicate_pair());
  same(2, count(events('publish')), 'still remembered with the old name back');
  Decisions::undo('1', '2');
  same(1, count(events('publish')));
});

test('merge: a doubtful pair shows both, is listed, and "same" lets a person pick', function () {
  hosting_setup();
  $pair = array(owned(1, 'Friday Tunes', '42', 'The Copper Lantern', array('image_url' => 'https://cdn.test/55.jpg')), owned(2, 'Rosa Vale Residency', '501', 'The Blue Trio', array('image_url' => 'https://cdn.test/55.jpg')));
  sync($pair);
  same(2, count(events('publish')));
  $asked = get_option('nrdfi_review_pairs');
  same(array('1', '2'), array($asked[0]['a'], $asked[0]['b']));
  Decisions::answer('2', '1', 'same', '2');
  same(array('draft', 'publish'), array(status_of(1), status_of(2)));
  same(array(), get_option('nrdfi_review_pairs'));
  sync($pair);
  same(array('draft', 'publish'), array(status_of(1), status_of(2)), 'the pick survives a sync');
});

test('merge: when the shown copy goes away the other comes back', function () {
  hosting_setup();
  $others = array(ev(7, 'Other one', at(20)), ev(8, 'Other two', at(21)));
  sync(array_merge(duplicate_pair(), $others));
  sync(array_merge(array(duplicate_pair()[0]), $others));
  same(array('publish', 'trash'), array(status_of(1), status_of(2)));
});

test('merge: repeating dates are never matched with each other', function () {
  hosting_setup();
  sync(array(owned(1, 'Trivia', '42', 'x'), owned(2, 'Trivia', '42', 'x')));
  same(2, count(events('publish')));
});
