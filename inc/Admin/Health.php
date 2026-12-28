<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Admin;

use NrdFacebookImporter\Inc\Api\CreatePostApi;
use NrdFacebookImporter\Inc\Base\TokenManager;

/**
 * The state of the connection, in one plain line.
 */
class Health {

    /** @return array array('level' => 'good'|'warning'|'bad', 'text' => ...) */
    public static function connection() {
    $app      = (array) get_option( 'nrd_facebook_importer', array() );
    $tokens   = new TokenManager();
    $state    = (array) get_option( 'nrdfi_sync_state', array() );
    $settings = CreatePostApi::settings();

    if ( empty( $app['nrdfi_facebook_app_id'] ) || empty( $app['nrdfi_facebook_app_secret'] ) ) {
        return self::line( 'bad', 'Facebook is not set up yet.' );
    }
    if ( ! $tokens->isUserTokenSet() && ! $tokens->hasValidPageToken() ) {
        return self::line( 'bad', 'Not connected to Facebook yet.' );
    }
    if ( $settings['page_id'] === '' ) {
        return self::line( 'bad', 'Connected, but no Facebook page is chosen.' );
    }
    if ( isset( $state['ok'] ) && ! $state['ok'] ) {
        if ( (int) $state['code'] === 190 ) {
        return self::line( 'bad', 'Facebook says the sign-in is no longer valid. An administrator needs to connect again.' );
        }
        return self::line( 'bad', 'The last sync could not read Facebook: ' . $state['error'] );
    }

    $name   = $settings['venue_name'];
    $status = $tokens->getTokenStatus();
    if ( $status === 'expiring' ) {
        return self::line( 'warning', sprintf( 'Connected to %s. The Facebook sign-in expires in %d day(s).', $name, $tokens->getDaysUntilExpiry() ) );
    }
    if ( $status === 'expired' ) {
        return $tokens->hasValidPageToken()
        ? self::line( 'warning', sprintf( 'Connected to %s with the page\'s own key, but the sign-in date has passed. Connect again soon.', $name ) )
        : self::line( 'bad', 'The Facebook sign-in has expired. An administrator needs to connect again.' );
    }
    if ( ! empty( $state['fields_fallback'] ) ) {
        return self::line( 'warning', sprintf( 'Connected to %s. Facebook would not say who hosts each event, so co-hosted events can\'t be told apart.', $name ) );
    }
    return self::line( 'good', sprintf( 'Connected to %s.', $name ) );
    }

    private static function line( $level, $text ) {
    return array(
'level' => $level,
'text'  => $text,
);
    }
}
