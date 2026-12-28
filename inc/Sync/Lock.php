<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Sync;

/**
 * One sync at a time. The insert either creates the row or does nothing, so two
 * requests can't both get it.
 */
class Lock {

    const NAME  = 'nrdfi_sync_lock';
    const STALE = 1800;

    public static function acquire() {
    global $wpdb;

    for ( $try = 0; $try < 2; $try++ ) {
        $made = $wpdb->query(
            $wpdb->prepare(
        "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
        self::NAME,
        (string) time()
        )
            );
        wp_cache_delete( self::NAME, 'options' );
        wp_cache_delete( 'notoptions', 'options' );
        if ( $made ) {
        return true;
        }
        if ( time() - (int) get_option( self::NAME, 0 ) < self::STALE ) {
        return false;
        }
        delete_option( self::NAME ); // Left behind by a sync that died.
    }
    return false;
    }

    public static function release() {
    delete_option( self::NAME );
    }
}
