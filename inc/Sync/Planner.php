<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Sync;

/**
 * Works out what the events should look like. Changes nothing itself, so the
 * same code serves the sync, the preview and the buttons on the Events screen.
 */
class Planner {

    /** Hold removals when at least this many, and more than this share, of upcoming events would go. */
    const HOLD_COUNT = 3;
    const HOLD_SHARE = 0.4;

    private $settings;
    private $now;
    private $tz;

    public function __construct( array $settings, \DateTimeInterface $now, \DateTimeZone $tz ) {
    $this->settings = array_merge(
        array(
        'page_id'          => '',
        'venue_name'       => '',
        'show_cohosted'    => true,
        'default_image'    => '',
        'default_image_id' => '',
    ),
        $settings
        );
    $this->now      = $now;
    $this->tz       = $tz;
    }

    /**
     * @param array      $records   Existing events, keyed by post ID.
     * @param array|null $read      What Facebook returned, or null when it was not asked.
     * @param array      $decisions Saved "same"/"different" answers.
     */
    public function plan( array $records, $read = null, array $decisions = array() ) {
    $plan = array(
        'before'   => $records,
        'records'  => $records,
        'review'   => array(),
        'held'     => array(),
        'warnings' => array(),
    );

    $seen = array();
    if ( $read !== null && empty( $read['error'] ) ) {
        $seen = $this->merge( $plan, $read );
        $this->removals( $plan, $read, $seen );
    }

    $this->past( $plan );
    $this->match( $plan, $decisions );
    $this->visibility( $plan );
    $this->pictures( $plan );

    // Only ask about pairs where both would be on the website.
    $plan['review'] = array_values(
        array_filter(
        $plan['review'],
        function ( $pair ) use ( $plan ) {
        foreach ( array( $pair['a'], $pair['b'] ) as $key ) {
        if ( ! in_array( $plan['records'][ $key ]['status'], array( 'publish', 'new' ), true ) ) {
            return false;
        }
        }
        return true;
    }
        )
        );

    return $plan;
    }

    /** Put what Facebook sent into the records. Returns the IDs it sent. */
    private function merge( array &$plan, array $read ) {
    $by_id = array();
    foreach ( $plan['records'] as $key => $record ) {
        if ( $record['fb_id'] === '' ) {
        continue;
        }
        // Prefer a published copy, then anything not in the trash.
        if ( ! isset( $by_id[ $record['fb_id'] ] ) || $this->rank( $record ) > $this->rank( $plan['records'][ $by_id[ $record['fb_id'] ] ] ) ) {
        $by_id[ $record['fb_id'] ] = $key;
        }
    }

    $seen = array();
    foreach ( $read['events'] as $event ) {
        $id = (string) $event['id'];
        if ( $id === '' || isset( $seen[ $id ] ) ) {
        continue;
        }
        $seen[ $id ] = true;

        $offset = isset( $event['utc_offset'] ) ? $event['utc_offset'] : '';
        $past   = EventTime::isPast( $event['start_time'], $event['end_time'], $offset, $this->now, $this->tz );

        if ( isset( $by_id[ $id ] ) ) {
        $key    = $by_id[ $id ];
        $record = $plan['records'][ $key ];

        if ( $record['source'] === 'manual' ) {
            continue;
        }
        if ( $record['status'] === 'trash' && $record['removed'] === '' ) {
            continue; // A person trashed it. Leave it there.
        }
        if ( $record['status'] === 'trash' ) {
            if ( $past ) {
            continue;
            }
            $record['status']  = 'publish';
            $record['removed'] = '';
        }
        } else {
        if ( $past ) {
            continue;
        }
        $key    = 'new:' . $id;
        $record = Repository::blank();
        }

        $record['source']       = 'facebook';
        $record['fb_id']        = $id;
        $record['keep_missing'] = '';

        $title   = trim( wp_strip_all_tags( $event['name'] ) );
        $content = str_replace( "\r\n", "\n", wp_kses_post( $event['description'] ) );
        // Compare with what Facebook sent last time: WordPress may re-encode what it stores.
        if ( $record['keep_title'] === '' && ( $record['fb_title'] !== $title || $record['fb_title'] === '' ) ) {
        $record['title'] = $title;
        }
        if ( $record['keep_content'] === '' && ( $record['fb_content'] !== $content || $record['fb_content'] === '' ) ) {
        $record['content'] = $content;
        }
        $record['fb_title']   = $title;
        $record['fb_content'] = $content;

        $record['start']  = $event['start_time'];
        $record['end']    = $event['end_time'];
        $record['offset'] = $offset;
        // With a picture of their own, the site keeps showing that one.
        $record['fb_img_url'] = $event['image_url'];
        if ( $record['keep_image'] === '' ) {
        $record['img_url'] = $event['image_url'];
        }
        $record['url'] = $event['event_url'];

        $this->owner( $record, $event, ! empty( $read['fields_fallback'] ) );

        $plan['records'][ $key ] = $record;
    }

    return $seen;
    }

