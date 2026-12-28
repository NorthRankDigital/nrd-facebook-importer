<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Sync;

/**
 * Works out what the events should look like. Changes nothing itself, so the
 * same code serves the sync, the preview and the buttons on the Events screen.
 */
class Planner
{
  /** Hold removals when at least this many, and more than this share, of upcoming events would go. */
  const HOLD_COUNT = 3;
  const HOLD_SHARE = 0.4;

  private $settings;
  private $now;
  private $tz;

  public function __construct(array $settings, \DateTimeInterface $now, \DateTimeZone $tz)
  {
    $this->settings = array_merge(array(
      'page_id' => '',
      'venue_name' => '',
      'show_cohosted' => true,
      'default_image' => '',
      'default_image_id' => '',
    ), $settings);
    $this->now = $now;
    $this->tz = $tz;
  }

  /**
   * @param array      $records   Existing events, keyed by post ID.
   * @param array|null $read      What Facebook returned, or null when it was not asked.
   * @param array      $decisions Saved "same"/"different" answers.
   */
  public function plan(array $records, $read = null, array $decisions = array())
  {
    $plan = array(
      'before' => $records,
      'records' => $records,
      'review' => array(),
      'held' => array(),
      'warnings' => array(),
    );

    $seen = array();
    if ($read !== null && empty($read['error'])) {
      $seen = $this->merge($plan, $read);
      $this->removals($plan, $read, $seen);
    }

    $this->past($plan);
    $this->match($plan, $decisions);
    $this->visibility($plan);
    $this->pictures($plan);

    return $plan;
  }

  /** Put what Facebook sent into the records. Returns the IDs it sent. */
  private function merge(array &$plan, array $read)
  {
    $by_id = array();
    foreach ($plan['records'] as $key => $record) {
      if ($record['fb_id'] === '') {
        continue;
      }
      // Prefer a published copy, then anything not in the trash.
      if (!isset($by_id[$record['fb_id']]) || $this->rank($record) > $this->rank($plan['records'][$by_id[$record['fb_id']]])) {
        $by_id[$record['fb_id']] = $key;
      }
    }

    $seen = array();
    foreach ($read['events'] as $event) {
      $id = (string) $event['id'];
      if ($id === '' || isset($seen[$id])) {
        continue;
      }
      $seen[$id] = true;

      $offset = isset($event['utc_offset']) ? $event['utc_offset'] : '';
      $past = EventTime::isPast($event['start_time'], $event['end_time'], $offset, $this->now, $this->tz);

      if (isset($by_id[$id])) {
        $key = $by_id[$id];
        $record = $plan['records'][$key];

        if ($record['source'] === 'manual') {
          continue;
        }
        if ($record['status'] === 'trash' && $record['removed'] === '') {
          continue; // A person trashed it. Leave it there.
        }
        if ($record['status'] === 'trash') {
          if ($past) {
            continue;
          }
          $record['status'] = 'publish';
          $record['removed'] = '';
        }
      } else {
        if ($past) {
          continue;
        }
        $key = 'new:' . $id;
        $record = Repository::blank();
      }

      $record['source'] = 'facebook';
      $record['fb_id'] = $id;
      $record['keep_missing'] = '';

      $title = trim(wp_strip_all_tags($event['name']));
      $content = str_replace("\r\n", "\n", wp_kses_post($event['description']));
      // Compare with what Facebook sent last time: WordPress may re-encode what it stores.
      if ($record['keep_title'] === '' && ($record['fb_title'] !== $title || $record['fb_title'] === '')) {
        $record['title'] = $title;
      }
      if ($record['keep_content'] === '' && ($record['fb_content'] !== $content || $record['fb_content'] === '')) {
        $record['content'] = $content;
      }
      $record['fb_title'] = $title;
      $record['fb_content'] = $content;

      $record['start'] = $event['start_time'];
      $record['end'] = $event['end_time'];
      $record['offset'] = $offset;
      $record['img_url'] = $event['image_url'];
      $record['url'] = $event['event_url'];

      $this->owner($record, $event, !empty($read['fields_fallback']));

      $plan['records'][$key] = $record;
    }

    return $seen;
  }

  /** Who made the event: the connected page, someone else, or not said. */
  private function owner(array &$record, array $event, $fields_unavailable)
  {
    if ($fields_unavailable) {
      // Keep what an earlier sync learned.
      if ($record['host'] === '') {
        $record['host'] = 'unknown';
      }
      return;
    }

    $owner = isset($event['owner_id']) ? (string) $event['owner_id'] : '';
    $record['owner_id'] = $owner;
    $record['owner_name'] = isset($event['owner_name']) ? sanitize_text_field($event['owner_name']) : '';
    if (isset($event['ticket_uri'])) {
      $record['ticket'] = $event['ticket_uri'];
    }
    if (isset($event['place_name'])) {
      $record['place'] = sanitize_text_field($event['place_name']);
    }

    if ($owner === '') {
      $record['host'] = 'unknown';
    } else {
      $record['host'] = $owner === (string) $this->settings['page_id'] ? 'hosted' : 'cohosted';
    }
  }

  private function rank(array $record)
  {
    if ($record['status'] === 'trash') {
      return 0;
    }
    return $record['status'] === 'publish' ? 2 : 1;
  }

