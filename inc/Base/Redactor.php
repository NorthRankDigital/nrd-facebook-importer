<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Base;

/**
 * Takes tokens and secrets out of anything that is logged or shown.
 */
class Redactor {

    public static function clean( $text ) {
    $text = (string) $text;
    foreach ( self::secrets() as $secret ) {
        $text = str_replace( $secret, '***', $text );
    }
    return preg_replace( '/\b(access_token|client_secret|appsecret_proof|fb_exchange_token|input_token|code|state)=[^&\s"\']+/', '$1=***', $text );
    }

    private static function secrets() {
    $app     = get_option( 'nrd_facebook_importer', array() );
    $secrets = array(
        isset( $app['nrdfi_facebook_app_secret'] ) ? $app['nrdfi_facebook_app_secret'] : '',
        get_option( 'nrd_facebook_access_token', '' ),
    );
    foreach ( (array) get_option( 'nrd_facebook_pages', array() ) as $page ) {
        if ( isset( $page['access_token'] ) ) {
        $secrets[] = $page['access_token'];
        }
    }
    return array_filter(
        $secrets,
        function ( $secret ) {
        return is_string( $secret ) && strlen( $secret ) >= 8;
    }
        );
    }
}
