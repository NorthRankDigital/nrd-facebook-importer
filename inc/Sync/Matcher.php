<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Sync;

/**
 * Is it one real event listed twice (say by the venue and by a partner)?
 *
 * "sure" is deliberately hard to reach: sharing a time slot is never enough, and
 * it takes two independent strong signs on top of starting together. Anything
 * doubtful is "unsure" and a person decides.
 */
class Matcher {

    const SURE      = 'sure';
    const UNSURE    = 'unsure';
    const DIFFERENT = 'different';

    /** Words that say nothing about which event this is. */
    const COMMON = 'a an and are at be by day edition event evening every for free from ft feat featuring get has here hosted host in is it its join just live monthly music my night of on or our out party present presents show special the this to tonight tour up us we weekly with you your annual come coming doors starts start time ticket tickets admission cover no bar pub brewery taproom venue pm am';

    /** Words that set two listings apart even when everything else agrees. */
    const MARKERS = 'early late matinee kids adults family junior senior part round session acoustic afterparty rehearsal';

    const DATES = 'january february march april may june july august september october november december jan feb mar apr jun jul aug sep sept oct nov dec monday tuesday wednesday thursday friday saturday sunday mon tue tues wed thu thur thurs fri sat sun';

    private $page_id;
    private $venue_words;
    private $default_image;
    private $tz;

    public function __construct( array $settings, \DateTimeZone $tz ) {
    $this->page_id       = (string) $settings['page_id'];
    $this->default_image = (string) $settings['default_image'];
    $this->venue_words   = array_flip( $this->words( $settings['venue_name'] ) );
    $this->tz            = $tz;
    }

    /** The key a saved answer about two Facebook events is stored under. */
    public static function key( $a, $b ) {
    $pair = array( (string) $a, (string) $b );
    sort( $pair, SORT_STRING );
    return implode( '|', $pair );
    }

