<?php
namespace Qotbimeh\Core;

final class FixtureGateway implements PaymentAdapter {
	public function sandbox():bool{return true;}
	public function hosts():array{return [];}
	public function configured(object $connection):bool{return wp_get_environment_type()==='local' && defined('QB_PAYMENT_FIXTURE') && QB_PAYMENT_FIXTURE===true;}
	public function supportsRefunds():bool{return true;}
	public function initialize(object $connection,object $transaction,string $callback):array{
		return ['ticket'=>'test-'.$transaction->ref,'redirect'=>$callback];
	}
	public function verify(object $connection,object $transaction):array{
		return ['state'=>'successful','attempt'=>$transaction->ref,'order'=>$transaction->order_ref,'amount'=>(string)$transaction->amount,'currency'=>$transaction->currency,'ticket'=>'test-'.$transaction->ref,'confirmation'=>'receipt-'.$transaction->ref];
	}
	public function refund(object $connection,object $transaction,object $refund):array{return $this->lookupRefund($connection,$transaction,$refund);}
	public function lookupRefund(object $connection,object $transaction,object $refund):array{
		return ['state'=>'successful','ticket'=>$transaction->ticket,'refund'=>$refund->ref,'amount'=>(string)$refund->amount,'currency'=>$transaction->currency,'receipt'=>'refund-'.$refund->ref];
	}
}
