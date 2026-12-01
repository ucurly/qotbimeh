<?php
namespace Qotbimeh\Core;

/** A backend returns opaque immutable keys and readable stream handles. */
interface PrivateStore {
	public function put( string $upload ): string;
	public function open( string $key );
	public function discard( string $key ): void;
}

