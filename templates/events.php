<?php
use NrdFacebookImporter\Inc\Admin\EventList;
use NrdFacebookImporter\Inc\Admin\Health;
use NrdFacebookImporter\Inc\Admin\Screens;
use NrdFacebookImporter\Inc\Sync\Decisions;

defined( 'ABSPATH' ) || exit;

$records = Screens::records();
$by_fb   = array();
foreach ( $records as $r ) {
    if ( $r['fb_id'] !== '' && ( $r['status'] !== 'trash' || ! isset( $by_fb[ $r['fb_id'] ] ) ) ) {
    $by_fb[ $r['fb_id'] ] = $r;
    }
}

$source             = isset( $_GET['source'] ) ? sanitize_key( $_GET['source'] ) : '';
$status             = isset( $_GET['show'] ) ? sanitize_key( $_GET['show'] ) : 'upcoming';
$month              = isset( $_GET['month'] ) ? sanitize_text_field( wp_unslash( $_GET['month'] ) ) : '';
$month              = preg_match( '/^\d{4}-\d{2}$/', $month ) ? $month : '';
$paged              = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
list($rows, $total) = EventList::filter( $records, $source, $status, $month, $paged );

$state    = (array) get_option( 'nrdfi_sync_state', array() );
$next     = wp_next_scheduled( 'nrd_facebook_import_event' );
$health   = Health::connection();
$held     = array_filter(
    array_map( 'intval', (array) get_option( 'nrdfi_held_removals', array() ) ),
    function ( $id ) use ( $records ) {
    return isset( $records[ $id ] ) && $records[ $id ]['status'] !== 'trash';
}
    );
$pairs    = array_filter(
    (array) get_option( 'nrdfi_review_pairs', array() ),
    function ( $pair ) use ( $by_fb ) {
    return isset( $by_fb[ $pair['a'] ], $by_fb[ $pair['b'] ] );
}
    );
$post_url = admin_url( 'admin-post.php' );

$thumb = function ( array $r ) {
    if ( $r['thumb'] !== '' ) {
    return wp_get_attachment_image(
            (int) $r['thumb'],
        'thumbnail',
        false,
        array(
'class' => 'nrdfi-thumb',
'alt'   => '',
)
        );
    }
    if ( $r['img_url'] !== '' ) {
    return '<img class="nrdfi-thumb" src="' . esc_url( $r['img_url'] ) . '" alt="" loading="lazy">';
    }
    return '<span class="nrdfi-thumb nrdfi-thumb-none dashicons dashicons-format-image" aria-hidden="true"></span>';
};
?>
<h1 class="wp-heading-inline">Events</h1>
<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=nrdfi_add' ) ); ?>">Add event by hand</a>
<hr class="wp-header-end">
<?php Screens::notice(); ?>

<div class="card nrdfi-status">
    <h2 class="screen-reader-text">Sync status</h2>
    <p class="nrdfi-health nrdfi-<?php echo esc_attr( $health['level'] ); ?>">
    <span class="dashicons <?php echo $health['level'] === 'good' ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>" aria-hidden="true"></span>
    <?php echo esc_html( $health['text'] ); ?>
    <?php if ( $health['level'] !== 'good' && current_user_can( 'manage_options' ) ) : ?>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=nrdfi_settings' ) ); ?>">Open settings</a>
    <?php endif; ?>
    </p>
    <p>
    <strong>Last sync:</strong>
    <?php if ( empty( $state['time'] ) ) : ?>
        none yet
    <?php else : ?>
        <?php echo esc_html( human_time_diff( $state['time'] ) . ' ago' ); ?> —
        <?php
        if ( empty( $state['ok'] ) ) {
        echo 'failed; nothing was removed';
        } else {
        echo esc_html( sprintf( '%d added, %d changed, %d moved to the trash', $state['counts']['created'], $state['counts']['updated'], $state['counts']['deleted'] ) );
        if ( ! empty( $state['counts']['errors'] ) ) {
            echo esc_html( sprintf( ', %d problems', $state['counts']['errors'] ) );
        }
        }
        ?>
    <?php endif; ?>
    <br>
    <strong>Next sync:</strong>
    <?php echo $next ? esc_html( $next <= time() ? 'due now' : 'in ' . human_time_diff( $next ) ) : 'not scheduled'; ?>
    </p>
    <?php foreach ( isset( $state['warnings'] ) ? $state['warnings'] : array() as $warning ) : ?>
    <p class="nrdfi-warning"><?php echo esc_html( $warning ); ?></p>
    <?php endforeach; ?>
    <form method="post" action="<?php echo esc_url( $post_url ); ?>">
    <?php Screens::fields( 'nrdfi_sync', 'nrdfi_sync' ); ?>
    <button class="button button-primary">Sync now</button>
    <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=nrdfi_preview' ) ); ?>">Preview changes</a>
    </form>
</div>