    /** The plan in words, for the preview screen. */
    public static function describe( array $plan ) {
    $rows = array();
    foreach ( $plan['records'] as $key => $record ) {
        $before = isset( $plan['before'][ $key ] ) ? $plan['before'][ $key ] : null;
        $row    = array(
'title'  => $record['title'],
'start'  => $record['start'],
'detail' => array(),
);
        if ( ! $before ) {
        if ( $record['status'] === 'trash' ) {
            continue;
        }
        $row['what'] = 'add';
        if ( $record['status'] === 'draft' ) {
            $row['detail'][] = self::hiddenBecause( $record );
        }
        } elseif ( $record['status'] === 'trash' ) {
        if ( $before['status'] === 'trash' ) {
            continue;
        }
        $row['what']     = 'remove';
        $row['detail'][] = $record['removed'] === 'past' ? 'it is over' : 'Facebook no longer lists it';
        } else {
        if ( $record['title'] !== $before['title'] ) {
            $row['detail'][] = 'new name (was "' . $before['title'] . '")';
        }
        if ( $record['content'] !== $before['content'] ) {
            $row['detail'][] = 'new description';
        }
        if ( $record['start'] !== $before['start'] || $record['end'] !== $before['end'] ) {
            $row['detail'][] = 'new time';
        }
        if ( $record['image'] !== '' ) {
            $row['detail'][] = 'new picture';
        }
        if ( $record['status'] === $before['status'] ) {
            if ( ! $row['detail'] ) {
            continue;
            }
            $row['what'] = 'change';
        } elseif ( $record['status'] === 'publish' ) {
            $row['what'] = 'show';
        } else {
            $row['what']     = 'hide';
            $row['detail'][] = self::hiddenBecause( $record );
        }
        }
        $rows[] = $row;
    }
    foreach ( $plan['held'] as $key ) {
        $record = $plan['records'][ $key ];
        $rows[] = array(
'what'   => 'held',
'title'  => $record['title'],
'start'  => $record['start'],
'detail' => array( 'not listed by Facebook; a person decides' ),
);
    }
    return $rows;
    }

    private static function hiddenBecause( array $record ) {
    $why = array(
        'user'      => 'hidden by you',
        'duplicate' => 'hidden: same event as another one',
        'cohost'    => 'hidden: co-hosted events are switched off',
        'past'      => 'it is over',
    );
    return isset( $why[ $record['hidden_by'] ] ) ? $why[ $record['hidden_by'] ] : 'hidden';
    }

