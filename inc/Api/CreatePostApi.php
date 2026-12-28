<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Api;

use NrdFacebookImporter\Inc\Base\ImportLogger;
use NrdFacebookImporter\Inc\Base\Redactor;
use NrdFacebookImporter\Inc\Sync\Lock;
use NrdFacebookImporter\Inc\Sync\Planner;
use NrdFacebookImporter\Inc\Sync\Repository;

/**
 * Runs a sync: asks the planner what should change, then writes it.
 */
class CreatePostApi {

    /** True while the plugin itself is writing, so its changes are not taken for a person's. */
    public static $writing = false;

    /** Stop fetching pictures after this long; the next sync carries on. */
    const PICTURE_SECONDS = 240;

    private $logger;
    private $counts  = array(
'created' => 0,
'updated' => 0,
'deleted' => 0,
'errors'  => 0,
);
    private $started = 0;

    public function setLogger( ImportLogger $logger ) {
    $this->logger = $logger;
    }

    /**
     * @param array  $api_data A list of events, a read from FacebookAPI, or array('error' => ...).
     * @param string $post_type
     * @return bool False when another sync was already running.
     */
    public function syncPosts( array $api_data, $post_type ) {
    if ( ! Lock::acquire() ) {
        $this->note( 'warning', 'Sync skipped: another one is still running.' );
        return false;
    }

    try {
        if ( function_exists( 'set_time_limit' ) ) {
        set_time_limit( 600 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions -- a long first import.
        }
        $this->counts  = array(
'created' => 0,
'updated' => 0,
'deleted' => 0,
'errors'  => 0,
);
        $this->started = time();
        $read          = $this->normalize( $api_data );

        if ( $this->logger ) {
        $this->logger->syncStart();
        }
        if ( ! empty( $read['error'] ) && $this->logger ) {
        $this->logger->apiError( 'Facebook could not be read: ' . $read['error'] );
        }

        $plan = $this->plan( $read, $post_type );
        $this->apply( $plan, $post_type );

        foreach ( $plan['warnings'] as $warning ) {
        $this->note( 'warning', $warning );
        }
        update_option( 'nrdfi_held_removals', $this->ids( $plan, $plan['held'] ), false );
        $this->saveReview( $plan );
        $this->saveState( $read, $plan );

        if ( $this->logger ) {
        $this->logger->syncComplete( $this->counts['created'], $this->counts['updated'], $this->counts['deleted'], $this->counts['errors'] );
        }
    } finally {
        Lock::release();
    }
    return true;
    }

    /** What a sync would do. Writes nothing. */
    public function preview( array $api_data, $post_type = Repository::POST_TYPE ) {
    return $this->plan( $this->normalize( $api_data ), $post_type );
    }

    /** Apply settings and choices to the events already here, without asking Facebook. */
    public function reconcile( $post_type = Repository::POST_TYPE ) {
    if ( ! Lock::acquire() ) {
        return false;
    }
    try {
        $this->started = time();
        $plan          = $this->plan( null, $post_type );
        $this->apply( $plan, $post_type );
        $this->saveReview( $plan );
    } finally {
        Lock::release();
    }
    return true;
    }

    public static function settings() {
    $schedule = (array) get_option( 'nrd_facebook_importer_schedule', array() );
    $options  = (array) get_option( 'nrd_facebook_importer_options', array() );
    $page_id  = isset( $schedule['selected_page'] ) ? (string) $schedule['selected_page'] : '';

    $name = '';
    foreach ( (array) get_option( 'nrd_facebook_pages', array() ) as $page ) {
        if ( isset( $page['id'] ) && (string) $page['id'] === $page_id ) {
        $name = isset( $page['name'] ) ? $page['name'] : '';
        }
    }

    return array(
        'page_id'          => $page_id,
        'venue_name'       => $name !== '' ? $name : get_bloginfo( 'name' ),
        'show_cohosted'    => ! isset( $options['show_cohosted'] ) || $options['show_cohosted'] !== '0',
        'default_image'    => isset( $schedule['default_event_image'] ) ? (string) $schedule['default_event_image'] : '',
        'default_image_id' => ! empty( $options['default_event_image_id'] ) ? (string) $options['default_event_image_id'] : '',
    );
    }

    private function plan( $read, $post_type ) {
    $repository = new Repository();
    $now        = new \DateTimeImmutable( 'now', wp_timezone() );
    $planner    = new Planner( self::settings(), $now, wp_timezone() );

    return $planner->plan( $repository->all( $post_type ), $read, (array) get_option( 'nrdfi_match_decisions', array() ) );
    }

    private function normalize( array $data ) {
    if ( isset( $data['error'] ) ) {
        return array(
'error'    => Redactor::clean( $data['error'] ),
'code'     => isset( $data['code'] ) ? (int) $data['code'] : 0,
'events'   => array(),
'complete' => false,
);
    }
    if ( isset( $data['events'] ) ) {
        return array_merge(
            array(
'complete'        => true,
'until'           => 0,
'fields_fallback' => false,
),
            $data
            );
    }
    return array(
'events'          => $data,
'complete'        => true,
'until'           => 0,
'fields_fallback' => false,
);
    }

    private function apply( array $plan, $post_type ) {
    self::$writing = true;
    try {
        foreach ( $plan['records'] as $key => $record ) {
        if ( $record['status'] === 'new' ) {
            continue;
        }
        if ( isset( $plan['before'][ $key ] ) ) {
            $this->updatePost( $plan['before'][ $key ], $record );
        } else {
            $this->createPost( $record, $post_type );
        }
        }
    } finally {
        self::$writing = false;
    }
    }

    private function createPost( array $record, $post_type ) {
    $post_id = wp_insert_post(
        wp_slash(
        array(
        'post_title'   => $record['title'],
        'post_content' => $record['content'],
        'post_type'    => $post_type,
        'post_status'  => $record['status'],
        'post_author'  => 1,
    )
        ),
        true
        );

    if ( is_wp_error( $post_id ) ) {
        ++$this->counts['errors'];
        $this->note( 'error', 'Could not add an event: ' . $post_id->get_error_message() );
        return;
    }

    foreach ( Repository::META as $key => $meta_key ) {
        if ( $record[ $key ] !== '' ) {
        update_post_meta( $post_id, $meta_key, wp_slash( $record[ $key ] ) );
        }
    }
    // Page builders may read these even when they are empty.
    update_post_meta( $post_id, 'nrdfi_event_end_time', wp_slash( $record['end'] ) );
    update_post_meta( $post_id, 'nrdfi_event_img_url', wp_slash( $record['img_url'] ) );

    $this->picture( $post_id, $record );
    if ( $record['merged_into'] !== '' ) {
        $this->note( 'merged', sprintf( 'Showing one copy of "%s": %s', $record['title'], $record['merge_reason'] ), array( 'post_id' => $post_id ) );
    }

    ++$this->counts['created'];
    if ( $this->logger ) {
        $this->logger->postCreated( $post_id, $record['title'] );
    }
    }

    private function updatePost( array $before, array $record ) {
    $post_id = $record['id'];
    $changed = array();

    $post = array();
    if ( $record['title'] !== $before['title'] ) {
        $post['post_title'] = $record['title'];
        $changed[]          = 'name';
    }
    if ( $record['content'] !== $before['content'] ) {
        $post['post_content'] = $record['content'];
        $changed[]            = 'description';
    }

    $status   = $record['status'];
    $trashing = $status === 'trash' && $before['status'] !== 'trash';
    // With the trash switched off, "trash" would delete for good.
    if ( $trashing && defined( 'EMPTY_TRASH_DAYS' ) && ! EMPTY_TRASH_DAYS ) {
        $status   = 'draft';
        $trashing = false;
    }
    if ( $before['status'] === 'trash' && $status !== 'trash' ) {
        wp_untrash_post( $post_id );
        $post['post_status'] = $status;
        $changed[]           = 'brought back';
    } elseif ( ! $trashing && $status !== $before['status'] ) {
        $post['post_status'] = $status;
        $changed[]           = $status === 'publish' ? 'shown' : 'hidden';
    }

    foreach ( Repository::META as $key => $meta_key ) {
        if ( $record[ $key ] === $before[ $key ] ) {
        continue;
        }
        if ( $record[ $key ] === '' && ! in_array( $key, array( 'end', 'img_url' ), true ) ) {
        delete_post_meta( $post_id, $meta_key );
        } else {
        update_post_meta( $post_id, $meta_key, wp_slash( $record[ $key ] ) );
        }
        if ( $key === 'start' || $key === 'end' ) {
        $changed[] = 'time';
        }
    }

    if ( $post ) {
        $post['ID'] = $post_id;
        $result     = wp_update_post( wp_slash( $post ), true );
        if ( is_wp_error( $result ) ) {
        ++$this->counts['errors'];
        $this->note( 'error', 'Could not change an event: ' . $result->get_error_message() );
        return;
        }
    }

    if ( $record['merged_into'] !== $before['merged_into'] && $record['merged_into'] !== '' ) {
        $this->note( 'merged', sprintf( 'Showing one copy of "%s": %s', $record['title'], $record['merge_reason'] ), array( 'post_id' => $post_id ) );
    }

    if ( $this->picture( $post_id, $record ) ) {
        $changed[] = 'picture';
    }

    if ( $trashing ) {
        wp_trash_post( $post_id );
        ++$this->counts['deleted'];
        $why = $record['removed'] === 'past' ? 'it is over' : 'Facebook no longer lists it';
        $this->note( 'post_deleted', sprintf( 'Moved to the trash because %s: %s', $why, $record['title'] ), array( 'post_id' => $post_id ) );
        return;
    }

    if ( $changed ) {
        ++$this->counts['updated'];
        $this->note( 'post_updated', sprintf( 'Changed (%s): %s', implode( ', ', array_unique( $changed ) ), $record['title'] ), array( 'post_id' => $post_id ) );
    }
    }

    private function picture( $post_id, array $record ) {
    if ( $record['image'] === 'default' ) {
        set_post_thumbnail( $post_id, (int) self::settings()['default_image_id'] );
        return true;
    }
    if ( $record['image'] !== 'download' || time() - $this->started > self::PICTURE_SECONDS ) {
        return false;
    }
    return $this->downloadAndAttachImage( $record['img_url'], $post_id );
    }

    /**
     * Download an image and make it the featured image. The old one is only
     * removed once the new one is in place.
     */
    private function downloadAndAttachImage( $image_url, $post_id ) {
    if ( ! function_exists( 'download_url' ) ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }
    if ( ! function_exists( 'media_handle_sideload' ) ) {
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }

    // Signed picture addresses are not logged in full.
    $path = (string) wp_parse_url( $image_url, PHP_URL_PATH );

    $tmp_file = download_url( $image_url, 30 );
    if ( is_wp_error( $tmp_file ) ) {
        ++$this->counts['errors'];
        $this->note(
            'error',
            sprintf( 'Could not download the picture for: %s', get_the_title( $post_id ) ),
            array(
'path'    => $path,
'post_id' => $post_id,
)
            );
        return false;
    }

    $filename = basename( $path );
    if ( empty( $filename ) || strpos( $filename, '.' ) === false ) {
        $filename = 'facebook-event-' . $post_id . '.jpg';
    }

    $attachment_id = media_handle_sideload(
        array(
'name'     => sanitize_file_name( $filename ),
'tmp_name' => $tmp_file,
),
        $post_id
        );
    if ( is_wp_error( $attachment_id ) ) {
        wp_delete_file( $tmp_file );
        ++$this->counts['errors'];
        $this->note(
            'error',
            'Could not save the picture: ' . $attachment_id->get_error_message(),
            array(
'path'    => $path,
'post_id' => $post_id,
)
            );
        return false;
    }

    $old = (int) get_post_meta( $post_id, 'nrdfi_event_attachment_id', true );
    set_post_thumbnail( $post_id, $attachment_id );
    update_post_meta( $post_id, 'nrdfi_event_attachment_id', (string) $attachment_id );
    update_post_meta( $post_id, 'nrdfi_event_img_path', wp_slash( $path ) );
    update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( get_the_title( $post_id ) ) );
    if ( $old && $old !== (int) $attachment_id ) {
        wp_delete_attachment( $old, true );
    }

    $this->note(
        'media_downloaded',
        sprintf( 'Downloaded the picture for: %s', get_the_title( $post_id ) ),
        array(
'attachment_id' => $attachment_id,
'post_id'       => $post_id,
)
        );
    return true;
    }

