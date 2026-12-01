<?php
namespace Qotbimeh\Core;

final class Access {
	public const ROLES = array(
		'qb_customer' => array( 'مشتری', array( 'qb_self' ) ),
		'qb_expert' => array( 'کارشناس بیمه', array( 'qb_staff' ) ),
		'qb_manager' => array( 'مدیر بیمه', array( 'qb_staff', 'qb_customers', 'qb_staff_status' ) ),
	);

	public static function customer( $user ): bool {
		if ( ! $user instanceof \WP_User || ! user_can( $user, 'qb_self' ) || ( is_multisite() && is_super_admin( $user->ID ) ) ) { return false; }
		// Check privileged effective grants as well as persistent mixed-role grants.
		foreach ( array( 'manage_options', 'edit_users', 'promote_users', 'edit_posts', 'qb_staff', 'qb_customers', 'qb_staff_status' ) as $cap ) {
			if ( user_can( $user, $cap ) ) { return false; }
		}
		$allowed = array( 'read', 'level_0', 'qb_self', 'qb_customer' );
		return ! array_diff( array_keys( array_filter( $user->allcaps ) ), $allowed );
	}

	public static function suspended( $id ): bool {
		return $id && 'suspended' === get_user_meta( $id, '_qb_status', true );
	}

	public static function can_manage( $user ): bool {
		if ( ! $user || $user->ID === get_current_user_id() || user_can( $user, 'manage_options' ) || ( is_multisite() && is_super_admin( $user->ID ) ) ) { return false; }
		if ( ! self::customer( $user ) && ! user_can( $user, 'qb_staff' ) ) { return false; }
		if ( current_user_can( 'manage_options' ) ) { return current_user_can( 'edit_user', $user->ID ); }
		if ( self::customer( $user ) ) { return current_user_can( 'qb_customers' ); }
		// Only ordinary experts are manageable by an operational manager.
		return current_user_can( 'qb_staff_status' ) && ! array_diff( array_keys( array_filter( $user->allcaps ) ), array( 'read', 'level_0', 'qb_staff', 'qb_expert' ) );
	}

	public static function audit( $event, $target = 0, $outcome = 'ok', $actor = null, $ref = '' ): bool {
		global $wpdb;
		if ( ! Schema::ready() ) { return false; }
		return false !== $wpdb->insert( $wpdb->prefix . 'qb_audit', array( 'event' => $event, 'case_ref'=>$ref, 'actor' => $actor ?? get_current_user_id(), 'target' => $target, 'outcome' => $outcome, 'created' => gmdate( 'Y-m-d H:i:s' ) ) );
	}

	private static function private_identity( $id ): bool {
		return user_can( $id, 'qb_self' ) || user_can( $id, 'qb_staff' );
	}

