<?php namespace Qotbimeh\Theme;
if ( empty( $args['items'] ) ) { return; }
$type = $args['type'] ?? 'mixed';
?>
<section class="site-section">
<?php if ( ! empty( $args['title'] ) ) : ?><h2><?php echo esc_html( $args['title'] ); ?></h2><?php endif; ?>
<div class="<?php echo 'qb_service' === $type ? 'service-grid' : 'entry-grid'; ?>">
<?php foreach ( $args['items'] as $item ) {
	part( 'card', array( 'item' => $item ) );
} ?>
</div></section>
