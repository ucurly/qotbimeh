<?php
/**
 * Explicit local-only content fixtures. Feed to PHP CLI inside the WP container.
 */
if ( PHP_SAPI !== 'cli' ) { exit( 1 ); }
require '/var/www/html/wp-load.php';
if ( ! in_array( wp_get_environment_type(), array( 'development','local' ), true ) || '1' !== getenv( 'QOTBIMEH_SEED' ) || get_option( 'blog_public' ) || ! post_type_exists( 'qb_service' ) || get_stylesheet() !== 'qotbimeh' ) {
	throw new RuntimeException( 'Requires local/development, search indexing discouraged, active components and QOTBIMEH_SEED=1.' );
}
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
function qb_seed_id( $slug, $type ) {
	$ids = get_posts( array( 'post_type' => $type, 'post_status' => 'attachment' === $type ? 'inherit' : array( 'publish', 'draft', 'pending', 'private', 'future' ), 'meta_key' => '_qb_fixture_key', 'meta_value' => $slug, 'fields' => 'ids', 'numberposts' => 1 ) );
	return $ids ? $ids[0] : 0;
}
function qb_seed_post( $slug, $type, $title, $body = '', $args = array(), $meta = array() ) {
	$id = qb_seed_id( $slug, $type );
	if ( $id ) { return $id; }
	$id = wp_insert_post( $args + array( 'post_name' => $slug, 'post_type' => $type, 'post_title' => $title, 'post_content' => $body, 'post_status' => 'publish', 'meta_input' => $meta + array( '_qb_fixture_key' => $slug ) ), true );
	if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
	return $id;
}
function qb_seed_image( $name, $alt ) {
	$id = qb_seed_id( $name, 'attachment' );
	if ( $id ) { return $id; }
	$source = get_template_directory() . '/assets/illustrations/' . $name . '.webp';
	$upload = wp_upload_bits( 'qb-demo-' . $name . '.webp', null, file_get_contents( $source ) );
	if ( $upload['error'] ) { throw new RuntimeException( $upload['error'] ); }
	$id = wp_insert_attachment( array( 'post_title' => $alt, 'post_mime_type' => 'image/webp', 'post_status' => 'inherit', 'meta_input' => array( '_qb_fixture_key' => $name, '_wp_attachment_image_alt' => $alt ) ), $upload['file'], 0, true );
	if ( is_wp_error( $id ) ) { throw new RuntimeException( $id->get_error_message() ); }
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	return $id;
}
function qb_seed_menu( $location, $items ) {
	$locations = get_nav_menu_locations();
	if ( ! empty( $locations[ $location ] ) ) { return; }
	$name = 'قطبیمه · نمونه · ' . $location;
	if ( wp_get_nav_menu_object( $name ) ) { return; }
	$menu = wp_create_nav_menu( $name );
	if ( is_wp_error( $menu ) ) { throw new RuntimeException( $menu->get_error_message() ); }
	foreach ( $items as list( $type, $object, $id, $label, $icon ) ) {
		$result = wp_update_nav_menu_item( $menu, 0, array( 'menu-item-type' => $type, 'menu-item-object' => $object, 'menu-item-object-id' => $id, 'menu-item-title' => $label, 'menu-item-status' => 'publish', 'menu-item-classes' => 'icon-' . $icon ) );
		if ( is_wp_error( $result ) ) { throw new RuntimeException( $result->get_error_message() ); }
	}
	$locations[ $location ] = $menu;
	set_theme_mod( 'nav_menu_locations', $locations );
}
$front=(int)get_option('page_on_front');
$home = $front && get_post_meta($front,'_qb_system_page',true)==='home' ? $front : qb_seed_post( 'qb-demo-home', 'page', 'قطبیمه' );
$journal = qb_seed_post( 'qb-demo-journal', 'page', 'مجله بیمه' );
$contact = qb_seed_post( 'qb-demo-contact', 'page', 'تماس و مشاوره', 'اطلاعات تماس پس از تأیید مجموعه در این بخش منتشر می‌شود.', array(), array( '_wp_page_template' => 'contact.php' ) );
foreach ( array( 'about' => 'درباره قطبیمه', 'history' => 'تاریخچه', 'team' => 'تیم و کارشناسان', 'advantages' => 'مزیت‌ها', 'cooperation' => 'همکاری سازمانی', 'privacy' => 'حریم خصوصی', 'terms' => 'شرایط استفاده' ) as $slug => $title ) {
	qb_seed_post( 'qb-demo-' . $slug, 'page', $title, '', array( 'post_status' => 'draft' ) );
}
$faq = '<!-- wp:details --><details class="wp-block-details"><summary>پیش از مشاوره چه چیزی آماده کنم؟</summary><!-- wp:paragraph --><p>موضوع درخواست و پرسش‌های خود را یادداشت کنید.</p><!-- /wp:paragraph --></details><!-- /wp:details -->';
qb_seed_post( 'qb-demo-questions', 'page', 'پرسش‌های متداول', $faq );
$images = array();
foreach ( array( 'architecture' => 'خانه سنگی در نور عصر', 'car' => 'نمای سه‌ربع خودرو', 'health' => 'گوشی پزشکی', 'property' => 'ماکت خانه', 'liability' => 'ترازو', 'documents' => 'پوشه مدارک', 'support' => 'هدست مشاوره' ) as $name => $alt ) {
	$images[ $name ] = qb_seed_image( $name, $alt );
}
$services = array();
foreach ( array( 'car' => 'بیمه خودرو', 'property' => 'بیمه اموال', 'health' => 'بیمه درمان', 'liability' => 'بیمه مسئولیت' ) as $key => $title ) {
	$services[] = qb_seed_post( 'qb-demo-' . $key, 'qb_service', $title, $faq, array( 'menu_order' => count( $services ), 'post_excerpt' => 'موضوع مشاوره، مدارک لازم و پرسش‌های خود را پیش از انتخاب مرور کنید.' ), array( '_thumbnail_id' => $images[ $key ], '_qb_documents' => 'کارشناس فهرست مدارک متناسب با درخواست را مشخص می‌کند.', '_qb_coverage' => 'شرح پوشش‌ها پس از بررسی شرایط توسط کارشناس ارائه می‌شود.' ) );
}
if ( ! get_option( 'qb_demo_taxonomy_seeded' ) ) {
	foreach ( $services as $id ) { wp_set_object_terms( $id, 'راهنمای بیمه', 'qb_category', true ); }
	add_option( 'qb_demo_taxonomy_seeded', 1 );
}
$articles = array();
foreach ( array( 'documents' => 'آماده‌سازی مدارک برای مشاوره', 'support' => 'نخستین گفت‌وگو با کارشناس' ) as $key => $title ) {
	$articles[] = qb_seed_post( 'qb-demo-' . $key, 'post', $title, '<p>برای یک گفت‌وگوی دقیق، موضوع درخواست و پرسش‌های خود را پیش از جلسه آماده کنید.</p><h2>پیش از جلسه</h2><ul><li>زمان اعتبار بیمه‌نامه را بررسی کنید.</li><li>پرسش‌ها را به ترتیب اهمیت یادداشت کنید.</li></ul>', array( 'post_excerpt' => 'چند نکته برای آمادگی پیش از گفت‌وگو با کارشناس.' ), array( '_thumbnail_id' => $images[ $key ] ) );
}
require_once ABSPATH . 'wp-admin/includes/taxonomy.php';
foreach ( array( 'راهنمای آموزشی','اخبار بیمه','بخشنامه‌ها','اطلاعیه‌ها' ) as $title ) {
	$category = wp_create_category( $title );
	if ( 'راهنمای آموزشی' === $title && ! get_option( 'qb_demo_articles_tagged' ) ) {
		foreach ( $articles as $id ) { wp_set_post_categories( $id, array( $category ) ); }
		add_option( 'qb_demo_articles_tagged', 1 );
	}
}
$campaign = qb_seed_post( 'qb-demo-renewal', 'qb_campaign', 'مرور بیمه‌نامه پیش از تمدید', '<p>در این نمونه می‌توانید مسیر مشاوره پیش از تمدید را بررسی کنید.</p>', array(), array( '_qb_service' => $services[0], '_qb_label' => 'مشاوره تمدید', '_thumbnail_id' => $images['documents'] ) );
$sections = array(
	array( 'hero', 'آرامش، از یک انتخاب آگاهانه.', '<p>مشاوره بیمه برای خانواده و کسب‌وکار</p>', array( '_thumbnail_id' => $images['architecture'], '_qb_button' => 'گفت‌وگو با کارشناس' ) ),
	array( 'trust', 'مسیر خدمات', "مشاوره پیش از انتخاب\nبررسی مدارک\nصدور توسط کارشناس", array() ),
	array( 'services', 'خدمات بیمه', '', array( '_qb_featured' => implode( ',', $services ) ) ),
	array( 'campaigns', 'کمپین‌ها', '', array( '_qb_featured' => $campaign ) ),
	array( 'articles', 'راهنمای بیمه', '', array( '_qb_featured' => implode( ',', $articles ) ) ),
	array( 'content', 'پرسش‌های متداول', $faq, array() ),
);
foreach ( $sections as $i => list( $kind, $title, $body, $meta ) ) {
	qb_seed_post( 'qb-demo-section-' . $kind, 'page', $title, $body, array( 'post_parent' => $home, 'menu_order' => $i ), $meta + array( '_qb_kind' => $kind ) );
}
if ( ! get_option( 'page_on_front' ) && 'posts' === get_option( 'show_on_front' ) ) {
	update_option( 'page_on_front', $home );
	update_option( 'show_on_front', 'page' );
}
if ( ! get_option( 'page_for_posts' ) ) { update_option( 'page_for_posts', $journal ); }
$mods = get_theme_mods() ?: array();
foreach ( array( 'qb_contact' => get_permalink( $contact ), 'qb_footer' => 'نسخه توسعه · محتوای نمایشی' ) as $key => $value ) {
	if ( ! array_key_exists( $key, $mods ) ) { set_theme_mod( $key, $value ); }
}
$nav = array( array( 'post_type_archive', 'qb_service', 0, 'خدمات بیمه', 'services' ), array( 'post_type', 'page', $journal, 'مجله بیمه', 'education' ) );
qb_seed_menu( 'primary', $nav );
qb_seed_menu( 'mobile', array_merge( array( array( 'post_type', 'page', $home, 'خانه', 'home' ) ), $nav ) );
qb_seed_menu( 'footer', array( array( 'post_type', 'page', $contact, 'تماس و مشاوره', 'support' ) ) );
echo "Development fixtures available.\n";