<?php if ( $held ) : ?>
    <div class="card nrdfi-held">
    <h2>Facebook no longer lists these (<?php echo count( $held ); ?>)</h2>
    <p>That is more than usual, so they are still on your website until you decide.</p>
    <ul class="ul-disc">
        <?php foreach ( $held as $id ) : ?>
        <li><?php echo esc_html( $records[ $id ]['title'] . ' — ' . EventList::when( $records[ $id ] ) ); ?></li>
        <?php endforeach; ?>
    </ul>
    <form method="post" action="<?php echo esc_url( $post_url ); ?>">
        <?php Screens::fields( 'nrdfi_held', 'nrdfi_held' ); ?>
        <button class="button" name="answer" value="keep">Keep them on the website</button>
        <button class="button" name="answer" value="remove">Move them to the trash</button>
    </form>
    </div>
<?php endif; ?>

<?php if ( $pairs ) : ?>
    <h2>Needs a look (<?php echo count( $pairs ); ?>)</h2>
    <p>These might be one event listed twice. Both are shown until you say.</p>
    <?php foreach ( array_values( $pairs ) as $n => $pair ) : ?>
    <?php
    $two   = array( $by_fb[ $pair['a'] ], $by_fb[ $pair['b'] ] );
    $first = $two[1]['host'] === 'hosted' && $two[0]['host'] !== 'hosted' ? 1 : 0;
    ?>
    <form class="card nrdfi-pair" method="post" action="<?php echo esc_url( $post_url ); ?>">
        <?php Screens::fields( 'nrdfi_pair', 'nrdfi_pair' ); ?>
        <input type="hidden" name="a" value="<?php echo esc_attr( $pair['a'] ); ?>">
        <input type="hidden" name="b" value="<?php echo esc_attr( $pair['b'] ); ?>">
        <fieldset>
        <legend class="screen-reader-text"><?php echo esc_html( 'Possible duplicate ' . ( $n + 1 ) . ': pick the version to show if they are the same event' ); ?></legend>
        <div class="nrdfi-sides">
            <?php foreach ( $two as $i => $r ) : ?>
            <label class="nrdfi-side">
                <?php echo $thumb( $r ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built. ?>
                <strong><?php echo esc_html( $r['title'] ); ?></strong>
                <span><?php echo esc_html( EventList::when( $r ) ); ?></span>
                <span class="nrdfi-badge"><?php echo esc_html( EventList::label( $r ) ); ?></span>
                <span class="nrdfi-excerpt"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $r['content'] ), 20 ) ); ?></span>
                <span><input type="radio" name="show" value="<?php echo esc_attr( $r['fb_id'] ); ?>" <?php checked( $i, $first ); ?>> Show this one</span>
            </label>
            <?php endforeach; ?>
        </div>
        </fieldset>
        <p class="description"><?php echo esc_html( implode( '. ', $pair['reasons'] ) ); ?>.</p>
        <button class="button button-primary" name="answer" value="same">Same event</button>
        <button class="button" name="answer" value="different">Different events</button>
    </form>
    <?php endforeach; ?>
<?php endif; ?>

<h2>Events list</h2>
<form class="nrdfi-filters" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
    <input type="hidden" name="page" value="nrd_facebook_importer">
    <label>Source
    <select name="source">
        <?php
        foreach ( array(
''         => 'All',
'hosted'   => 'Hosted',
'cohosted' => 'Co-hosted',
'manual'   => 'Added by hand',
) as $value => $label ) :
?>
        <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $source, $value ); ?>><?php echo esc_html( $label ); ?></option>
        <?php endforeach; ?>
    </select>
    </label>
    <label>Status
    <select name="show">
        <?php
        foreach ( array(
'upcoming' => 'Upcoming',
'shown'    => 'Shown',
'hidden'   => 'Hidden',
'past'     => 'Past',
'trash'    => 'In the trash',
'all'      => 'Everything',
) as $value => $label ) :
?>
        <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
        <?php endforeach; ?>
    </select>
    </label>
    <label>Month
    <select name="month">
        <option value="">All</option>
        <?php
        $months = array();
        foreach ( $records as $r ) {
        if ( strlen( $r['start'] ) >= 7 ) {
            $months[ substr( $r['start'], 0, 7 ) ] = true;
        }
        }
        krsort( $months );
        foreach ( array_keys( $months ) as $value ) :
        ?>
        <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $month, $value ); ?>><?php echo esc_html( wp_date( 'F Y', strtotime( $value . '-15 UTC' ) ) ); ?></option>
        <?php endforeach; ?>
    </select>
    </label>
    <button class="button">Filter</button>
</form>

<?php if ( ! $rows ) : ?>
    <p>No events match. <?php echo $records ? 'Try another filter.' : 'Press “Sync now”, or add one by hand.'; ?></p>
