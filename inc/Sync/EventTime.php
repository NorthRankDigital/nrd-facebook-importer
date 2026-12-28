<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Sync;

/**
 * Event times are stored as the event's own clock time (Y-m-d\TH:i). The zone
 * is the offset Facebook sent, when there is one, and the site's zone otherwise.
 */
class EventTime {

    public static function moment( $wall, $offset = '', ?\DateTimeZone $tz = null ) {
    if ( empty( $wall ) ) {
        return null;
    }
    $zone = $tz ?: wp_timezone();
    if ( preg_match( '/^[+-]\d{2}:\d{2}$/', (string) $offset ) ) {
        $zone = new \DateTimeZone( $offset );
    }
    try {
        return new \DateTimeImmutable( $wall, $zone );
    } catch ( \Exception $e ) {
        return null;
    }
    }

    /** When the event is over: its end, or one hour after its start. */
    public static function over( $start, $end, $offset = '', ?\DateTimeZone $tz = null ) {
    $ends = self::moment( $end, $offset, $tz );
    if ( $ends ) {
        return $ends;
    }
    $starts = self::moment( $start, $offset, $tz );
    return $starts ? $starts->modify( '+1 hour' ) : null;
    }

    public static function isPast( $start, $end, $offset, \DateTimeInterface $now, ?\DateTimeZone $tz = null ) {
    $over = self::over( $start, $end, $offset, $tz );
    return $over ? $now > $over : false;
    }
}
