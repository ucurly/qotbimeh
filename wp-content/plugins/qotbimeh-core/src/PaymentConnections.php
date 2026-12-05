<?php
namespace Qotbimeh\Core;

final class PaymentConnections {
	public static function adapters():array {
		$list=apply_filters('qb_payment_adapters',[]);
		if(wp_get_environment_type()==='local' && defined('QB_PAYMENT_FIXTURE') && QB_PAYMENT_FIXTURE===true && class_exists(FixtureGateway::class)){$list['fixture']=new FixtureGateway();}
		return array_filter($list,static fn($a,$id)=>is_string($id)&&preg_match('/^[a-z][a-z0-9_]{0,39}$/D',$id)&&$a instanceof PaymentAdapter,ARRAY_FILTER_USE_BOTH);
	}
	public static function add($adapter,$label,$credential):int{
		Channels::admin();$a=self::adapters()[$adapter]??null;Cases::allowed($a);
		if($credential!==''&&!preg_match('/^QB_PAY_[A-Z0-9_]{1,56}$/D',$credential)){throw new \InvalidArgumentException('نام متغیر محیطی معتبر نیست.');}
		$id=Cases::insert('gateways',['adapter'=>$adapter,'label'=>Cases::text($label,100),'credential'=>$credential,'enabled'=>0,'test_mode'=>(int)$a->sandbox(),'created'=>Cases::now()]);
		Access::audit('gateway_created');return $id;
	}
	public static function get($id,$enabled=false):array{
		$c=Cases::rows('SELECT * FROM %i WHERE id=%d',Cases::table('gateways'),$id)[0]??null;
		$a=$c?(self::adapters()[$c->adapter]??null):null;
		Cases::allowed($a && (!$enabled||$c->enabled) && $a->configured($c) && $a->sandbox()===(bool)$c->test_mode && (!$c->test_mode||wp_get_environment_type()==='local'));
		return [$c,$a];
	}
	public static function toggle($id,$on):void{
		Channels::admin();if($on){self::get($id);}Cases::update('gateways',['enabled'=>(int)$on],['id'=>$id]);Access::audit('gateway_changed');
	}
	public static function returnUrl($ref):string{
		return add_query_arg(['qb_payment_return'=>$ref,'proof'=>hash_hmac('sha256','payment|'.$ref,wp_salt('secure_auth'))],home_url('/'));
	}
	public static function redirect($url,PaymentAdapter $a,$callback):string{
		if($a->sandbox()&&$url===$callback){return $url;}
		$parts=is_string($url)?wp_parse_url($url):false;
		Cases::allowed($parts && ($parts['scheme']??'')==='https' && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['port']) && in_array($parts['host']??'',$a->hosts(),true) && wp_http_validate_url($url));return $url;
	}
	public static function callback():void{
		if(!isset($_GET['qb_payment_return'])){return;}
		nocache_headers();header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex');
		$ref=CasePortal::query('qb_payment_return');$proof=CasePortal::query('proof');
		if((!is_ssl() && wp_get_environment_type()!=='local')||!Schema::ready()||!preg_match('/^[a-f0-9]{32}$/D',$ref)||!hash_equals(hash_hmac('sha256','payment|'.$ref,wp_salt('secure_auth')),$proof)){wp_die('بازگشت نامعتبر است.','',['response'=>403]);}
		try{$b=Ledger::verify($ref);wp_safe_redirect(add_query_arg('ref',$b,Portal::url('finance')),303);exit;}
		catch(\Throwable $e){wp_die('نتیجه پرداخت در حساب کاربری قابل پیگیری است.','',['response'=>409]);}
	}
}