    /** The doubtful pairs, by Facebook ID, for the "Needs a look" list. */
    private function saveReview( array $plan ) {
    $pairs = array();
    foreach ( $plan['review'] as $pair ) {
        $pairs[] = array(
        'a'       => $plan['records'][ $pair['a'] ]['fb_id'],
        'b'       => $plan['records'][ $pair['b'] ]['fb_id'],
        'score'   => $pair['score'],
        'reasons' => $pair['reasons'],
        );
    }
    update_option( 'nrdfi_review_pairs', $pairs, false );
    }

    private function ids( array $plan, array $keys ) {
    return array_values(
        array_map(
        function ( $key ) use ( $plan ) {
        return $plan['records'][ $key ]['id'];
    },
        $keys
        )
        );
    }

    private function saveState( array $read, array $plan ) {
    $previous = (array) get_option( 'nrdfi_sync_state', array() );
    $ok       = empty( $read['error'] );
    $failures = $ok ? 0 : ( isset( $previous['failures'] ) ? (int) $previous['failures'] : 0 ) + 1;

    update_option(
        'nrdfi_sync_state',
        array(
        'time'            => time(),
        'last_ok'         => $ok ? time() : ( isset( $previous['last_ok'] ) ? (int) $previous['last_ok'] : 0 ),
        'ok'              => $ok,
        'error'           => $ok ? '' : $read['error'],
        'code'            => $ok ? 0 : $read['code'],
        'counts'          => $this->counts,
        'warnings'        => $plan['warnings'],
        'fields_fallback' => $ok ? ! empty( $read['fields_fallback'] ) : ! empty( $previous['fields_fallback'] ),
        'failures'        => $failures,
        'alerted'         => $ok ? false : ! empty( $previous['alerted'] ),
    ),
        false
        );

    $this->maybeAlert();
    }

    /** One email when syncs keep failing, if the site asked for it. */
    private function maybeAlert() {
    $options = (array) get_option( 'nrd_facebook_importer_options', array() );
    $state   = (array) get_option( 'nrdfi_sync_state', array() );
    if ( empty( $options['email_sync_alert'] ) || $options['email_sync_alert'] !== '1' || $state['failures'] < 3 || $state['alerted'] ) {
        return;
    }
    wp_mail(
        get_option( 'admin_email' ),
        sprintf( '[%s] Facebook events are not syncing', get_bloginfo( 'name' ) ),
        sprintf(
        "The last %d attempts to read events from Facebook failed.\n\nLatest problem: %s\n\nYour events are still on the site. Check the connection here: %s\n",
        $state['failures'],
        $state['error'],
        admin_url( 'admin.php?page=nrd_facebook_importer' )
        )
    );
    $state['alerted'] = true;
    update_option( 'nrdfi_sync_state', $state, false );
    }

    private function note( $type, $message, $details = null ) {
    if ( $this->logger ) {
        $this->logger->log( $type, $message, $details );
    }
    }
}
