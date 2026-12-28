<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Admin;

use NrdFacebookImporter\Inc\Sync\Repository;

/**
 * One menu: Events, Add event, Preview changes, Settings, Activity.
 */
class Screens {

    const MENU = 'nrd_facebook_importer';
    /** Editors and administrators. */
    const EDITOR = 'edit_others_posts';
    const ADMIN  = 'manage_options';

    public function register() {
    // Before WordPress adds the post type's own list, so Events comes first.
    add_action( 'admin_menu', array( $this, 'menu' ), 9 );
    }

    public function menu() {
    $waiting = count( (array) get_option( 'nrdfi_review_pairs', array() ) ) + ( get_option( 'nrdfi_held_removals' ) ? 1 : 0 );
    $bubble  = $waiting ? ' <span class="awaiting-mod"><span aria-hidden="true">' . (int) $waiting . '</span><span class="screen-reader-text">' . (int) $waiting . ' need a look</span></span>' : '';

    add_menu_page( 'Events', 'Facebook Events' . $bubble, self::EDITOR, self::MENU, array( $this, 'events' ), 'dashicons-calendar', 100 );
    add_submenu_page( self::MENU, 'Events', 'Events', self::EDITOR, self::MENU, array( $this, 'events' ) );
    add_submenu_page( self::MENU, 'Add event by hand', 'Add event', self::EDITOR, 'nrdfi_add', array( $this, 'add' ) );
    add_submenu_page( self::MENU, 'Preview changes', 'Preview changes', self::EDITOR, 'nrdfi_preview', array( $this, 'preview' ) );
    add_submenu_page( self::MENU, 'Settings', 'Settings', self::ADMIN, 'nrdfi_settings', array( $this, 'settings' ) );
    add_submenu_page( self::MENU, 'Activity', 'Activity', self::EDITOR, 'nrdfi_activity', array( $this, 'activity' ) );

    // Addresses from 2.0: keep bookmarks working.
    $moved = array(
        'nrd_facebook_importer_schedule_import' => 'nrdfi_settings',
        'nrd_facebook_importer_options'         => 'nrdfi_settings',
        'nrd_facebook_importer_log'             => 'nrdfi_activity',
    );
    foreach ( $moved as $old => $new ) {
        $hook = add_submenu_page( '', 'Moved', 'Moved', self::EDITOR, $old, '__return_null' );
        add_action(
            'load-' . $hook,
            function () use ( $new ) {
        wp_safe_redirect( admin_url( 'admin.php?page=' . $new ) );
        exit;
        }
            );
    }
    }

    public function events() {
    $this->render( 'events', self::EDITOR );
    }

    public function add() {
    $this->render( 'add', self::EDITOR );
    }

    public function preview() {
    $this->render( 'preview', self::EDITOR );
    }

    public function settings() {
    $this->render( 'settings', self::ADMIN );
    }

    public function activity() {
    $this->render( 'activity', self::EDITOR );
    }

    private function render( $template, $capability ) {
    if ( ! current_user_can( $capability ) ) {
        wp_die( 'You are not allowed to see this.', 403 );
    }
    echo '<div class="wrap nrdfi">';
    include NRDFI_PATH . 'templates/' . $template . '.php';
    echo '</div>';
    }

    /** The message left by the last button press. */
    public static function notice() {
    $key      = isset( $_GET['nrdfi_notice'] ) ? sanitize_key( $_GET['nrdfi_notice'] ) : '';
    $messages = array(
        'synced'           => array( 'success', 'Sync finished.' ),
        'sync_failed'      => array( 'error', 'The sync could not read Facebook. Your events are unchanged. Details are under Activity.' ),
        'busy'             => array( 'warning', 'A sync is already running. Try again in a few minutes.' ),
        'hidden'           => array( 'success', 'Hidden from the website.' ),
        'shown'            => array( 'success', 'Shown on the website.' ),
        'featured'         => array( 'success', 'Featured.' ),
        'unfeatured'       => array( 'success', 'No longer featured.' ),
        'facebook_version' => array( 'success', 'Back to Facebook\'s version.' ),
        'decided'          => array( 'success', 'Saved. You won\'t be asked about these two again.' ),
        'undone'           => array( 'success', 'Your answer was removed.' ),
        'held_remove'      => array( 'success', 'Moved to the trash.' ),
        'held_keep'        => array( 'success', 'Kept on the website.' ),
        'added'            => array( 'success', 'Event added.' ),
        'saved'            => array( 'success', 'Settings saved.' ),
        'connected'        => array( 'success', 'Connected to Facebook.' ),
        'pages'            => array( 'success', 'Page list refreshed.' ),
        'pages_failed'     => array( 'error', 'Facebook did not give a page list. The saved list was kept.' ),
        'no_app'           => array( 'error', 'Save the App ID and App Secret first.' ),
        'cleared'          => array( 'success', 'History cleared.' ),
    );
    if ( isset( $messages[ $key ] ) ) {
        printf( '<div class="notice notice-%s is-dismissible" role="status"><p>%s</p></div>', esc_attr( $messages[ $key ][0] ), esc_html( $messages[ $key ][1] ) );
    }
    }

    public static function records() {
    return ( new Repository() )->all();
    }

    /** The hidden fields every form here needs. */
    public static function fields( $action, $nonce ) {
    echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
    wp_nonce_field( $nonce );
    }
}
