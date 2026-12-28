<?php
/**
 * Phase 4: the block's choice of events and the schema.org data.
 */

use NrdFacebookImporter\Inc\Front\Block;
use NrdFacebookImporter\Inc\Front\Schema;
use NrdFacebookImporter\Inc\Sync\Repository;

function rec($title, $days, array $more = array())
{
  return array_merge(Repository::blank(), array('status' => 'publish', 'source' => 'facebook', 'host' => 'hosted', 'title' => $title, 'start' => at($days)), $more);
}

function titles(array $attributes)
{
  $records = array(
    rec('Later', 9),
    rec('Sooner', 2),
    rec('Theirs', 3, array('host' => 'cohosted')),
    rec('Hand', 4, array('source' => 'manual', 'host' => '')),
    rec('Star', 8, array('featured' => '1')),
    rec('Hidden', 1, array('status' => 'draft')),
    rec('Gone', -2),
  );
  return array_column(Block::select($records, $attributes, new DateTimeImmutable('now', wp_timezone())), 'title');
}

test('block: published upcoming events, featured first', function () {
  same(array('Star', 'Sooner', 'Theirs', 'Hand', 'Later'), titles(array()));
  same(array('Sooner', 'Theirs'), titles(array('featuredFirst' => false, 'count' => 2)));
  same(array('Theirs'), titles(array('eventType' => 'cohosted')));
  same(array('Hand'), titles(array('eventType' => 'manual')));
});

test('schema: times carry the event\'s offset, and no place is invented for a co-host', function () {
  $data = Schema::data(rec('X', 5, array('offset' => '-05:00', 'end' => at(5, '21:00'))), 'The Copper Lantern', '', 'https://venue.test/events/x/');
  same(at(5) . ':00-05:00', $data['startDate']);
  same('The Copper Lantern', $data['location']['name']);
  $data = Schema::data(rec('Y', 5, array('host' => 'cohosted', 'owner_name' => 'The Blue Trio')), 'The Copper Lantern', '', 'u');
  check(!isset($data['location']), 'invented a place');
});