    /** Who made the event: the connected page, someone else, or not said. */
    private function owner( array &$record, array $event, $fields_unavailable ) {
    if ( $fields_unavailable ) {
        // Keep what an earlier sync learned.
        if ( $record['host'] === '' ) {
        $record['host'] = 'unknown';
        }
        return;
    }

    $owner                = isset( $event['owner_id'] ) ? (string) $event['owner_id'] : '';
    $record['owner_id']   = $owner;
    $record['owner_name'] = isset( $event['owner_name'] ) ? sanitize_text_field( $event['owner_name'] ) : '';
    if ( isset( $event['ticket_uri'] ) ) {
        $record['ticket'] = $event['ticket_uri'];
    }
    if ( isset( $event['place_name'] ) ) {
        $record['place'] = sanitize_text_field( $event['place_name'] );
    }

    if ( $owner === '' ) {
        $record['host'] = 'unknown';
    } else {
        $record['host'] = $owner === (string) $this->settings['page_id'] ? 'hosted' : 'cohosted';
    }
    }

    private function rank( array $record ) {
    if ( $record['status'] === 'trash' ) {
        return 0;
    }
    return $record['status'] === 'publish' ? 2 : 1;
    }

    private function upcoming( array $record ) {
    $start = EventTime::moment( $record['start'], $record['offset'], $this->tz );
    return $start && $start > $this->now;
    }

    /** Imported upcoming events that Facebook no longer lists. */
    private function removals( array &$plan, array $read, array $seen ) {
    if ( ! $seen ) {
        $plan['warnings'][] = 'Facebook returned no events, so nothing was removed.';
        return;
    }
    if ( empty( $read['complete'] ) ) {
        $plan['warnings'][] = 'Facebook sent only part of the list, so nothing was removed.';
        return;
    }

    $until = isset( $read['until'] ) ? (int) $read['until'] : 0;
    $total = 0;
    $gone  = array();
    foreach ( $plan['before'] as $key => $record ) {
        if ( $record['source'] !== 'facebook' || $record['status'] === 'trash' || ! $this->upcoming( $record ) ) {
        continue;
        }
        $start = EventTime::moment( $record['start'], $record['offset'], $this->tz );
        if ( $until && $start->getTimestamp() > $until ) {
        continue; // Further ahead than this sync looked.
        }
        ++$total;
        if ( ! isset( $seen[ $record['fb_id'] ] ) && $record['keep_missing'] === '' ) {
        $gone[] = $key;
        }
    }

    $count = count( $gone );
    $large = ( $count >= self::HOLD_COUNT && $count > $total * self::HOLD_SHARE ) || ( $count >= 2 && $count === $total );
    if ( $large ) {
        $plan['held']       = $gone;
        $plan['warnings'][] = sprintf( 'Facebook no longer lists %d of %d upcoming events. They are still showing until someone confirms.', $count, $total );
        return;
    }

    foreach ( $gone as $key ) {
        $plan['records'][ $key ]['status']  = 'trash';
        $plan['records'][ $key ]['removed'] = 'missing';
    }
    }

    /** Past events leave the public list: imported ones to the trash, hand-made ones to draft. */
    private function past( array &$plan ) {
    foreach ( $plan['records'] as &$record ) {
        if ( $record['status'] === 'trash' || $record['status'] === 'new' ) {
        continue;
        }
        $past = EventTime::isPast( $record['start'], $record['end'], $record['offset'], $this->now, $this->tz );
        if ( $past && $record['source'] === 'facebook' ) {
        $record['status']  = 'trash';
        $record['removed'] = 'past';
        }
    }
    unset( $record );
    }

