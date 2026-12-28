<?php
use NrdFacebookImporter\Inc\Admin\EventList;
use NrdFacebookImporter\Inc\Api\CreatePostApi;
use NrdFacebookImporter\Inc\Api\External\FacebookAPI;
use NrdFacebookImporter\Inc\Sync\Planner;

defined( 'ABSPATH' ) || exit;

$run  = isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'nrdfi_preview' );
$link = wp_nonce_url( admin_url( 'admin.php?page=nrdfi_preview' ), 'nrdfi_preview' );
?>
<h1>Preview changes</h1>
<p>See what a sync would do. Nothing on your website changes here.</p>
<p><a class="button button-primary" href="<?php echo esc_url( $link ); ?>"><?php echo $run ? 'Check again' : 'Check Facebook now'; ?></a></p>

<?php
if ( ! $run ) {
    return;
}
$read = ( new FacebookAPI() )->fetchPageEvents();
if ( isset( $read['error'] ) ) {
    echo '<div class="notice notice-error inline"><p>' . esc_html( 'Facebook could not be read: ' . $read['error'] ) . '</p></div>';
    return;
}
$plan     = ( new CreatePostApi() )->preview( $read );
$rows     = Planner::describe( $plan );
$headings = array(
    'add'    => 'Would be added',
    'change' => 'Would change',
    'show'   => 'Would be shown again',
    'hide'   => 'Would be hidden',
    'remove' => 'Would move to the trash',
    'held'   => 'Would be held for you to decide',
);
?>
<div role="status">
    <p><?php echo esc_html( sprintf( 'Facebook lists %d events. %s', count( $read['events'] ), $rows ? '' : 'Nothing would change.' ) ); ?></p>
    <?php foreach ( $plan['warnings'] as $warning ) : ?>
    <div class="notice notice-warning inline"><p><?php echo esc_html( $warning ); ?></p></div>
    <?php endforeach; ?>
</div>
<?php foreach ( $headings as $what => $heading ) : ?>
    <?php
    $these = array_filter(
        $rows,
        function ( $row ) use ( $what ) {
    return $row['what'] === $what;
    }
        );
    if ( ! $these ) {
    continue;
    }
    ?>
    <h2><?php echo esc_html( $heading . ' (' . count( $these ) . ')' ); ?></h2>
    <ul class="ul-disc">
    <?php foreach ( $these as $row ) : ?>
        <li>
        <strong><?php echo esc_html( $row['title'] ); ?></strong>,
        <?php
        echo esc_html(
            EventList::when(
            array(
'start'  => $row['start'],
'end'    => '',
'offset' => '',
)
            )
            );
?>
        <?php
        if ( $row['detail'] ) :
?>
— <?php echo esc_html( implode( ', ', $row['detail'] ) ); ?><?php endif; ?>
        </li>
    <?php endforeach; ?>
    </ul>
<?php endforeach; ?>
<?php if ( $plan['review'] ) : ?>
    <p><?php echo esc_html( sprintf( '%d possible duplicate pair(s) would be listed under “Needs a look”.', count( $plan['review'] ) ) ); ?></p>
<?php endif; ?>
