<?php
/**
 * Cases found on review. Each failed before its fix.
 */

use NrdFacebookImporter\Inc\Api\CustomFieldApi;
use NrdFacebookImporter\Inc\Base\Lifecycle;
use NrdFacebookImporter\Inc\Base\UserEdits;

function box_post($id, array $fields, array $was)
{
  $_POST = $fields + array('post_ID' => (string) $id, 'custom_meta_box_nonce' => 'nonce:save_custom_meta_box_data_' . $id, 'nrdfi_was' => $was);
}

test('review: the edit box of one event never writes into another', function () {
  $a = make_post(array('nrdfi_event_id' => 'AAA'), 'A');
  $b = make_post(array('nrdfi_event_id' => 'BBB'), 'B');
  $box = (new CustomFieldApi())->setFields(array(array('id' => 'nrdfi_event_id', 'title' => 'ID', 'type' => 'text')));
  box_post($a, array('nrdfi_event_id' => 'CCC'), array('nrdfi_event_id' => 'AAA'));
  $box->saveCustomMetaBoxData($b);
  same('BBB', get_post_meta($b, 'nrdfi_event_id', true));
  $box->saveCustomMetaBoxData($a);
  same('CCC', get_post_meta($a, 'nrdfi_event_id', true));
  $_POST = array();
});

test('review: a box left alone does not put old values back', function () {
  $a = make_post(array('nrdfi_event_img_url' => 'https://venue.test/new.jpg'), 'A');
  $box = (new CustomFieldApi())->setFields(array(array('id' => 'nrdfi_event_img_url', 'title' => 'P', 'type' => 'text')));
  box_post($a, array('nrdfi_event_img_url' => 'https://cdn.test/old.jpg'), array('nrdfi_event_img_url' => 'https://cdn.test/old.jpg'));
  $box->saveCustomMetaBoxData($a);
  same('https://venue.test/new.jpg', get_post_meta($a, 'nrdfi_event_img_url', true));
  $_POST = array();
});

test('review: an event a person trashed stays gone after the trash is emptied', function () {
  (new Lifecycle())->register();
  sync(array(ev(1, 'A', at(3))));
  $id = id_of(1);
  wp_trash_post($id);
  wp_delete_post($id, true);
  sync(array(ev(1, 'A', at(3))));
  same(0, count(events()));
});

test('review: trashing the shown copy does not bring out its twin', function () {
  hosting_setup();
  sync(duplicate_pair());
  $shown = id_of(2);
  wp_trash_post($shown);
  (new UserEdits())->status('trash', 'publish', get_post($shown));
  sync(duplicate_pair());
  same('draft', status_of(1));
});

test('review: saving without changes is not an edit', function () {
  sync(array(ev(1, 'Rock &amp;amp; Roll', at(3), '', array('description' => "One\nTwo"))));
  $id = id_of(1);
  $before = (object) array('post_title' => 'Rock &amp;amp; Roll', 'post_content' => "One\n\nTwo", 'post_status' => 'publish');
  $after = (object) array('post_title' => 'Rock &amp; Roll', 'post_content' => "<p>One</p>\n<p>Two</p>", 'post_status' => 'publish');
  (new UserEdits())->updated($id, $after, $before);
  same('', get_post_meta($id, 'nrdfi_keep_title', true));
  same('', get_post_meta($id, 'nrdfi_keep_content', true));
});

test('review: a changed default picture does not block a later cover', function () {
  update_option('nrd_facebook_importer_options', array('default_event_image_id' => 50));
  sync(array(ev(1, 'A', at(3))));
  same(50, get_post_thumbnail_id(id_of(1)));
  update_option('nrd_facebook_importer_options', array('default_event_image_id' => 60));
  update_option('nrdfi_default_image_ids', array(50));
  sync(array(ev(1, 'A', at(3))));
  same(60, get_post_thumbnail_id(id_of(1)), 'the new default');
  sync(array(ev(1, 'A', at(3), '', array('image_url' => 'https://cdn.test/a.jpg'))));
  same('/uploads/a.jpg', get_attached_file(get_post_thumbnail_id(id_of(1))));
});

test('review: without owners, a shared banner and blurb are not enough to merge', function () {
  $house = array('description' => 'Food trucks out front, sixteen taps inside, dogs welcome on the patio and the kitchen is open late every night.', 'image_url' => 'https://cdn.test/banner.jpg');
  sync(array(ev(1, 'Trivia', at(3), '', $house), ev(2, 'Open Mic', at(3), '', $house)));
  same(2, count(events('publish')));
});

test('review: a failed sync keeps the held question', function () {
  $all = array(ev(1, 'A', at(2)), ev(2, 'B', at(3)), ev(3, 'C', at(4)), ev(4, 'D', at(5)));
  sync($all);
  sync(array($all[0]));
  sync(array('error' => 'boom'));
  same(3, count(get_option('nrdfi_held_removals')));
});
