<?php
namespace Qotbimeh\Core;

interface OtpProvider {
	public function id(): string;
	public function configured(): bool;
	/** Return true only on provider acceptance. Never include secrets in errors. */
	public function deliver( string $mobile, string $code ): bool;
}