	public static function boot(): void {
		add_filter( 'authenticate', static function ( $user ) {
			if ( $user instanceof \WP_User && ( self::suspended( $user->ID ) || self::customer( $user ) ) ) {
				return new \WP_Error( 'qb_denied', __( 'ورود به حساب امکان‌پذیر نیست.', 'qotbimeh-core' ) );
			}
			return $user;
		}, PHP_INT_MAX );
		add_filter( 'determine_current_user', static function ( $id ) {
			if ( ! $id || self::suspended( $id ) ) { return 0; }
			$token = wp_get_session_token();
			if ( $token ) {
				$session = \WP_Session_Tokens::get_instance( $id )->get( $token );
				if ( ! empty( $session['qb_mobile'] ) && ! self::customer( get_userdata( $id ) ) ) { return 0; }
			}
			return $id;
		}, PHP_INT_MAX );
		add_filter( 'wp_is_application_passwords_available_for_user', static fn( $ok, $u ) => $ok && ! self::suspended( $u->ID ) && ! self::customer( $u ), 10, 2 );
		add_filter( 'allow_password_reset', static fn( $ok, $id ) => self::customer( get_userdata( $id ) ) || self::suspended( $id ) ? false : $ok, 10, 2 );
		add_action( 'wp_login', static function ( $login, $user ) {
			update_user_meta( $user->ID, '_qb_last_login', gmdate( 'Y-m-d H:i:s' ) );
			self::audit( 'login', $user->ID, 'ok', $user->ID );
		}, 10, 2 );
		add_action( 'set_user_role', static fn( $id ) => self::audit( 'role_changed', $id ) );
		foreach ( array( 'added_user_meta', 'updated_user_meta', 'deleted_user_meta' ) as $hook ) {
			add_action( $hook, static function ( $mid, $id, $key ) {
				global $wpdb;
				if ( $key === $wpdb->prefix . 'capabilities' ) {
					\WP_Session_Tokens::get_instance( $id )->destroy_all();
					self::audit( 'permissions_changed', $id );
				}
			}, 10, 3 );
		}
		add_action( 'profile_update', static function ( $id ) {
			if ( self::private_identity( $id ) && ! current_user_can( 'qb_self' ) ) {
				self::audit( 'admin_profile_updated', $id );
			}
		} );
		add_action( 'user_register', static function ( $id ) {
			if ( user_can( $id, 'qb_staff' ) ) { self::audit( 'staff_created', $id ); }
		} );
		add_action( 'wp_login_failed', static function () {
			if ( MobileAuth::allow( 'native_failure_audit', $_SERVER['REMOTE_ADDR'] ?? '', 1, 300 ) ) {
				self::audit( 'native_failure_window', 0, 'denied', 0 );
			}
		} );
		add_action( 'deleted_user', static function ( $id ) {
			global $wpdb;
			$identity = MobileAuth::identity( $id );
			if ( $identity ) {
				$wpdb->delete( $wpdb->prefix . 'qb_challenge', array( 'mobile' => $identity->mobile ) );
				$wpdb->delete( $wpdb->prefix . 'qb_identity', array( 'user_id' => $id ) );
			}
		} );
		add_filter( 'show_admin_bar', static fn( $show ) => self::customer( wp_get_current_user() ) ? false : $show );
		add_action( 'admin_init', static function () {
			if ( self::customer( wp_get_current_user() ) ) {
				if ( wp_doing_ajax() ) { wp_die( '', '', array( 'response' => 403 ) ); }
				wp_safe_redirect( Portal::url( 'account' ) ); exit;
			}
		} );
		// Public native registration must never inherit an operational default role.
		add_filter( 'option_default_role', static fn( $role ) => isset( self::ROLES[$role] ) ? 'subscriber' : $role );
		add_filter( 'rest_user_query', static function ( $args ) {
			if ( ! current_user_can( 'list_users' ) ) {
				$args['role__not_in'] = array_unique( array_merge( $args['role__not_in'] ?? array(), array_keys( self::ROLES ) ) );
			}
			return $args;
		} );
		add_filter( 'wp_sitemaps_users_query_args', static function ( $args ) {
			$args['role__not_in'] = array_keys( self::ROLES ); return $args;
		} );
		add_action( 'template_redirect', static function () {
			if ( is_author() && self::private_identity( get_queried_object_id() ) ) {
				global $wp_query;
				$wp_query->set_404(); status_header(404); nocache_headers();
				include get_404_template(); exit;
			}
		}, 0 );
		add_filter( 'rest_pre_dispatch', static function ( $result, $server, $request ) {
			if ( ! current_user_can( 'list_users' ) && preg_match( '~^/wp/v2/users/(\d+)/?$~', $request->get_route(), $matches ) && self::private_identity( (int) $matches[1] ) ) {
				return new \WP_Error( 'qb_missing', 'یافت نشد.', array( 'status'=>404 ) );
			}
			if ( preg_match( '~^/wp/v2/users(?:/|$)~', $request->get_route() ) && self::customer( wp_get_current_user() ) ) {
				return new \WP_Error( 'qb_private', 'دسترسی مجاز نیست.', array( 'status' => 403 ) );
			}
			return $result;
		}, 10, 3 );
		add_action( 'qb_security_cleanup', static function () {
			global $wpdb;
			foreach ( array( 'challenge','limit' ) as $table ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE expires < %d', $wpdb->prefix . 'qb_' . $table, time() ) );
			}
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created < %s', $wpdb->prefix . 'qb_audit', gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) );
		} );
		add_action( 'init', static function () {
			if ( ! wp_next_scheduled( 'qb_security_cleanup' ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'qb_security_cleanup' ); }
		} );
	}
}
