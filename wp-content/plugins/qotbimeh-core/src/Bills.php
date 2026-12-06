<?php
namespace Qotbimeh\Core;

final class Bills {
	public const EVENTS=['quote_issued'=>'پیشنهاد مالی صادر شد','quote_approved'=>'پیشنهاد مالی پذیرفته شد','quote_rejected'=>'پیشنهاد مالی رد شد','order_created'=>'سفارش ثبت شد','payment_success'=>'پرداخت تأیید شد','payment_failed'=>'پرداخت ناموفق بود','refund_processed'=>'استرداد ثبت شد'];
	public static function scope($ref,$lock=false): object {
		Cases::actor();
		$b=Cases::rows('SELECT b.*,c.ref case_ref FROM %i b JOIN %i c ON c.id=b.case_id WHERE b.ref=%s'.($lock?' FOR UPDATE':''),Cases::table('bills'),Cases::table('cases'),$ref)[0]??null;
		Cases::allowed($b);
		$case=Cases::one($b->case_ref,$lock);
		Cases::allowed((int)$b->owner===(int)$case->customer);
		return $b;
	}
	public static function event($bill,$event,$txn=0,$refund=0): void {
		Cases::insert('finance_events',['bill'=>$bill->id,'actor'=>get_current_user_id(),'event'=>$event,'txn'=>$txn,'refund'=>$refund,'created'=>Cases::now()]);
		if(isset(self::EVENTS[$event])){
			Cases::notice((object)['id'=>$bill->case_id,'customer'=>$bill->owner],$event,$bill->owner);
		}
	}
	public static function key($token): string {
		if(!is_string($token)||!wp_is_uuid($token,4)){throw new \InvalidArgumentException('فرم را دوباره باز کنید.');}
		return hash('sha256',get_current_user_id().'|'.$token);
	}
	public static function number($value,int $max): int {
		$v=PersianDate::latin((string)$value);
		if(!ctype_digit($v)||strlen($v)>14||(int)$v>$max){throw new \InvalidArgumentException('مبلغ یا تعداد معتبر نیست.');}
		return (int)$v;
	}
	private static function details($items,$terms,$expires): array {
		if(!is_array($items)||!count($items)||count($items)>30){throw new \InvalidArgumentException('یک تا سی ردیف وارد کنید.');}
		$lines=[];$total=0;
		foreach($items as $item){
			$label=Cases::text($item['label']??'',200);
			$q=self::number($item['quantity']??'',10000);$price=self::number($item['unit_price']??'',10000000000);
			$discount=self::number($item['discount']??0,$q*$price);
			if(!$q){throw new \InvalidArgumentException('تعداد باید مثبت باشد.');}
			$amount=$q*$price-$discount;$total+=$amount;
			$lines[]=['label'=>$label,'quantity'=>$q,'unit_price'=>$price,'discount'=>$discount,'amount'=>$amount];
		}
		if(!$total||$total>99999999999999){throw new \InvalidArgumentException('جمع سفارش معتبر نیست.');}
		$day=PersianDate::iso($expires);
		$expiry=Workspace::deadline($day.'T23:59');
		if($expiry<=Cases::now()){throw new \InvalidArgumentException('مهلت باید در آینده باشد.');}
		return [$lines,['amount'=>$total,'terms'=>Cases::text($terms,1500,false),'expires'=>$expiry]];
	}
	private static function revision($bill,$version,$fields,$lines): void {
		$id=Cases::insert('bill_revisions',$fields+['bill'=>$bill,'revision'=>$version,'actor'=>get_current_user_id(),'created'=>Cases::now()]);
		foreach($lines as $line){Cases::insert('bill_items',['revision_id'=>$id]+array_intersect_key((array)$line,array_flip(['label','quantity','unit_price','discount','amount'])));}
	}
	public static function issue($caseRef,$kind,$items,$terms,$expires,$token,?array $pricing=null): string {
		Cases::allowed(Cases::manager()&&in_array($kind,['order','quote'],true));
		$key=self::key($token);
		return Forms::tx(static function()use($caseRef,$kind,$items,$terms,$expires,$key,$pricing){
			$c=Cases::one($caseRef,true);Cases::allowed(!in_array($c->status,['cancelled','closed'],true));
			$prior=Cases::rows('SELECT ref,case_id,kind FROM %i WHERE issue_key=%s',Cases::table('bills'),$key)[0]??null;
			if($prior){Cases::allowed($prior->case_id==$c->id && $prior->kind===$kind);return $prior->ref;}
			$pricing=Products::finance($c,$kind,$pricing,$items);$result=null;
			if($pricing!==null){
				Cases::allowed($kind==='quote');
				$result=Tariffs::quoteResult((int)$c->service,(int)$pricing['tariff'],$pricing['facts'],$c);
				$items=[['label'=>$result['title'],'quantity'=>1,'unit_price'=>$result['amount'],'discount'=>0]];
			}
			[$lines,$fields]=self::details($items,$terms,$expires);
			$ref=bin2hex(random_bytes(16));
			$id=Cases::insert('bills',$fields+['ref'=>$ref,'issue_key'=>$key,'kind'=>$kind,'case_id'=>$c->id,'owner'=>$c->customer,'service'=>$c->service,'service_title'=>wp_html_excerpt(get_the_title($c->service),250),'revision'=>1,'currency'=>'IRR','state'=>'open','created'=>Cases::now()]);
			self::revision($id,1,$fields,$lines);if($result!==null){Tariffs::record($result,$id);}
			self::event(self::scope($ref),$kind==='order'?'order_created':'quote_issued');return $ref;
		});
	}
	public static function revise($ref,$expected,$items,$terms,$expires,$reason=''): void {
		Cases::allowed(Cases::manager());[$lines,$fields]=self::details($items,$terms,$expires);
		Forms::tx(static function()use($ref,$expected,$fields,$lines,$reason){
			$b=self::scope($ref,true);Cases::allowed($b->kind==='quote' && $b->state==='open' && $b->revision==$expected && $b->expires>Cases::now());
			$link=Products::binding($b->case_id);
			if($link){$d=Products::version($link->version);Products::quoteEligible(Cases::one($b->case_ref,true),$link,$d);
				Cases::allowed($d['adjust']&&in_array($d['pricing'],['review','negotiated'],true));
				Cases::insert('product_adjustments',['bill'=>$b->id,'revision'=>$expected+1,'original'=>$b->amount,'amount'=>$fields['amount'],'reason'=>Cases::text($reason,500),'actor'=>get_current_user_id(),'created'=>Cases::now()]);
			}
			self::revision($b->id,$expected+1,$fields,$lines);
			Cases::update('bills',$fields+['revision'=>$expected+1],['id'=>$b->id]);self::event($b,'quote_issued');
		});
	}
	public static function items($bill,$revision): array {
		return Cases::rows('SELECT i.* FROM %i i JOIN %i r ON r.id=i.revision_id WHERE r.bill=%d AND r.revision=%d ORDER BY i.id LIMIT 30',Cases::table('bill_items'),Cases::table('bill_revisions'),$bill,$revision);
	}
	public static function decide($ref,$expected,$approve): string {
		return Forms::tx(static function()use($ref,$expected,$approve){
			$b=self::scope($ref,true);Cases::allowed(!Cases::staff() && $b->kind==='quote' && $b->revision==$expected);
			if($approve && $b->state==='approved'){return Cases::rows('SELECT ref FROM %i WHERE quote_id=%d',Cases::table('bills'),$b->id)[0]->ref;}
			Cases::allowed($b->state==='open' && $b->expires>Cases::now() && !in_array(Cases::one($b->case_ref)->status,['closed','cancelled'],true));
			if($approve&&($link=Products::binding($b->case_id))){Products::quoteEligible(Cases::one($b->case_ref,true),$link,Products::version($link->version));}
			Cases::update('bills',['state'=>$approve?'approved':'rejected'],['id'=>$b->id]);self::event($b,$approve?'quote_approved':'quote_rejected');
			if(!$approve){return $ref;}
			$order=bin2hex(random_bytes(16));$fields=['amount'=>$b->amount,'terms'=>$b->terms,'expires'=>$b->expires];
			$id=Cases::insert('bills',$fields+['ref'=>$order,'issue_key'=>hash('sha256','quote|'.$b->id),'quote_id'=>$b->id,'kind'=>'order','case_id'=>$b->case_id,'owner'=>$b->owner,'service'=>$b->service,'service_title'=>$b->service_title,'revision'=>1,'currency'=>$b->currency,'state'=>'open','created'=>Cases::now()]);
			self::revision($id,1,$fields,self::items($b->id,$expected));self::event(self::scope($order),'order_created');return $order;
		});
	}
	public static function cancel($ref): void {
		Forms::tx(static function()use($ref){$b=self::scope($ref,true);Cases::allowed((!Cases::staff()||Cases::manager()) && $b->kind==='order' && $b->state==='open' && !Cases::rows('SELECT id FROM %i WHERE active_bill=%d',Cases::table('transactions'),$b->id));
			Cases::update('bills',['state'=>'cancelled'],['id'=>$b->id]);self::event($b,'order_cancelled');
		});
	}
	public static function listing($page,$caseRef=''): array {
		$id=Cases::actor();$where=Cases::manager()?'1=1':(Cases::staff()?'c.expert=%d':'c.customer=%d');$args=[Cases::table('bills'),Cases::table('cases')];
		if(!Cases::manager()){$args[]=$id;}if($caseRef){$where.=' AND c.ref=%s';$args[]=$caseRef;}$args[]=20*min(10000,max(0,$page-1));
		return Cases::rows("SELECT b.* FROM %i b JOIN %i c ON c.id=b.case_id AND c.customer=b.owner WHERE $where ORDER BY b.id DESC LIMIT 21 OFFSET %d",...$args);
	}
}
