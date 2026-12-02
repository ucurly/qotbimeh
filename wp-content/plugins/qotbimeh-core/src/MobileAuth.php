<?php
namespace Qotbimeh\Core;

final class MobileAuth {
	public static function digits( string $value ): string {
		return strtr( $value, array_combine( preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY ), str_split( '01234567890123456789' ) ) );
	}
	public static function normalize( string $input ): string {
		if ( strlen( $input ) > 80 ) { return ''; }
		$value = preg_replace( '/[\s()-]+/u', '', self::digits( $input ) );
		return preg_match( '/^(?:\+98|0098|98|0)?(9[0-9]{9})$/D', $value, $m ) ? '+98' . $m[1] : '';
	}
	public static function length(): int { return max( 6, min( 8, (int) get_option( 'qb_otp_length', 6 ) ) ); }
	public static function ttl(): int { return max( 60, min( 300, (int) get_option( 'qb_otp_ttl', 120 ) ) ); }
	private static function digest( $value ): string { return hash_hmac( 'sha256', $value, wp_salt( 'auth' ) ); }

	/** Atomic fixed window beginning at first use. A storage failure denies the operation. */
	public static function allow( $scope, $subject, $limit, $seconds ): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'qb_limit';
		$key = self::digest( $scope . ':' . $subject );
		$now = time();
		$result = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (bucket,hits,expires) VALUES (%s,1,%d) ON DUPLICATE KEY UPDATE hits=IF(expires<=%d,1,LEAST(hits+1,1000000)), expires=IF(expires<=%d,%d,expires)', $table, $key, $now+$seconds, $now, $now, $now+$seconds ) );
		if ( false === $result ) { return false; }
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT hits FROM %i WHERE bucket=%s', $table, $key ) );
		return null !== $count && (int) $count <= $limit;
	}

	public static function request( string $input, string $ip ) {
		global $wpdb;
		$mobile = self::normalize( $input );
		if ( ! $mobile ) { return new \WP_Error( 'mobile' ); }
		$provider = Delivery::selected();
		if ( ! $provider ) { return new \WP_Error( 'unavailable' ); }
		if ( ! self::allow( 'send_ip', $ip, 20, 900 ) || ! self::allow( 'send_mobile', $mobile, 5, 900 ) || ! self::allow( 'resend', $mobile, 1, 60 ) ) { return new \WP_Error( 'limited' ); }
		$token = bin2hex( random_bytes( 32 ) );
		$ticket = self::digest( 'ticket:' . $token );
		$length = self::length();
		$code = str_pad( (string) random_int( 0, 10 ** $length - 1 ), $length, '0', STR_PAD_LEFT );
		$result = $wpdb->replace( $wpdb->prefix . 'qb_challenge', array( 'mobile' => $mobile, 'ticket' => $ticket, 'proof' => self::digest( $ticket . ':' . $code ), 'expires' => time() + self::ttl(), 'attempts' => 5 ) );
		if ( false === $result ) { return new \WP_Error( 'unavailable' ); }
		try { $sent = $provider->deliver( $mobile, $code ); } catch ( \Throwable $e ) { $sent = false; }
		if ( ! $sent ) {
			$wpdb->delete( $wpdb->prefix . 'qb_challenge', array( 'ticket' => $ticket ) );
			return new \WP_Error( 'unavailable' );
		}
		return $token;
	}

	public static function verify( string $token, string $code, string $ip ) {
		global $wpdb;
		$failed = new \WP_Error( 'invalid' );
		if ( ! Delivery::ready() ) { return new \WP_Error( 'unavailable' ); }
		if ( ! self::allow( 'verify_ip', $ip, 40, 900 ) || ! preg_match( '/^[a-f0-9]{64}$/D', $token ) ) { return $failed; }
		$table = $wpdb->prefix . 'qb_challenge';
		$ticket = self::digest( 'ticket:' . $token );
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT mobile,proof FROM %i WHERE ticket=%s', $table, $ticket ) );
		$proof = strlen( $code ) <= 24 ? self::digest( $ticket . ':' . self::digits( $code ) ) : '';
		if ( ! $row || ! hash_equals( $row->proof, $proof ) ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET attempts=attempts-1 WHERE ticket=%s AND attempts>0 AND expires>%d', $table, $ticket, time() ) );
			if ( self::allow( 'failed_audit', $ip, 1, 300 ) ) { Access::audit( 'otp_failure_window', 0, 'denied' ); }
			return $failed;
		}
		// Compare and consume together. Exactly one verifier can affect one row.
		if ( 1 !== $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE ticket=%s AND proof=%s AND attempts>0 AND expires>%d', $table, $ticket, $proof, time() ) ) ) { return $failed; }
		return self::identify( $row->mobile );
	}

	private static function identify( string $mobile ) {
		global $wpdb;
		$table = $wpdb->prefix . 'qb_identity';
		$error = new \WP_Error( 'invalid' );
		$lock = substr( self::digest( $table . $mobile ), 0, 64 );
		if ( '1' !== $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,5)', $lock ) ) ) { return $error; }
		try {
			$id = $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM %i WHERE mobile=%s', $table, $mobile ) );
			if ( ! $id ) {
				if ( $wpdb->last_error || ! get_role( 'qb_customer' ) ) { return $error; }
				if ( false === $wpdb->query( 'START TRANSACTION' ) ) { return $error; }
				$id = wp_insert_user( array( 'user_login' => 'qb_' . bin2hex( random_bytes(12) ), 'user_pass' => wp_generate_password(64), 'display_name' => 'مشتری', 'role' => 'qb_customer' ) );
				if ( is_wp_error( $id ) || ! $wpdb->insert( $table, array( 'mobile' => $mobile, 'user_id' => $id, 'verified_at' => gmdate( 'Y-m-d H:i:s' ) ) ) ) {
					$wpdb->query( 'ROLLBACK' );
					if ( is_int( $id ) ) { clean_user_cache( $id ); }
					return $error;
				}
				if ( false === $wpdb->query( 'COMMIT' ) ) {
					$wpdb->query( 'ROLLBACK' ); clean_user_cache( $id ); return $error;
				}
				Access::audit( 'registration', $id );
				do_action('qb_registration_complete',$id);
			}
			$user = get_userdata( $id );
			return Access::customer( $user ) && ! Access::suspended( $id ) ? $user : $error;
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	public static function pending_mobile( string $token ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT mobile FROM %i WHERE ticket=%s', $wpdb->prefix . 'qb_challenge', self::digest( 'ticket:' . $token ) ) );
	}

	public static function cooldown(): int {
		global $wpdb;
		$token = $_COOKIE['qb_ticket'] ?? '';
		if ( ! is_string( $token ) ) { return 0; }
		$mobile = self::pending_mobile( $token );
		$end = $wpdb->get_var( $wpdb->prepare( 'SELECT expires FROM %i WHERE bucket=%s', $wpdb->prefix . 'qb_limit', self::digest( 'resend:' . $mobile ) ) );
		return max( 0, (int) $end - time() );
	}

	public static function identity( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT mobile, verified_at FROM %i WHERE user_id=%d', $wpdb->prefix . 'qb_identity', $id ) );
	}
}
