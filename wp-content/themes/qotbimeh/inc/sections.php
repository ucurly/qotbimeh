<?php
namespace Qotbimeh\Theme;
defined( 'ABSPATH' ) || exit;

function section_types() {
	return array( 'content' => 'محتوای آزاد', 'hero' => 'معرفی اصلی', 'trust' => 'شاخص‌های اعتماد', 'services' => 'خدمات', 'campaigns' => 'کمپین‌ها', 'articles' => 'مطالب مجله', 'contact' => 'تماس' );
}
add_action( 'add_meta_boxes_page', static function () {
	add_meta_box( 'qb_home_section', __( 'تنظیمات بخش صفحه اصلی', 'qotbimeh' ), static function ( $post ) {
		wp_nonce_field( 'qb_section', 'qb_section_nonce' );
		echo '<p>' . esc_html__( 'برای نمایش، این برگه را فرزند صفحه اصلی قرار دهید. ترتیب از ویژگی‌های برگه و نمایش از وضعیت انتشار تعیین می‌شود.', 'qotbimeh' ) . '</p>';
		echo '<label>' . esc_html__( 'نوع بخش', 'qotbimeh' ) . ' <select name="qb_kind">';
		foreach ( section_types() as $key => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $key ), selected( meta( 'kind', $post->ID ), $key, false ), esc_html( translate( $label, 'qotbimeh' ) ) );
		}
		echo '</select></label>';
		foreach ( array( 'button' => 'متن دکمه', 'action' => 'نشانی دکمه', 'featured' => 'شناسه‌های مطالب منتخب به ترتیب، جداشده با ویرگول' ) as $key => $label ) {
			printf( '<p><label>%s<input class="widefat" name="qb_%s" value="%s"></label></p>', esc_html( translate( $label, 'qotbimeh' ) ), esc_attr( $key ), esc_attr( meta( $key, $post->ID ) ) );
		}
	}, 'page' );
} );
add_action( 'save_post_page', static function ( $id ) {
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! isset( $_POST['qb_section_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['qb_section_nonce'] ) ), 'qb_section' ) || ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) ) {
		return;
	}
	foreach ( array( 'kind','button','action','featured' ) as $key ) {
		$raw = sanitize_text_field( wp_unslash( $_POST[ 'qb_' . $key ] ?? '' ) );
		$value = match ( $key ) {
			'kind' => array_key_exists( $raw, section_types() ) ? $raw : 'content',
			'action' => esc_url_raw( $raw, array( 'http','https' ) ),
			'featured' => implode( ',', wp_parse_id_list( $raw ) ),
			default => $raw,
		};
		if ( 'kind' === $key && ! wp_get_post_parent_id( $id ) ) {
			delete_post_meta( $id, '_qb_kind' );
		} else {
			update_post_meta( $id, '_qb_' . $key, $value );
		}
	}
} );
