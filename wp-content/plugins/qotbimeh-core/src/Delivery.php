<?php
namespace Qotbimeh\Core;

final class Delivery {
	public static function selected(): ?OtpProvider {
		$id = get_option( 'qb_otp_provider', '' );
		if ( ! Schema::ready() || ! $id ) { return null; }
		if ( 'local-harness' === $id ) {
			if ( 'local' !== wp_get_environment_type() || ! defined( 'QB_OTP_TEST_SOCKET' ) || ! QB_OTP_TEST_SOCKET ) { return null; }
			$directory = realpath( dirname( QB_OTP_TEST_SOCKET ) );
			if ( ! $directory || str_starts_with( $directory . '/', trailingslashit( realpath( ABSPATH ) ) )
				|| ( fileperms( $directory ) & 0077 ) || 'socket' !== @filetype( QB_OTP_TEST_SOCKET ) ) {
				return null;
			}
			return new class implements OtpProvider {
				public function id(): string { return 'local-harness'; }
				public function configured(): bool { return 'local' === wp_get_environment_type() && 'socket' === @filetype( QB_OTP_TEST_SOCKET ); }
				public function deliver( string $mobile, string $code ): bool {
					if ( ! $this->configured() ) { return false; }
					$socket = @stream_socket_client( 'udg://' . QB_OTP_TEST_SOCKET, $errno, $error, 1 );
					if ( ! $socket ) { return false; }
					$data = $mobile . ' ' . $code;
					$sent = fwrite( $socket, $data ); fclose( $socket );
					return strlen( $data ) === $sent;
				}
			};
		}
		try {
			foreach ( apply_filters( 'qb_otp_providers', array() ) as $provider ) {
				if ( $provider instanceof OtpProvider && $provider->id() === $id && $provider->configured() ) { return $provider; }
			}
		} catch ( \Throwable $error ) { return null; }
		return null;
	}
	public static function ready(): bool {
		$p = self::selected();
		return null !== $p;
	}
}
