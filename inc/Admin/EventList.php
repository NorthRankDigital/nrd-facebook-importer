<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Admin;

use NrdFacebookImporter\Inc\Sync\EventTime;

/**
 * Filtering, ordering and wording for the Events screen.
 */
class EventList {

    const PER_PAGE = 25;

    public static function isPast( array $record ) {
    return EventTime::isPast( $record['start'], $record['end'], $record['offset'], new \DateTimeImmutable( 'now', wp_timezone() ) );
    }

    /** @return array array(records for this page, total) */
    public static function filter( array $records, $source, $status, $month, $page ) {
    $out = array();
    foreach ( $records as $record ) {
        $past  = self::isPast( $record );
        $trash = $record['status'] === 'trash';
        $shown = $record['status'] === 'publish';
        $match = array(
        'upcoming' => ! $trash && ! $past,
        'shown'    => $shown && ! $past,
        'hidden'   => ! $trash && ! $shown && ! $past,
        'past'     => $past,
        'trash'    => $trash,
        );
        if ( isset( $match[ $status ] ) && ! $match[ $status ] ) {
        continue;
        }
        $manual = $record['source'] !== 'facebook';
        if ( ( $source === 'manual' && ! $manual ) || ( $source === 'hosted' && ( $manual || $record['host'] !== 'hosted' ) ) || ( $source === 'cohosted' && ( $manual || $record['host'] !== 'cohosted' ) ) ) {
        continue;
        }
        if ( $month !== '' && strpos( $record['start'], $month ) !== 0 ) {
        continue;
        }
        $out[] = $record;
    }
    $newest_first = $status === 'past' || $status === 'trash';
    usort(
        $out,
        function ( $a, $b ) use ( $newest_first ) {
        return $newest_first ? strcmp( $b['start'], $a['start'] ) : strcmp( $a['start'], $b['start'] );
    }
        );
    return array( array_slice( $out, ( max( 1, $page ) - 1 ) * self::PER_PAGE, self::PER_PAGE ), count( $out ) );
    }

    /** Hosted, Co-hosted with X, Added by hand. */
    public static function label( array $record ) {
    if ( $record['source'] === 'manual' ) {
        return 'Added by hand';
    }
    if ( $record['source'] !== 'facebook' ) {
        return $record['fb_id'] === '' ? 'Added by hand' : 'From before the update';
    }
    if ( $record['host'] === 'hosted' ) {
        return 'Hosted';
    }
    if ( $record['host'] === 'cohosted' ) {
        return $record['owner_name'] !== '' ? 'Co-hosted with ' . $record['owner_name'] : 'Co-hosted';
    }
    return 'Host unknown';
    }

    public static function status( array $record, array $by_fb_id ) {
    if ( $record['status'] === 'trash' ) {
        return 'In the trash';
    }
    if ( $record['status'] === 'publish' ) {
        return self::isPast( $record ) ? 'Past, still shown' : 'Shown on website';
    }
    if ( $record['hidden_by'] === 'user' ) {
        return 'Hidden by you';
    }
    if ( $record['merged_into'] !== '' ) {
        $winner = isset( $by_fb_id[ $record['merged_into'] ] ) ? $by_fb_id[ $record['merged_into'] ]['title'] : '';
        return 'Hidden: same event as ' . ( $winner !== '' ? '“' . $winner . '”' : 'another one' );
    }
    if ( $record['hidden_by'] === 'cohost' ) {
        return 'Hidden: co-hosted events are off';
    }
    if ( $record['hidden_by'] === 'past' ) {
        return 'Past';
    }
    $other = array(
'draft'   => 'Draft',
'pending' => 'Waiting for review',
'private' => 'Private',
'future'  => 'Scheduled',
);
    return isset( $other[ $record['status'] ] ) ? $other[ $record['status'] ] : $record['status'];
    }

    /** "Fri, Jan 8, 2027, 7:00 pm – 9:00 pm", in the event's own clock time. */
    public static function when( array $record ) {
    $utc   = new \DateTimeZone( 'UTC' );
    $start = EventTime::moment( $record['start'], '', $utc );
    if ( ! $start ) {
        return 'No date';
    }
    $time = get_option( 'time_format', 'g:i a' );
    $text = wp_date( 'D, M j, Y, ' . $time, $start->getTimestamp(), $utc );
    $end  = EventTime::moment( $record['end'], '', $utc );
    if ( $end ) {
        $same_day = $end->format( 'Y-m-d' ) === $start->format( 'Y-m-d' );
        $text    .= ' – ' . wp_date( $same_day ? $time : 'D, M j, ' . $time, $end->getTimestamp(), $utc );
    }
    // Say so when the event's clock is not the site's.
    if ( $record['offset'] !== '' ) {
        $here = ( new \DateTimeImmutable( $record['start'], wp_timezone() ) )->format( 'P' );
        if ( $here !== $record['offset'] ) {
        $text .= ' (UTC' . $record['offset'] . ')';
        }
    }
    return $text;
    }
}
