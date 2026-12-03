<?php
namespace Qotbimeh\Core;

/** Implement in trusted server code. Amounts are integer IRR. Browser values are never evidence. */
interface PaymentAdapter {
	public function sandbox(): bool;
	public function hosts(): array;
	public function configured(object $connection): bool;
	public function initialize(object $connection,object $transaction,string $callback): array;
	public function verify(object $connection,object $transaction): array;
	public function supportsRefunds(): bool;
	public function refund(object $connection,object $transaction,object $refund): array;
	public function lookupRefund(object $connection,object $transaction,object $refund): array;
}
