<?php
namespace Qotbimeh\Core;

defined( 'ABSPATH' ) || exit;

final class PublicContent {
	public static function boot(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'admin_enqueue_scripts', static function () {
			$screen = get_current_screen();
			if ( 'post' === $screen->base && 'qb_service' === $screen->post_type ) {
				wp_enqueue_media();
				wp_enqueue_script( 'qb-art-picker', plugins_url( 'assets/art-picker.js', dirname( __DIR__ ) . '/qotbimeh-core.php' ), array( 'media-editor' ), '0.3.0', true );
			}
		} );
		add_action( 'add_meta_boxes', array( self::class, 'boxes' ) );
		add_action( 'save_post', array( self::class, 'save' ) );
		add_action( 'pre_get_posts', static function ( $query ) {
			if ( is_admin() || ! $query->is_main_query() ) {
				return;
			}
			if ( $query->is_search() ) {
				$query->set( 'post_type', array( 'post', 'page', 'qb_service', 'qb_campaign' ) );
				$query->set( 'post_status', 'publish' );
				$query->set( 'has_password', false );
			}
			if ( $query->is_post_type_archive( 'qb_service' ) || $query->is_tax( 'qb_category' ) ) {
				$query->set( 'orderby', array( 'menu_order' => 'ASC', 'title' => 'ASC' ) );
			}
		} );
	}

	public static function register(): void {
		foreach ( array( 'qb_service' => array( __( 'خدمات بیمه', 'qotbimeh-core' ), 'services' ), 'qb_campaign' => array( __( 'کمپین‌ها', 'qotbimeh-core' ), 'campaigns' ) ) as $type => $config ) {
			register_post_type( $type, array(
				'label' => $config[0], 'public' => true, 'show_in_rest' => true,
				'has_archive' => true, 'rewrite' => array( 'slug' => $config[1], 'with_front' => false ),
				'supports' => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'page-attributes' ),
			) );
		}
		register_taxonomy( 'qb_category', 'qb_service', array( 'label' => __( 'دسته‌های خدمات', 'qotbimeh-core' ), 'hierarchical' => true, 'public' => true, 'show_in_rest' => true, 'rewrite' => array( 'slug' => 'service-category' ) ) );
	}

	private static function fields( $type ): array {
		if ( 'qb_campaign' === $type ) {
			return array( 'start' => array( 'date', 'تاریخ آغاز' ), 'end' => array( 'date', 'تاریخ پایان' ), 'label' => array( 'text', 'برچسب پیشنهاد' ), 'terms' => array( 'textarea', 'شرایط' ), 'service' => array( 'service', 'خدمت مرتبط' ), 'action' => array( 'url', 'نشانی اقدام' ), 'button' => array( 'text', 'عنوان دکمه' ) );
		}
		return array( 'coverage' => array( 'textarea', 'پوشش‌ها' ), 'benefits' => array( 'textarea', 'مزایا' ), 'exclusions' => array( 'textarea', 'استثناها' ), 'documents' => array( 'textarea', 'مدارک لازم' ), 'art' => array( 'image', 'شناسه تصویر اختصاصی در کتابخانه رسانه' ), 'action' => array( 'url', 'نشانی مشاوره' ), 'button' => array( 'text', 'عنوان دکمه' ) );
	}

	public static function boxes(): void {
		foreach ( array( 'qb_service', 'qb_campaign' ) as $type ) {
			add_meta_box( 'qb_details', __( 'جزئیات انتشار', 'qotbimeh-core' ), array( self::class, 'render' ), $type );
		}
	}

	public static function render( $post ): void {
		wp_nonce_field( 'qb_details', 'qb_details_nonce' );
		foreach ( self::fields( $post->post_type ) as $key => list( $kind, $label ) ) {
			$value = get_post_meta( $post->ID, '_qb_' . $key, true );
			printf( '<p><label>%s<br>', esc_html( translate( $label, 'qotbimeh-core' ) ) );
			$name = 'qb_details[' . $key . ']';
			if ( 'textarea' === $kind ) {
				printf( '<textarea class="widefat" name="%s">%s</textarea>', esc_attr( $name ), esc_textarea( $value ) );
			} elseif ( 'date' === $kind ) {
				printf('<input class="widefat" data-jalali dir="ltr" name="qb_details[fa_%s]" value="%s" placeholder="۱۴۰۵/۰۱/۰۱">',esc_attr($key),esc_attr(PersianDate::date($value)));
				if(is_file(get_theme_file_path('assets/request.js'))){wp_enqueue_script('qb-calendar',get_theme_file_uri('assets/request.js'),[],'0.5.0',true);}
			} elseif ( 'service' === $kind ) {
				echo '<select name="' . esc_attr( $name ) . '"><option value="">—</option>';
				foreach ( get_posts( array( 'post_type' => 'qb_service', 'numberposts' => -1 ) ) as $service ) {
					printf( '<option value="%d" %s>%s</option>', $service->ID, selected( $value, $service->ID, false ), esc_html( $service->post_title ) );
				}
				echo '</select>';
			} else {
				printf( '<input class="widefat" type="%s" name="%s" value="%s">', esc_attr( 'image' === $kind ? 'number' : $kind ), esc_attr( $name ), esc_attr( $value ) );
			}
			echo '</label>';
			if ( 'image' === $kind ) {
				echo '<button class="button qb-art-picker" type="button">' . esc_html__( 'انتخاب از کتابخانه رسانه', 'qotbimeh-core' ) . '</button>';
			}
			echo '</p>';
		}
	}

	public static function save( $id ): void {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! isset( $_POST['qb_details_nonce'], $_POST['qb_details'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['qb_details_nonce'] ) ), 'qb_details' ) || ! current_user_can( 'edit_post', $id ) || wp_is_post_revision( $id ) || ! in_array( get_post_type( $id ), array( 'qb_service', 'qb_campaign' ), true ) ) {
			return;
		}
		$data = wp_unslash( $_POST['qb_details'] );
		foreach ( self::fields( get_post_type( $id ) ) as $key => list( $kind ) ) {
			$raw = $data[ $key ] ?? '';
			if ($kind==='date' && isset($data['fa_'.$key])) {
				try {$raw=$data['fa_'.$key]===''?'':PersianDate::iso((string)$data['fa_'.$key]);}
				catch(\InvalidArgumentException $invalid){wp_die(esc_html($invalid->getMessage()),'',['response'=>400,'back_link'=>true]);}
			}
			if ( ! is_string( $raw ) ) {
				continue;
			}
			$value = match ( $kind ) {
				'date' => wp_checkdate( (int) substr( $raw, 5, 2 ), (int) substr( $raw, 8, 2 ), (int) substr( $raw, 0, 4 ), $raw ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $raw ) ? $raw : '',
				'image' => wp_attachment_is_image( absint( $raw ) ) ? absint( $raw ) : '',
				'service' => 'qb_service' === get_post_type( absint( $raw ) ) ? absint( $raw ) : '',
				'url' => esc_url_raw( $raw, array( 'https', 'http' ) ),
				'textarea' => sanitize_textarea_field( $raw ),
				default => sanitize_text_field( $raw ),
			};
			update_post_meta( $id, '_qb_' . $key, $value );
		}
	}

	/** Inclusive date bounds for public listings, including open-ended campaigns. */
	public static function active_campaign_filter(): array {
		$today = current_time( 'Y-m-d' );
		$filter = array();
		foreach ( array( '_qb_start' => '<=', '_qb_end' => '>=' ) as $field => $operator ) {
			$filter[] = array(
				'relation' => 'OR',
				array( 'key' => $field, 'compare' => 'NOT EXISTS' ),
				array( 'key' => $field, 'value' => '' ),
				array( 'key' => $field, 'value' => $today, 'compare' => $operator ),
			);
		}
		return $filter;
	}

	public static function campaign_status( $id ): string {
		$today = current_time( 'Y-m-d' );
		$end = get_post_meta( $id, '_qb_end', true );
		$start = get_post_meta( $id, '_qb_start', true );
		if ( $end && $end < $today ) {
			return 'ended';
		}
		return $start && $start > $today ? 'upcoming' : 'active';
	}
}
