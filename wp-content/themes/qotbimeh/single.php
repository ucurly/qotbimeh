<?php namespace Qotbimeh\Theme;
get_header();
while ( have_posts() ) {
	the_post();
	part( 'reading' );
	if ( ! post_password_required() ) {
		the_tags( '<p>', '، ', '</p>' );
		echo '<nav class="article-actions" aria-label="اقدام‌های نوشته"><button class="btn tonal" hidden data-share-article>اشتراک‌گذاری یا کپی پیوند</button><span role="status"></span>';
		foreach([true,false] as $previous){$adj=get_adjacent_post(false,'',$previous);if($adj && $adj->post_status==='publish'&&!$adj->post_password){button(get_permalink($adj),$previous?'نوشته قبلی':'نوشته بعدی','secondary');}}
		button(consultation(),'درخواست مشاوره');echo '</nav>';
		related( 'category', 'post' );
	}
}
get_footer();