    /** @return array array('verdict' => ..., 'score' => 0-100, 'reasons' => string[]) */
    public function compare( array $a, array $b ) {
    $different = array(
'verdict' => self::DIFFERENT,
'score'   => 0,
'reasons' => array(),
);

    // The same owner never lists one event twice; repeating dates are separate events.
    if ( $a['fb_id'] === $b['fb_id'] || ( $a['owner_id'] !== '' && $a['owner_id'] === $b['owner_id'] ) ) {
        return $different;
    }

    $a_start = EventTime::moment( $a['start'], $a['offset'], $this->tz );
    $b_start = EventTime::moment( $b['start'], $b['offset'], $this->tz );
    if ( ! $a_start || ! $b_start ) {
        return $different;
    }
    $a_end = EventTime::moment( $a['end'], $a['offset'], $this->tz ) ?: $a_start->modify( '+2 hours' );
    $b_end = EventTime::moment( $b['end'], $b['offset'], $this->tz ) ?: $b_start->modify( '+2 hours' );

    $gap     = abs( $a_start->getTimestamp() - $b_start->getTimestamp() ) / 60;
    $overlap = $a_start < $b_end && $b_start < $a_end;
    if ( ! $overlap && $gap > 120 ) {
        return $different;
    }

    $reasons = array();
    if ( $gap <= 15 ) {
        $score     = 30;
        $reasons[] = 'Start at the same time';
    } elseif ( $gap <= 60 ) {
        $score     = $gap <= 30 ? 25 : 15;
        $reasons[] = sprintf( 'Start %d minutes apart', (int) $gap );
    } else {
        $score     = $overlap ? 5 : 8;
        $reasons[] = $overlap ? 'Times overlap' : 'Start within two hours';
    }

    // Names.
    $a_name      = $this->distinctive( $a['title'] );
    $b_name      = $this->distinctive( $b['title'] );
    $shared      = array_keys( array_intersect_key( $a_name, $b_name ) );
    $smaller     = min( count( $a_name ), count( $b_name ) );
    $name_weak   = count( $shared ) > 0;
    $name_strong = $name_weak && (
        ( count( $a_name ) === count( $b_name ) && count( $shared ) === count( $a_name ) )
        || ( count( $shared ) >= 2 && count( $shared ) / $smaller >= 0.6 )
    );
    if ( $name_weak ) {
        $score    += $name_strong ? 35 : 15;
        $reasons[] = 'Names share: ' . implode( ', ', array_slice( $shared, 0, 5 ) );
    }

    // Descriptions.
    list($desc_strong, $desc_weak) = $this->descriptions( $a['content'], $b['content'] );
    if ( $desc_strong || $desc_weak ) {
        $score    += $desc_strong ? 20 : 8;
        $reasons[] = $desc_strong ? 'Descriptions match' : 'Descriptions are alike';
    }

    $a_ticket        = $this->ticket( $a['ticket'] );
    $b_ticket        = $this->ticket( $b['ticket'] );
    $ticket          = $a_ticket !== '' && $a_ticket === $b_ticket;
    $ticket_conflict = $a_ticket !== '' && $b_ticket !== '' && $a_ticket !== $b_ticket;
    if ( $ticket ) {
        $score    += 20;
        $reasons[] = 'Same ticket link';
    }

    // Facebook's own picture, even when the site shows another one.
    $a_cover = $this->cover( ! empty( $a['fb_img_url'] ) ? $a['fb_img_url'] : $a['img_url'] );
    $cover   = $a_cover !== '' && $a_cover === $this->cover( ! empty( $b['fb_img_url'] ) ? $b['fb_img_url'] : $b['img_url'] );
    if ( $cover ) {
        $score    += 20;
        $reasons[] = 'Same picture';
    }

    $named = $this->names( $a, $b ) || $this->names( $b, $a );
    if ( $named ) {
        $score    += 10;
        $reasons[] = 'One names the other\'s host';
    }

    $score    = min( 100, $score );
    $signs    = (int) $name_strong + (int) $desc_strong + (int) $ticket + (int) $cover + (int) ( $named && $name_weak );
    $anchored = $name_weak || ( $cover && $desc_strong );
    $marked   = $this->markers( $a['title'] ) !== $this->markers( $b['title'] );

    if ( $gap <= 30 && $signs >= 2 && $anchored && ! $marked && ( ! $ticket_conflict || ( $cover && $name_strong ) ) ) {
        return array(
'verdict' => self::SURE,
'score'   => $score,
'reasons' => $reasons,
);
    }

    $something = $name_weak || $desc_weak || $desc_strong || $ticket || $cover || $named;
    // Far apart starts (a day-long event, say) need something solid to be worth asking about.
    if ( $gap > 120 ) {
        $something = $name_strong || $ticket || $cover;
    }

    return array(
'verdict' => $something ? self::UNSURE : self::DIFFERENT,
'score'   => $score,
'reasons' => $reasons,
);
    }

