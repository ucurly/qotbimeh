<?php
namespace Qotbimeh\Core;

defined( 'ABSPATH' ) || exit;

final class Schema {
	public const OPTION = 'qotbimeh_schema_version';
	public const VERSION = 6;

	public static function ready(): bool {
		return (int) get_option( self::OPTION ) === self::VERSION;
	}

	/** Keep the corporate site available while operational storage is being repaired. */
	public static function ensure(): void {
		if ( self::ready() || get_transient( 'qb_schema_retry' ) ) { return; }
		try {
			self::upgrade();
		} catch ( \RuntimeException $error ) {
			set_transient( 'qb_schema_retry', 1, MINUTE_IN_SECONDS );
		}
	}

	public static function upgrade(): void {
		global $wpdb;
		if ( (int) get_option( self::OPTION ) >= self::VERSION ) {
			return;
		}
		$lock = 'qb_schema_' . md5( DB_NAME . $wpdb->prefix );
		if ( '1' !== $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) {
			return;
		}
		try {
			if ( (int) get_option( self::OPTION ) >= self::VERSION ) { return; }
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			$tables = array(
				'identity' => "mobile varchar(13) NOT NULL,\nuser_id bigint unsigned NOT NULL,\nverified_at datetime NOT NULL,\nPRIMARY KEY  (mobile),\nUNIQUE KEY user_id (user_id)",
				'challenge' => "mobile varchar(13) NOT NULL,\nticket char(64) NOT NULL,\nproof char(64) NOT NULL,\nexpires bigint unsigned NOT NULL,\nattempts tinyint unsigned NOT NULL,\nPRIMARY KEY  (mobile),\nUNIQUE KEY ticket (ticket),\nKEY expires (expires)",
				'limit' => "bucket char(64) NOT NULL,\nhits int unsigned NOT NULL,\nexpires bigint unsigned NOT NULL,\nPRIMARY KEY  (bucket),\nKEY expires (expires)",
				'audit' => "id bigint unsigned NOT NULL AUTO_INCREMENT,\nevent varchar(40) NOT NULL,\ncase_ref char(24) NOT NULL DEFAULT '',\nactor bigint unsigned NOT NULL DEFAULT 0,\ntarget bigint unsigned NOT NULL DEFAULT 0,\noutcome varchar(12) NOT NULL,\ncreated datetime NOT NULL,\nPRIMARY KEY  (id),\nKEY created (created),\nKEY target (target),\nKEY case_ref (case_ref,created)",
			);
			$tables += CaseSchema::tables() + Forms::tables() + Channels::tables();
			foreach ( $tables as $suffix => $columns ) {
				$table = $wpdb->prefix . 'qb_' . $suffix;
				dbDelta( "CREATE TABLE $table (\n$columns\n) ENGINE=InnoDB " . $wpdb->get_charset_collate() . ';' );
				if ( $wpdb->last_error || $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
					throw new \RuntimeException( 'Qotbimeh schema migration incomplete.' );
				}
			}
			CaseSchema::verify();
			$indexes = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $wpdb->prefix . 'qb_identity' ) );
			$unique = array();
			foreach ( $indexes as $index ) {
				if ( ! (int) $index->Non_unique ) { $unique[ $index->Key_name ][] = $index->Column_name; }
			}
			if ( ! in_array( array( 'mobile' ), $unique, true ) || ! in_array( array( 'user_id' ), $unique, true ) ) {
				throw new \RuntimeException( 'Qotbimeh requires unique identity indexes.' );
			}
			// A similarly named role from another installation must never gain privileges.
			foreach ( Access::ROLES as $key => list( $label, $caps ) ) {
				$expected = array_fill_keys( array_merge( array( 'read' ), $caps ), true );
				$role = get_role( $key );
				if ( $role && $role->capabilities != $expected ) {
					throw new \RuntimeException( 'Qotbimeh role name conflicts with an existing role.' );
				}
				if ( ! $role && ! add_role( $key, $label, $expected ) ) {
					throw new \RuntimeException( 'Qotbimeh role migration incomplete.' );
				}
			}
			add_option('qb_notice_cursor',(int)$wpdb->get_var($wpdb->prepare('SELECT MAX(id) FROM %i',Cases::table('notifications'))),'',false);
			update_option( self::OPTION, self::VERSION, false );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}
}
