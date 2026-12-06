<?php
namespace Qotbimeh\Core;

final class Ledger {
	public static function identifier($value):string {
		if(!is_string($value)&&!is_int($value)||!preg_match('/^[A-Za-z0-9_-]{1,96}$/D',(string)$value)){throw new \UnexpectedValueException('invalid_reference');}return (string)$value;
	}
	private static function transaction($ref,$lock=false):object{
		$t=Cases::rows('SELECT t.*,b.ref order_ref,b.case_id,b.owner,b.state order_state FROM %i t JOIN %i b ON b.id=t.bill WHERE t.ref=%s'.($lock?' FOR UPDATE':''),Cases::table('transactions'),Cases::table('bills'),$ref)[0]??null;
		Cases::allowed($t);return $t;
	}
	private static function event($t,$event,$refund=0):void{
		Bills::event((object)['id'=>$t->bill,'owner'=>$t->owner,'case_id'=>$t->case_id],$event,$t->id,$refund);
	}
	private static function flag($ref,$reason):void{
		Forms::tx(static function()use($ref,$reason){
			$t=self::transaction($ref,true);if($t->settled_bill||$t->review===$reason){return;}
			Cases::update('transactions',['review'=>$reason,'updated'=>Cases::now()],['id'=>$t->id]);self::event($t,'review_'.$reason);
		});
	}
	public static function begin($billRef,$connection,$token):array{
		Cases::allowed(!Cases::staff());$key=Bills::key($token);
		$routing=get_option('qb_payment_routing',[]);
		Cases::allowed(($routing['choose']??true)||(int)$connection===(int)($routing['default']??0));
		[$c,$a]=PaymentConnections::get($connection,true);
		[$fresh,$ref]=Forms::tx(static function()use($billRef,$key,$c){
			$b=Bills::scope($billRef,true);Cases::allowed($b->kind==='order' && $b->state==='open' && $b->expires>Cases::now());
			$link=Products::binding($b->case_id);if($link){Cases::allowed(!empty(Products::version($link->version)['payment']));}
			$prior=Cases::rows('SELECT ref,bill FROM %i WHERE attempt_key=%s OR active_bill=%d LIMIT 1',Cases::table('transactions'),$key,$b->id)[0]??null;
			if($prior){Cases::allowed($prior->bill==$b->id);return [false,$prior->ref];}
			$ref=bin2hex(random_bytes(16));$now=Cases::now();$t=Cases::insert('transactions',['ref'=>$ref,'attempt_key'=>$key,'bill'=>$b->id,'active_bill'=>$b->id,'connection'=>$c->id,'processor'=>$c->adapter,'amount'=>$b->amount,'currency'=>$b->currency,'state'=>'created','review'=>'','test_mode'=>$c->test_mode,'created'=>$now,'updated'=>$now]);
			Bills::event($b,'txn_created',$t);return [true,$ref];
		});
		if(!$fresh){return [$ref,''];}
		$t=self::transaction($ref);$callback=PaymentConnections::returnUrl($ref);
		try{
			$r=$a->initialize($c,$t,$callback);
			if(($r['state']??'')==='rejected'){
				Forms::tx(static function()use($ref){$row=self::transaction($ref,true);Cases::allowed($row->state==='created');Cases::update('transactions',['state'=>'failed','active_bill'=>null,'updated'=>Cases::now()],['id'=>$row->id]);self::event($row,'payment_failed');});
				return [$ref,''];
			}
			$ticket=self::identifier($r['ticket']??null);$url=PaymentConnections::redirect($r['redirect']??null,$a,$callback);
			Forms::tx(static function()use($ref,$ticket){$t=self::transaction($ref,true);Cases::allowed($t->state==='created');Cases::update('transactions',['ticket'=>$ticket,'state'=>'pending','updated'=>Cases::now()],['id'=>$t->id]);self::event($t,'txn_pending');});
			return [$ref,$url];
		}catch(\Throwable $e){self::flag($ref,'init_unknown');return [$ref,''];}
	}
	/** Provider calls are outside locks. Confirmation is applied exactly once under the database lock. */
	public static function verify($ref):string{
		$t=Forms::tx(static function()use($ref){$t=self::transaction($ref,true);
			if(!$t->settled_bill && $t->state==='pending'){Cases::update('transactions',['state'=>'authorized','updated'=>Cases::now()],['id'=>$t->id]);self::event($t,'awaiting_verify');}
			return $t;
		});
		if($t->settled_bill){return $t->order_ref;}
		try{[$c,$a]=PaymentConnections::get($t->connection);$r=$a->verify($c,$t);}
		catch(\Throwable $e){self::flag($ref,'verify_unknown');return $t->order_ref;}
		// During initialization recovery a provider may look up by the unique local attempt reference.
		if(($r['order']??null)!==$t->order_ref || (string)($r['amount']??'')!==(string)$t->amount || ($r['currency']??null)!==$t->currency || !$t->ticket && ($r['attempt']??null)!==$t->ref || $t->ticket && ($r['ticket']??null)!==$t->ticket){self::flag($ref,'unmatched');return $t->order_ref;}
		try{Forms::tx(static function()use($ref,$r){
			$t=self::transaction($ref,true);if($t->settled_bill){return;}
			$state=$r['state']??'unknown';$now=Cases::now();$ticket=self::identifier($r['ticket']??null);
			if($t->ticket && $t->ticket!==$ticket){throw new \UnexpectedValueException('ticket_conflict');}
			if($state==='successful'){
				$confirmation=self::identifier($r['confirmation']??null);
				if($t->order_state!=='open'||(int)$t->active_bill!==(int)$t->bill){Cases::update('transactions',['review'=>'late_success','updated'=>$now],['id'=>$t->id]);if($t->review!=='late_success'){self::event($t,'late_success');}return;}
				Cases::update('transactions',['state'=>'successful','review'=>'','ticket'=>$ticket,'confirmation'=>$confirmation,'active_bill'=>null,'settled_bill'=>$t->bill,'updated'=>$now],['id'=>$t->id]);
				Cases::update('bills',['state'=>'paid'],['id'=>$t->bill]);self::event($t,'payment_success');return;
			}
			if(in_array($t->state,['failed','expired','cancelled'],true)){return;}
			if(in_array($state,['failed','expired','cancelled'],true)){
				Cases::update('transactions',['ticket'=>$ticket,'state'=>$state,'review'=>'','active_bill'=>null,'updated'=>$now],['id'=>$t->id]);self::event($t,'payment_failed');return;
			}
			$reason=$state==='pending'?'pending_provider':'verify_unknown';
			Cases::update('transactions',['ticket'=>$ticket,'review'=>$reason,'updated'=>$now],['id'=>$t->id]);if($t->review!==$reason){self::event($t,'review_'.$reason);}
		});}catch(\Throwable $e){self::flag($ref,'evidence_conflict');}
		return $t->order_ref;
	}
	public static function requestRefund($txnRef,$amount,$reason,$token):string{
		$amount=Bills::number($amount,99999999999999);Cases::allowed($amount>0);
		$key=Bills::key($token);$reason=Cases::text($reason,240);
		return Forms::tx(static function()use($txnRef,$amount,$reason,$key){
			$t=self::transaction($txnRef,true);Bills::scope($t->order_ref,true);Cases::allowed(!Cases::staff()||Cases::manager());
			$old=Cases::rows('SELECT ref,txn,amount FROM %i WHERE request_key=%s',Cases::table('refunds'),$key)[0]??null;
			if($old){Cases::allowed($old->txn==$t->id && $old->amount==$amount);return $old->ref;}
			Cases::allowed($t->settled_bill && $t->state!=='refunded');
			$used=Cases::rows("SELECT COALESCE(SUM(amount),0) n FROM %i WHERE txn=%d AND state NOT IN ('rejected','failed')",Cases::table('refunds'),$t->id)[0]->n;
			Cases::allowed($used+$amount<=$t->amount);
			$ref=bin2hex(random_bytes(16));$rid=Cases::insert('refunds',['ref'=>$ref,'txn'=>$t->id,'request_key'=>$key,'amount'=>$amount,'reason'=>$reason,'state'=>'requested','actor'=>get_current_user_id(),'created'=>Cases::now()]);
			Cases::update('transactions',['state'=>'refund_pending'],['id'=>$t->id]);self::event($t,'refund_requested',$rid);return $ref;
		});
	}
	private static function refundState($t):void{
		$r=Cases::rows("SELECT COALESCE(SUM(IF(state='successful',amount,0)),0) paid,COUNT(IF(state IN ('requested','processing','review'),1,NULL)) pending FROM %i WHERE txn=%d",Cases::table('refunds'),$t->id)[0];
		$state=$r->pending?'refund_pending':($r->paid==$t->amount?'refunded':($r->paid?'partially_refunded':'successful'));
		Cases::update('transactions',['state'=>$state,'updated'=>Cases::now()],['id'=>$t->id]);
	}
	public static function resolveRefund($txnRef,$ref,$action):void{
		Channels::admin();Cases::allowed(in_array($action,['approve','reject','reconcile'],true));
		[$t,$r]=Forms::tx(static function()use($txnRef,$ref,$action){
			$t=self::transaction($txnRef,true);$r=Cases::rows('SELECT * FROM %i WHERE ref=%s AND txn=%d FOR UPDATE',Cases::table('refunds'),$ref,$t->id)[0]??null;Cases::allowed($r);
			if($r->state==='successful'){return [$t,null];}
			Cases::allowed($action==='reconcile'?in_array($r->state,['processing','review'],true):$r->state==='requested');
			if($action!=='reconcile'){Cases::update('refunds',['state'=>$action==='reject'?'rejected':'processing','approver'=>get_current_user_id()],['id'=>$r->id]);self::event($t,'refund_'.$action,$r->id);}
			if($action==='reject'){self::refundState($t);return [$t,null];}return [$t,$r];
		});
		if(!$r){return;}
		$state='review';$receipt=null;
		try{[$c,$a]=PaymentConnections::get($t->connection);
			if(!$a->supportsRefunds()){$state='failed';}
			else{$v=$action==='reconcile'?$a->lookupRefund($c,$t,$r):$a->refund($c,$t,$r);
				if(($v['refund']??null)===$r->ref && ($v['ticket']??null)===$t->ticket && (string)($v['amount']??'')===(string)$r->amount && ($v['currency']??null)===$t->currency){
					if(($v['state']??'')==='successful'){$receipt=self::identifier($v['receipt']??null);$state='successful';}
					elseif(($v['state']??'')==='failed'){$state='failed';}
				}
			}
		}catch(\Throwable $e){$state='review';}
		Forms::tx(static function()use($txnRef,$r,$state,$receipt){
			$t=self::transaction($txnRef,true);$current=Cases::rows('SELECT state FROM %i WHERE id=%d FOR UPDATE',Cases::table('refunds'),$r->id)[0]->state;
			if(!in_array($current,['processing','review'],true)||$current===$state){return;}
			Cases::update('refunds',['state'=>$state,'receipt'=>$receipt],['id'=>$r->id]);self::refundState($t);self::event($t,$state==='successful'?'refund_processed':'refund_'.$state,$r->id);
		});
	}
}