    /**
     * Show one of each real event. Sure matches and "same event" answers hide the
     * extra copies; doubtful pairs are listed for a person.
     */
    private function match( array &$plan, array $decisions ) {
    $matcher = new Matcher( $this->settings, $this->tz );

    $keys = array();
    foreach ( $plan['records'] as $key => $record ) {
        if ( $record['source'] !== 'facebook' || $record['fb_id'] === '' || $record['status'] === 'trash'
        || EventTime::isPast( $record['start'], $record['end'], $record['offset'], $this->now, $this->tz ) ) {
        continue;
        }
        $keys[]                                  = $key;
        $plan['records'][ $key ]['merged_into']  = '';
        $plan['records'][ $key ]['merge_reason'] = '';
    }

    $links  = array();
    $unsure = array();
    $count  = count( $keys );
    for ( $i = 0; $i < $count; $i++ ) {
        for ( $j = $i + 1; $j < $count; $j++ ) {
        $a     = $plan['records'][ $keys[ $i ] ];
        $b     = $plan['records'][ $keys[ $j ] ];
        $saved = isset( $decisions[ Matcher::key( $a['fb_id'], $b['fb_id'] ) ] ) ? $decisions[ Matcher::key( $a['fb_id'], $b['fb_id'] ) ] : null;
        if ( $saved ) {
            if ( $saved['answer'] === 'same' ) {
            $links[] = array(
'a'     => $keys[ $i ],
'b'     => $keys[ $j ],
'order' => 1000,
'why'   => 'You said these are the same event',
'saved' => $saved,
);
            }
            continue;
        }
        $result = $matcher->compare( $a, $b );
        $pair   = array(
'a'       => $keys[ $i ],
'b'       => $keys[ $j ],
'order'   => $result['score'],
'score'   => $result['score'],
'reasons' => $result['reasons'],
'why'     => implode( '. ', $result['reasons'] ),
);
        if ( $result['verdict'] === Matcher::SURE ) {
            $links[] = $pair;
        } elseif ( $result['verdict'] === Matcher::UNSURE ) {
            $unsure[] = $pair;
        }
        }
    }
    usort(
        $links,
        function ( $x, $y ) {
        return $y['order'] - $x['order'];
    }
        );

    // Join sure pairs into groups, never putting two of one owner's events together.
    $group = array();
    foreach ( $keys as $key ) {
        $group[ $key ] = array( $key );
    }
    $head   = array_combine( $keys, $keys ) ?: array();
    $why    = array();
    $choice = array();
    foreach ( $links as $link ) {
        $one = $head[ $link['a'] ];
        $two = $head[ $link['b'] ];
        if ( $one !== $two && empty( $link['saved'] ) && ! $this->canJoin( $plan['records'], $group[ $one ], $group[ $two ], $decisions ) ) {
        $unsure[] = $link;
        continue;
        }
        if ( ! empty( $link['saved']['show'] ) ) {
        $choice[ (string) $link['saved']['show'] ] = isset( $link['saved']['time'] ) ? $link['saved']['time'] : 0;
        }
        $why[ $link['a'] ][] = $link['why'];
        $why[ $link['b'] ][] = $link['why'];
        if ( $one !== $two ) {
        foreach ( $group[ $two ] as $member ) {
            $head[ $member ] = $one;
            $group[ $one ][] = $member;
        }
        unset( $group[ $two ] );
        }
    }

    foreach ( $group as $members ) {
        if ( count( $members ) < 2 ) {
        continue;
        }
        $winner = $this->winner( $plan['records'], $members, $choice );
        foreach ( $members as $member ) {
        if ( $member !== $winner ) {
            $plan['records'][ $member ]['merged_into']  = $plan['records'][ $winner ]['fb_id'];
            $plan['records'][ $member ]['merge_reason'] = implode( '. ', array_unique( $why[ $member ] ) );
        }
        }
    }

    foreach ( $unsure as $pair ) {
        if ( $head[ $pair['a'] ] !== $head[ $pair['b'] ] ) {
        $plan['review'][] = $pair;
        }
    }
    }

    private function canJoin( array $records, array $one, array $two, array $decisions ) {
    foreach ( $one as $a ) {
        foreach ( $two as $b ) {
        $x     = $records[ $a ];
        $y     = $records[ $b ];
        $saved = isset( $decisions[ Matcher::key( $x['fb_id'], $y['fb_id'] ) ] ) ? $decisions[ Matcher::key( $x['fb_id'], $y['fb_id'] ) ]['answer'] : '';
        if ( $saved === 'different' || ( $saved !== 'same' && $x['owner_id'] !== '' && $x['owner_id'] === $y['owner_id'] ) ) {
            return false;
        }
        }
    }
    return true;
    }

