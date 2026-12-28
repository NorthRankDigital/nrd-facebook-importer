<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Sync;

use NrdFacebookImporter\Inc\Api\CreatePostApi;

/**
 * A person's "same event" / "different events" answers, kept by Facebook ID so
 * a pair is never asked about twice, even after either event is edited.
 */
class Decisions {

    const OPTION = 'nrdfi_match_decisions';

    public static function all() {
    return (array) get_option( self::OPTION, array() );
    }

    /** @param string $show For "same": the Facebook ID of the version to show, or ''. */
    public static function answer( $a, $b, $answer, $show = '' ) {
    if ( (string) $a === '' || (string) $b === '' || (string) $a === (string) $b || ! in_array( $answer, array( 'same', 'different' ), true ) ) {
        return false;
    }
    $all                           = self::all();
    $all[ Matcher::key( $a, $b ) ] = array(
        'answer' => $answer,
        'show'   => in_array( (string) $show, array( (string) $a, (string) $b ), true ) ? (string) $show : '',
        'time'   => time(),
    );
    update_option( self::OPTION, $all, false );
    ( new CreatePostApi() )->reconcile();
    return true;
    }

    public static function undo( $a, $b ) {
    $all = self::all();
    unset( $all[ Matcher::key( $a, $b ) ] );
    update_option( self::OPTION, $all, false );
    ( new CreatePostApi() )->reconcile();
    }
}
