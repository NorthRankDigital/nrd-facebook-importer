<?php
/**
 * Phase 3: the buttons, kept edits and the preview.
 */

use NrdFacebookImporter\Inc\Admin\EventActions;
use NrdFacebookImporter\Inc\Api\CreatePostApi;
use NrdFacebookImporter\Inc\Sync\Planner;

function three() { return array(ev(1, 'A', at(2)), ev(2, 'B', at(3)), ev(3, 'C', at(4))); }

test('hide: survives syncs; show brings it back', function () {
  sync(three());
  $actions = new EventActions();
  $actions->hide(id_of(1));
  sync(three());
  same('draft', status_of(1));
  $actions->show(id_of(1));
  same('publish', status_of(1));
  sync(three());
  same('publish', status_of(1));
});

test('show: a hidden duplicate is shown and not merged again', function () {
  hosting_setup();
  sync(duplicate_pair());
  (new EventActions())->show(id_of(1));
  sync(duplicate_pair());
  same(2, count(events('publish')));
});

test('show: one co-hosted event can be shown while the rest stay off', function () {
  hosting_setup();
  update_option('nrd_facebook_importer_options', array('show_cohosted' => '0'));
  $both = array(owned(2, 'Theirs', '501', 'The Blue Trio'), owned(4, 'Also theirs', '502', 'Quiz Kings', array('start_time' => at(14))));
  sync($both);
  same(array('draft', 'draft'), array(status_of(2), status_of(4)));
  (new EventActions())->show(id_of(2));
  sync($both);
  same(array('publish', 'draft'), array(status_of(2), status_of(4)));
});

test('keep: a person\'s name and text survive a sync, and can be undone', function () {
  sync(array(ev(1, 'From Facebook', at(2), '', array('description' => 'Their words'))));
  $id = id_of(1);
  wp_update_post(array('ID' => $id, 'post_title' => 'My name', 'post_content' => 'My words'));
  update_post_meta($id, 'nrdfi_keep_title', '1');
  update_post_meta($id, 'nrdfi_keep_content', '1');
  sync(array(ev(1, 'Renamed on Facebook', at(2), '', array('description' => 'New words'))));
  same('My name', get_the_title($id));
  same('My words', Stub::$posts[$id]['post_content']);
  (new EventActions())->useFacebookVersion($id);
  same('Renamed on Facebook', get_the_title($id));
  same('New words', Stub::$posts[$id]['post_content']);
});

test('keep: a chosen picture is not replaced', function () {
  sync(array(ev(1, 'A', at(2), '', array('image_url' => 'https://cdn.test/one.jpg'))));
  $id = id_of(1);
  set_post_thumbnail($id, 555);
  update_post_meta($id, 'nrdfi_keep_image', '1');
  update_post_meta($id, 'nrdfi_event_img_url', 'https://venue.test/mine.jpg');
  sync(array(ev(1, 'A', at(2), '', array('image_url' => 'https://cdn.test/two.jpg'))));
  same(555, get_post_thumbnail_id($id));
  same('https://venue.test/mine.jpg', get_post_meta($id, 'nrdfi_event_img_url', true));
  same(1, count(Stub::$downloads));
});

test('preview: says what would happen and writes nothing', function () {
  sync(array(ev(1, 'A', at(2)), ev(2, 'B', at(3)), ev(3, 'C', at(4)), ev(4, 'D', at(5))));
  $before = serialize(array(Stub::$posts, Stub::$meta, Stub::$options, count(Stub::$log)));
  $plan = (new CreatePostApi())->preview(array(ev(1, 'A renamed', at(2)), ev(2, 'B', at(3)), ev(3, 'C', at(4)), ev(5, 'E', at(6))));
  same($before, serialize(array(Stub::$posts, Stub::$meta, Stub::$options, count(Stub::$log))));
  $what = array();
  foreach (Planner::describe($plan) as $row) {
    $what[] = $row['what'] . ':' . $row['title'];
  }
  sort($what);
  same(array('add:E', 'change:A renamed', 'remove:D'), $what);
});