    /** Which copy to show: the one a person picked, else the venue's own, else the fullest. */
    private function winner( array $records, array $members, array $choice ) {
    $score = function ( $key ) use ( $records, $choice ) {
        $r      = $records[ $key ];
        $picked = isset( $choice[ $r['fb_id'] ] ) ? 1 + $choice[ $r['fb_id'] ] : 0;
        // With co-hosted events switched off, a co-hosted copy could not be shown anyway.
        $showable = ( $this->settings['show_cohosted'] || $r['host'] !== 'cohosted' ) ? 1 : 0;
        return array( $showable, $picked, $r['host'] === 'hosted' ? 1 : 0, $r['hidden_by'] === 'user' ? 0 : 1, $r['img_url'] !== '' ? 1 : 0, strlen( $r['content'] ) );
    };
    $best  = $members[0];
    foreach ( $members as $member ) {
        if ( $score( $member ) > $score( $best ) ) {
        $best = $member;
        }
    }
    return $best;
    }

    /** "Published = shown": decide which events are published. */
    private function visibility( array &$plan ) {
    foreach ( $plan['records'] as &$record ) {
        if ( ! in_array( $record['status'], array( 'new', 'publish', 'draft' ), true ) ) {
        continue;
        }

        $past   = EventTime::isPast( $record['start'], $record['end'], $record['offset'], $this->now, $this->tz );
        $reason = '';
        if ( $record['hidden_by'] === 'user' ) {
        $reason = 'user';
        } elseif ( $record['merged_into'] !== '' ) {
        $reason = 'duplicate';
        } elseif ( ! $this->settings['show_cohosted'] && $record['host'] === 'cohosted' && $record['show_anyway'] === '' ) {
        $reason = 'cohost';
        } elseif ( $past && $record['source'] !== 'facebook' && ( $record['status'] === 'publish' || $record['hidden_by'] === 'past' ) ) {
        $reason = 'past';
        }

        if ( $reason !== '' ) {
        // Leave a person's own draft unmarked, so it is never published for them.
        if ( $record['status'] !== 'draft' || $record['hidden_by'] !== '' ) {
            $record['hidden_by'] = $reason;
        }
        $record['status'] = 'draft';
        } elseif ( $record['status'] === 'new' ) {
        $record['status'] = 'publish';
        } elseif ( $record['hidden_by'] !== '' ) {
        $record['status']    = 'publish';
        $record['hidden_by'] = '';
        }
    }
    unset( $record );
    }

    /** Decide which pictures need fetching. Only the path is compared: the signature changes. */
    private function pictures( array &$plan ) {
    foreach ( $plan['records'] as $key => &$record ) {
        $record['image'] = '';
        if ( $record['source'] !== 'facebook' || $record['status'] === 'trash' || $record['keep_image'] !== '' ) {
        continue;
        }
        $ours    = $record['thumb'] !== '' && $record['thumb'] === $record['attachment'];
        $default = $record['thumb'] !== '' && $record['thumb'] === (string) $this->settings['default_image_id'];
        if ( $record['thumb'] !== '' && ! $ours && ! $default ) {
        continue; // A person chose this picture.
        }

        $url = $record['img_url'];
        if ( $url === '' || $url === $this->settings['default_image'] ) {
        if ( $record['thumb'] === '' && $this->settings['default_image_id'] !== '' ) {
            $record['image'] = 'default';
        }
        continue;
        }

        $path = (string) wp_parse_url( $url, PHP_URL_PATH );
        if ( $record['img_path'] === '' && $ours && isset( $plan['before'][ $key ] ) ) {
        // Events from before this version: is the saved file this picture?
        $stem = sanitize_file_name( pathinfo( $path, PATHINFO_FILENAME ) );
        if ( $stem !== '' && strpos( $record['attachment_file'], $stem ) === 0 ) {
            $record['img_path'] = $path;
        }
        }
        if ( $record['thumb'] === '' || $default || $record['img_path'] !== $path ) {
        $record['image'] = 'download';
        }
    }
    unset( $record );
    }
}