  private function upcoming(array $record)
  {
    $start = EventTime::moment($record['start'], $record['offset'], $this->tz);
    return $start && $start > $this->now;
  }

  /** Imported upcoming events that Facebook no longer lists. */
  private function removals(array &$plan, array $read, array $seen)
  {
    if (!$seen) {
      $plan['warnings'][] = 'Facebook returned no events, so nothing was removed.';
      return;
    }
    if (empty($read['complete'])) {
      $plan['warnings'][] = 'Facebook sent only part of the list, so nothing was removed.';
      return;
    }

    $until = isset($read['until']) ? (int) $read['until'] : 0;
    $total = 0;
    $gone = array();
    foreach ($plan['before'] as $key => $record) {
      if ($record['source'] !== 'facebook' || $record['status'] === 'trash' || !$this->upcoming($record)) {
        continue;
      }
      $start = EventTime::moment($record['start'], $record['offset'], $this->tz);
      if ($until && $start->getTimestamp() > $until) {
        continue; // Further ahead than this sync looked.
      }
      $total++;
      if (!isset($seen[$record['fb_id']]) && $record['keep_missing'] === '') {
        $gone[] = $key;
      }
    }

    $count = count($gone);
    $large = ($count >= self::HOLD_COUNT && $count > $total * self::HOLD_SHARE) || ($count >= 2 && $count === $total);
    if ($large) {
      $plan['held'] = $gone;
      $plan['warnings'][] = sprintf('Facebook no longer lists %d of %d upcoming events. They are still showing until someone confirms.', $count, $total);
      return;
    }

    foreach ($gone as $key) {
      $plan['records'][$key]['status'] = 'trash';
      $plan['records'][$key]['removed'] = 'missing';
    }
  }

  /** Past events leave the public list: imported ones to the trash, hand-made ones to draft. */
  private function past(array &$plan)
  {
    foreach ($plan['records'] as &$record) {
      if ($record['status'] === 'trash' || $record['status'] === 'new') {
        continue;
      }
      $past = EventTime::isPast($record['start'], $record['end'], $record['offset'], $this->now, $this->tz);
      if ($past && $record['source'] === 'facebook') {
        $record['status'] = 'trash';
        $record['removed'] = 'past';
      }
    }
    unset($record);
  }

  private function match(array &$plan, array $decisions)
  {
  }

  /** "Published = shown": decide which events are published. */
  private function visibility(array &$plan)
  {
    foreach ($plan['records'] as &$record) {
      if (!in_array($record['status'], array('new', 'publish', 'draft'), true)) {
        continue;
      }

      $past = EventTime::isPast($record['start'], $record['end'], $record['offset'], $this->now, $this->tz);
      $reason = '';
      if ($record['hidden_by'] === 'user') {
        $reason = 'user';
      } elseif ($record['merged_into'] !== '') {
        $reason = 'duplicate';
      } elseif (!$this->settings['show_cohosted'] && $record['host'] === 'cohosted' && $record['show_anyway'] === '') {
        $reason = 'cohost';
      } elseif ($past && $record['source'] !== 'facebook' && ($record['status'] === 'publish' || $record['hidden_by'] === 'past')) {
        $reason = 'past';
      }

      if ($reason !== '') {
        // Leave a person's own draft unmarked, so it is never published for them.
        if ($record['status'] !== 'draft' || $record['hidden_by'] !== '') {
          $record['hidden_by'] = $reason;
        }
        $record['status'] = 'draft';
      } elseif ($record['status'] === 'new') {
        $record['status'] = 'publish';
      } elseif ($record['hidden_by'] !== '') {
        $record['status'] = 'publish';
        $record['hidden_by'] = '';
      }
    }
    unset($record);
  }

  /** Decide which pictures need fetching. Only the path is compared: the signature changes. */
  private function pictures(array &$plan)
  {
    foreach ($plan['records'] as $key => &$record) {
      $record['image'] = '';
      if ($record['source'] !== 'facebook' || $record['status'] === 'trash' || $record['keep_image'] !== '') {
        continue;
      }
      $ours = $record['thumb'] !== '' && $record['thumb'] === $record['attachment'];
      $default = $record['thumb'] !== '' && $record['thumb'] === (string) $this->settings['default_image_id'];
      if ($record['thumb'] !== '' && !$ours && !$default) {
        continue; // A person chose this picture.
      }

      $url = $record['img_url'];
      if ($url === '' || $url === $this->settings['default_image']) {
        if ($record['thumb'] === '' && $this->settings['default_image_id'] !== '') {
          $record['image'] = 'default';
        }
        continue;
      }

      $path = (string) wp_parse_url($url, PHP_URL_PATH);
      if ($record['img_path'] === '' && $ours && isset($plan['before'][$key])) {
        // Events from before this version: is the saved file this picture?
        $stem = sanitize_file_name(pathinfo($path, PATHINFO_FILENAME));
        if ($stem !== '' && strpos($record['attachment_file'], $stem) === 0) {
          $record['img_path'] = $path;
        }
      }
      if ($record['thumb'] === '' || $default || $record['img_path'] !== $path) {
        $record['image'] = 'download';
      }
    }
    unset($record);
  }
}
