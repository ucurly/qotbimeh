<?php
namespace Qotbimeh\Core;

/** Human-facing Solar Hijri dates. Machine interfaces retain canonical Gregorian values. */
final class PersianDate {
	public static function latin( string $value ): string {
		return strtr( $value, array_combine(
			preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩', -1, PREG_SPLIT_NO_EMPTY ),
			str_split( '01234567890123456789' )
		) );
	}

	private static function formatter( string $zone, string $pattern ): \IntlDateFormatter {
		static $formatters = [];
		if ( ! class_exists( 'IntlDateFormatter' ) ) {
			throw new \RuntimeException( 'افزونه intl برای تقویم فارسی لازم است.' );
		}
		if ( preg_match( '/^[+-]\d{2}:\d{2}$/D', $zone ) ) {
			$zone = 'GMT' . $zone;
		}
		$key = $zone . '|' . $pattern;
		if ( ! isset( $formatters[$key] ) ) {
			$formatter = new \IntlDateFormatter(
				'fa_IR@calendar=persian', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE,
				$zone, \IntlDateFormatter::TRADITIONAL, $pattern
			);
			$formatter->setLenient( false );
			$formatters[$key] = $formatter;
		}
		return $formatters[$key];
	}

	public static function date( string $iso ): string {
		// UTC noon keeps date-only values independent of site timezone and DST.
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $iso, new \DateTimeZone( 'UTC' ) );
		if ( ! $date || $date->format( 'Y-m-d' ) !== $iso ) {
			return '';
		}
		return self::formatter( 'UTC', 'yyyy/MM/dd' )->format( $date->setTime( 12, 0 ) );
	}

	public static function stamp( string $utc ): string {
		if ( $utc === '' ) { return '—'; }
		$timestamp = strtotime( $utc . ' UTC' );
		return $timestamp === false ? '—' : self::formatter( wp_timezone()->getName(), 'yyyy/MM/dd · HH:mm' )->format( $timestamp );
	}

	public static function iso( string $input ): string {
		$value = str_replace( '-', '/', self::latin( trim( $input ) ) );
		if ( preg_match( '~^(1[0-9]{3})/(\d{1,2})/(\d{1,2})$~D', $value, $parts ) ) {
			$expected = sprintf( '%04d/%02d/%02d', $parts[1], $parts[2], $parts[3] );
			$formatter = self::formatter( 'UTC', 'yyyy/MM/dd' );
			$time = $formatter->parse( $expected );
			if ( $time !== false && self::latin( $formatter->format( $time ) ) === $expected ) {
				return gmdate( 'Y-m-d', $time );
			}
		}
		throw new \InvalidArgumentException( 'تاریخ شمسی معتبر وارد کنید.' );
	}
}
