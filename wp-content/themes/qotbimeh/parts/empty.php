<?php namespace Qotbimeh\Theme; ?>
<section class="empty-state"><h2><?php echo esc_html( $args['title'] ?? __( 'محتوایی برای نمایش وجود ندارد.', 'qotbimeh' ) ); ?></h2>
<?php button( home_url( '/' ), __( 'بازگشت به خانه', 'qotbimeh' ), 'secondary' ); ?></section>
