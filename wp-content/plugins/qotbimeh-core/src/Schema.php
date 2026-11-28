<?php
namespace Qotbimeh\Core;

defined( 'ABSPATH' ) || exit;

final class Schema {
	public const OPTION = 'qotbimeh_schema_version';

	public static function upgrade(): void {
		// Version one has no transactional tables. Atomic insertion preserves newer versions.
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, 1, '', false );
		}
	}
}