    private function plain( $text ) {
    $text = wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) );
    $text = strtolower( remove_accents( $text ) );
    $text = preg_replace( '#https?://\S+#', ' ', $text );
    $text = str_replace( array( '&', "\xE2\x80\x99" ), array( ' and ', "'" ), $text );
    $text = preg_replace( "/'s\b|'/", '', $text );
    // Times and dates.
    $text = preg_replace( '#\b\d{1,2}(:\d{2})?\s*(am|pm|a\.m\.|p\.m\.)#', ' ', $text );
    $text = preg_replace( '#\b\d{1,2}:\d{2}\b|\b\d{1,2}/\d{1,2}(/\d{2,4})?\b|\b\d+(st|nd|rd|th)\b|\b20\d{2}\b#', ' ', $text );
    return trim( preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $text ) );
    }

    private function words( $text ) {
    $plain = $this->plain( $text );
    return $plain === '' ? array() : explode( ' ', $plain );
    }

    /** Words that identify an event, as array keys. */
    private function distinctive( $text ) {
    static $skip = null;
    if ( $skip === null ) {
        $skip = array_flip( array_merge( explode( ' ', self::COMMON ), explode( ' ', self::DATES ) ) );
    }
    $out = array();
    foreach ( $this->words( $text ) as $word ) {
        if ( isset( $skip[ $word ] ) || isset( $this->venue_words[ $word ] ) || ( strlen( $word ) < 2 && ! ctype_digit( $word ) ) ) {
        continue;
        }
        if ( strlen( $word ) > 3 && substr( $word, -1 ) === 's' && substr( $word, -2 ) !== 'ss' ) {
        $word = substr( $word, 0, -1 );
        }
        if ( ! isset( $skip[ $word ] ) ) {
        $out[ $word ] = true;
        }
    }
    return $out;
    }

    private function markers( $title ) {
    $markers = array_flip( explode( ' ', self::MARKERS ) );
    $found   = array();
    foreach ( $this->words( $title ) as $word ) {
        if ( isset( $markers[ $word ] ) || ctype_digit( $word ) ) {
        $found[] = $word;
        }
    }
    sort( $found );
    return $found;
    }

    /** @return array array(strong, weak) */
    private function descriptions( $a, $b ) {
    $a_words = $this->words( $a );
    $b_words = $this->words( $b );
    if ( count( $a_words ) < 6 || count( $b_words ) < 6 ) {
        return array( false, false );
    }

    $a_set     = $this->distinctive( $a );
    $b_set     = $this->distinctive( $b );
    $shared    = count( array_intersect_key( $a_set, $b_set ) );
    $contained = $shared / max( 1, min( count( $a_set ), count( $b_set ) ) );

    // Runs of four words that both contain: copied text.
    $a_runs = $this->runs( $a_words );
    $b_runs = $this->runs( $b_words );
    $copied = count( array_intersect_key( $a_runs, $b_runs ) ) / max( 1, min( count( $a_runs ), count( $b_runs ) ) );

    $strong = ( min( count( $a_words ), count( $b_words ) ) >= 15 && $copied >= 0.5 ) || ( $shared >= 8 && $contained >= 0.7 );
    $weak   = ( $shared >= 4 && $contained >= 0.35 ) || $copied >= 0.25;
    return array( $strong, $weak );
    }

    private function runs( array $words ) {
    $runs = array();
    $last = count( $words ) - 4;
    for ( $i = 0; $i <= $last; $i++ ) {
        $runs[ implode( ' ', array_slice( $words, $i, 4 ) ) ] = true;
    }
    return $runs;
    }

    /** A ticket link without its tracking; '' for a general box office page. */
    private function ticket( $url ) {
    $parts = wp_parse_url( (string) $url );
    if ( empty( $parts['host'] ) ) {
        return '';
    }
    $path  = isset( $parts['path'] ) ? rtrim( $parts['path'], '/' ) : '';
    $query = array();
    if ( ! empty( $parts['query'] ) ) {
        parse_str( $parts['query'], $query );
        foreach ( array_keys( $query ) as $name ) {
        if ( preg_match( '/^(utm_|fbclid|aff|ref|source|mc_)/', $name ) ) {
            unset( $query[ $name ] );
        }
        }
        ksort( $query );
    }
    if ( ! $query && preg_match( '#^(/(tickets?|events?|shows|calendar|box-office))?$#i', $path ) ) {
        return '';
    }
    return preg_replace( '/^www\./', '', strtolower( $parts['host'] ) ) . $path . ( $query ? '?' . http_build_query( $query ) : '' );
    }

    private function cover( $url ) {
    if ( $url === '' || $url === $this->default_image ) {
        return '';
    }
    return basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
    }

    /** Does $a's text name the host of $b? The connected page does not count. */
    private function names( array $a, array $b ) {
    if ( $b['owner_name'] === '' || $b['owner_id'] === $this->page_id ) {
        return false;
    }
    $name = $this->plain( $b['owner_name'] );
    $name = preg_replace( '/^the /', '', $name );
    if ( strlen( $name ) < 4 ) {
        return false;
    }
    return strpos( ' ' . $this->plain( $a['title'] . ' ' . $a['content'] ) . ' ', ' ' . $name . ' ' ) !== false;
    }
}