<?php else : ?>
    <?php /* translators: %d: number of events. */ ?>
    <p><?php echo esc_html( sprintf( _n( '%d event', '%d events', $total ), $total ) ); ?></p>
    <ul class="nrdfi-events">
    <?php foreach ( $rows as $r ) : ?>
        <?php
        $past    = EventList::isPast( $r );
        $kept    = $r['keep_title'] !== '' || $r['keep_content'] !== '' || $r['keep_image'] !== '';
        $name    = '<span class="screen-reader-text"> ' . esc_html( $r['title'] ) . '</span>';
        $buttons = array();
        if ( $r['status'] !== 'trash' && current_user_can( 'edit_post', $r['id'] ) ) {
        if ( $r['status'] === 'publish' ) {
            $buttons['hide'] = 'Hide from website';
        } elseif ( ! $past ) {
            $buttons['show'] = 'Show';
        }
        if ( ! $past ) {
            $buttons[ $r['featured'] !== '' ? 'unfeature' : 'feature' ] = $r['featured'] !== '' ? 'Stop featuring' : 'Feature';
        }
        if ( $kept ) {
            $buttons['facebook_version'] = 'Use Facebook’s version again';
        }
        }
        ?>
        <li class="nrdfi-event<?php echo $r['status'] === 'publish' ? '' : ' nrdfi-off'; ?>">
        <?php echo $thumb( $r ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped where built. ?>
        <div class="nrdfi-event-body">
            <h3><?php echo esc_html( $r['title'] !== '' ? $r['title'] : '(no name)' ); ?></h3>
            <p>
            <?php echo esc_html( EventList::when( $r ) ); ?><br>
            <span class="nrdfi-badge"><?php echo esc_html( EventList::label( $r ) ); ?></span>
            <?php
            if ( $r['featured'] !== '' ) :
?>
<span class="nrdfi-badge">Featured</span><?php endif; ?>
            <?php
            if ( $kept ) :
?>
<span class="nrdfi-badge">Your changes are kept</span><?php endif; ?>
            </p>
            <p class="nrdfi-state"><?php echo esc_html( EventList::status( $r, $by_fb ) ); ?></p>
            <div class="nrdfi-actions">
            <?php foreach ( $buttons as $do => $label ) : ?>
                <form method="post" action="<?php echo esc_url( $post_url ); ?>">
                <?php Screens::fields( 'nrdfi_event', 'nrdfi_event_' . $r['id'] ); ?>
                <input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>">
                <?php // phpcs:ignore WordPress.Security.EscapeOutput -- $name is escaped where built. ?>
                <button class="button" name="do" value="<?php echo esc_attr( $do ); ?>"><?php echo esc_html( $label ) . $name; ?></button>
                </form>
            <?php endforeach; ?>
            <?php if ( $r['status'] !== 'trash' && get_edit_post_link( $r['id'] ) ) : ?>
                <?php // phpcs:ignore WordPress.Security.EscapeOutput -- $name is escaped where built. ?>
                <a class="button" href="<?php echo esc_url( get_edit_post_link( $r['id'], 'raw' ) ); ?>">Edit<?php echo $name; ?></a>
            <?php endif; ?>
            <?php if ( $r['url'] !== '' ) : ?>
                <?php // phpcs:ignore WordPress.Security.EscapeOutput -- $name is escaped where built. ?>
                <a class="button" href="<?php echo esc_url( $r['url'] ); ?>" target="_blank" rel="noopener"><?php echo $r['source'] === 'manual' ? 'Open link' : 'View on Facebook'; ?><?php echo $name; ?><span class="screen-reader-text"> (opens in a new tab)</span></a>
            <?php endif; ?>
            </div>
        </div>
        </li>
    <?php endforeach; ?>
    </ul>
    <?php
    $pages = (int) ceil( $total / EventList::PER_PAGE );
    if ( $pages > 1 ) {
    echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post(
            (string) paginate_links(
        array(
'base'    => add_query_arg( 'paged', '%#%', remove_query_arg( 'nrdfi_notice' ) ),
'format'  => '',
'current' => $paged,
'total'   => $pages,
)
        )
        ) . '</div></div>';
    }
    ?>
<?php endif; ?>

<?php
$answers = array();
foreach ( Decisions::all() as $key => $saved ) {
    list($a, $b) = array_pad( explode( '|', $key ), 2, '' );
    if ( isset( $by_fb[ $a ], $by_fb[ $b ] ) && ! EventList::isPast( $by_fb[ $a ] ) ) {
    $answers[] = array( $a, $b, $saved['answer'] );
    }
}
if ( $answers ) :
    ?>
    <details class="nrdfi-answers">
    <summary>Your answers about duplicates (<?php echo count( $answers ); ?>)</summary>
    <ul>
        <?php foreach ( $answers as list($a, $b, $answer) ) : ?>
        <li>
            <form method="post" action="<?php echo esc_url( $post_url ); ?>">
            <?php Screens::fields( 'nrdfi_pair', 'nrdfi_pair' ); ?>
            <input type="hidden" name="a" value="<?php echo esc_attr( $a ); ?>">
            <input type="hidden" name="b" value="<?php echo esc_attr( $b ); ?>">
            <?php echo esc_html( sprintf( '“%s” and “%s”: %s', $by_fb[ $a ]['title'], $by_fb[ $b ]['title'], $answer === 'same' ? 'same event' : 'different events' ) ); ?>
            <button class="button button-small" name="answer" value="undo">Undo<span class="screen-reader-text"> <?php echo esc_html( $by_fb[ $a ]['title'] . ' and ' . $by_fb[ $b ]['title'] ); ?></span></button>
            </form>
        </li>
        <?php endforeach; ?>
    </ul>
    </details>
<?php endif; ?>
