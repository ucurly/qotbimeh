<?php
namespace Qotbimeh\Core;

final class FinancePortal {
	public const REVIEWS=['unmatched'=>'مبلغ، واحد پول یا شناسه سند مطابقت ندارد.','late_success'=>'پرداخت پس از بسته‌شدن تلاش قبلی گزارش شده است.','init_unknown'=>'نتیجه شروع پرداخت نامشخص است.','verify_unknown'=>'پاسخ قطعی استعلام دریافت نشد.','pending_provider'=>'در انتظار پاسخ نهایی درگاه','stale_attempt'=>'تراکنش در انتظار استعلام مجدد است.','evidence_conflict'=>'شناسه یا شواهد دریافتی با دفتر مالی سازگار نیست.'];
	public const STATES=['open'=>'قابل اقدام','approved'=>'پذیرفته‌شده','rejected'=>'ردشده','paid'=>'پرداخت‌شده','created'=>'ایجادشده','pending'=>'در انتظار پرداخت','authorized'=>'در انتظار تأیید','successful'=>'موفق','failed'=>'ناموفق','expired'=>'منقضی','cancelled'=>'لغوشده','refund_pending'=>'درخواست استرداد','partially_refunded'=>'استرداد بخشی','refunded'=>'مستردشده','requested'=>'درخواست‌شده','processing'=>'در حال پردازش','review'=>'نیازمند تطبیق'];
	public static function url($args=[]):string{return add_query_arg($args,Portal::url('finance'));}
	public static function boot():void{
		add_action('template_redirect',[PaymentConnections::class,'callback'],-1);
		add_action('qb_message_tick',[self::class,'maintenance']);
		add_action('admin_menu',static function(){add_submenu_page('qb-operations','امور مالی','امور مالی','manage_options','qb-finance',static function(){echo '<div class="wrap"><h1>امور مالی</h1><a class="button button-primary" href="'.esc_url(FinancePortal::url()).'">ورود به مدیریت مالی</a></div>';});});
	}
	public static function maintenance():void{
		if(!Schema::ready()){return;}
		foreach(Cases::rows("SELECT b.id FROM %i b WHERE b.state='open' AND b.expires<=UTC_TIMESTAMP() AND NOT EXISTS (SELECT 1 FROM %i t WHERE t.active_bill=b.id) ORDER BY b.expires LIMIT 50",Cases::table('bills'),Cases::table('transactions')) as $candidate){
			Forms::tx(static function()use($candidate){
				$b=Cases::rows('SELECT * FROM %i WHERE id=%d FOR UPDATE',Cases::table('bills'),$candidate->id)[0];
				if($b->state==='open' && $b->expires<=Cases::now() && !Cases::rows('SELECT id FROM %i WHERE active_bill=%d',Cases::table('transactions'),$b->id)){
					Cases::update('bills',['state'=>'expired'],['id'=>$b->id]);Bills::event($b,'expired');
				}
			});
		}
		global $wpdb;
		$wpdb->query($wpdb->prepare("UPDATE %i SET review='stale_attempt' WHERE active_bill IS NOT NULL AND review='' AND updated<UTC_TIMESTAMP()-INTERVAL 30 MINUTE LIMIT 50",Cases::table('transactions')));
	}
	private static function lines():array{
		$lines=wp_unslash($_POST['lines']??[]);if(!is_array($lines)||count($lines)>30){throw new \InvalidArgumentException('ردیف‌ها معتبر نیستند.');}
		return array_values(array_filter($lines,static fn($l)=>is_array($l)&&($l['label']??'')!==''));
	}
	private static function post():string{
		$read=[Portal::class,'input'];$ref=$read('ref');$op=$read('op');
		Cases::allowed(wp_verify_nonce($read('_wpnonce'),Portal::nonce_action().'|'.$op.'|'.$ref));
		switch($op){
			case 'tariff_quote':
				$facts=wp_unslash($_POST['facts']??[]);Cases::allowed(is_array($facts));
				return self::url(['ref'=>Bills::issue($read('case'),'quote',[],$read('terms'),$read('expires'),$read('token'),['tariff'=>absint($read('tariff')),'facts'=>$facts])]);
			case 'issue':return self::url(['ref'=>Bills::issue($read('case'),$read('kind'),self::lines(),$read('terms'),$read('expires'),$read('token'))]);
			case 'revise':Bills::revise($ref,absint($read('version')),self::lines(),$read('terms'),$read('expires'),$read('reason'));break;
			case 'approve_quote':case 'reject_quote':return self::url(['ref'=>Bills::decide($ref,absint($read('version')),$op==='approve_quote')]);
			case 'cancel':Bills::cancel($ref);break;
			case 'pay':
				[, $redirect]=Ledger::begin($ref,absint($read('connection')),$read('token'));
				if($redirect){wp_redirect($redirect,303);exit;}break;
			case 'verify':Channels::admin();$ref=Ledger::verify($read('txn'));break;
			case 'refund':Ledger::requestRefund($read('txn'),$read('amount'),$read('reason'),$read('token'));break;
			case 'approve':case 'reject':case 'reconcile':Ledger::resolveRefund($read('txn'),$read('refund'),$op);break;
			case 'gateway_route':PaymentConnections::routing(absint($read('connection')),absint($read('priority')),$read('primary')==='1',$read('choice')==='1');break;
			case 'add_gateway':PaymentConnections::add($read('adapter'),$read('label'),$read('credential'));break;
			case 'toggle':PaymentConnections::toggle(absint($read('connection')),$read('enabled')==='1');break;
			default:Cases::allowed(false);
		}
		return self::url($ref?['ref'=>$ref]:[]);
	}
	public static function dispatch():void{
		try{
			Cases::actor();$notice='';
			if($_SERVER['REQUEST_METHOD']==='POST'){
				try{$url=self::post();wp_safe_redirect($url,303);exit;}
				catch(\InvalidArgumentException $e){$notice=$e->getMessage();}
			}
			$ref=CasePortal::query('ref');$b=$ref?Bills::scope($ref):null;
			$caseRef=CasePortal::query('case');if($caseRef){Cases::one($caseRef);}
			$page=max(1,min(10000,absint($_GET['pg']??1)));$rows=$b?[]:Bills::listing($page,$caseRef);
			$version=$b?max(1,absint($_GET['revision']??$b->revision)):0;
			if($b){
				$snapshot=Cases::rows('SELECT * FROM %i WHERE bill=%d AND revision=%d',Cases::table('bill_revisions'),$b->id,$version)[0]??null;Cases::allowed($snapshot);
				$items=Bills::items($b->id,$version);
				$txns=Cases::rows('SELECT * FROM %i WHERE bill=%d ORDER BY id DESC LIMIT 21 OFFSET %d',Cases::table('transactions'),$b->id,20*($page-1));
			}

			$manager=Cases::manager();$staff=Cases::staff();$admin=current_user_can('manage_options');$expert=$staff&&!$manager;
			$activeTariffs=[];
			if(!$b && $manager && $caseRef){
				$case=Cases::one($caseRef);$today=current_datetime()->format('Y-m-d');
				$activeTariffs=Cases::rows("SELECT id,title,scope,version,CASE WHEN JSON_TYPE(rules)='OBJECT' THEN JSON_OBJECT('engine',2,'inputs',JSON_EXTRACT(rules,'$.inputs')) ELSE rules END AS rules FROM %i WHERE service=%d AND state='active' AND starts<=%s AND ends>=%s ORDER BY scope LIMIT 100",Cases::table('tariffs'),$case->service,$today,$today);
				$productLink=Products::binding($case->id);
				if($productLink){
					$productConfig=Products::version($productLink->version);$activeTariffs=[];
					if($productConfig['pricing']==='tariff'){try{$activeTariffs=[Products::tariff($productConfig,$productLink->plan)];}catch(\InvalidArgumentException $e){$notice=$e->getMessage();}}
				}
			}
			if(!$b && $manager){
				$totals=Cases::rows("SELECT test_mode,currency,COUNT(*) n,SUM(amount) gross FROM %i WHERE settled_bill IS NOT NULL GROUP BY test_mode,currency",Cases::table('transactions'));
				$refundTotals=Cases::rows("SELECT t.test_mode,t.currency,SUM(r.amount) returned FROM %i r JOIN %i t ON t.id=r.txn WHERE r.state='successful' GROUP BY t.test_mode,t.currency",Cases::table('refunds'),Cases::table('transactions'));
			}
			if(!$b && $admin){
				$pending=Cases::rows("SELECT b.ref,t.review,t.ref txn_ref FROM %i t JOIN %i b ON b.id=t.bill WHERE t.review<>'' ORDER BY t.id DESC LIMIT 20",Cases::table('transactions'),Cases::table('bills'));
				$gates=Cases::rows('SELECT * FROM %i ORDER BY id DESC LIMIT 100',Cases::table('gateways'));
				$reviewRefunds=Cases::rows("SELECT b.ref,r.ref refund_ref FROM %i r JOIN %i t ON t.id=r.txn JOIN %i b ON b.id=t.bill WHERE r.state IN ('processing','review') ORDER BY r.id DESC LIMIT 20",Cases::table('refunds'),Cases::table('transactions'),Cases::table('bills'));
			}
			if($b){
				$active=Cases::rows('SELECT id FROM %i WHERE active_bill=%d',Cases::table('transactions'),$b->id);
				$connections=[];
				if(!$staff && !$active && $b->kind==='order' && $b->state==='open'){$connections=PaymentConnections::choices();}
				if($manager){$history=Cases::rows('SELECT event,actor,created FROM %i WHERE bill=%d ORDER BY id DESC LIMIT 100',Cases::table('finance_events'),$b->id);}
				$refunds=[];
				foreach($expert?[]:array_slice($txns,0,20) as $t){
					$refunds[$t->id]=Cases::rows('SELECT ref,amount,reason,state FROM %i WHERE txn=%d ORDER BY id DESC LIMIT 50',Cases::table('refunds'),$t->id);
				}
			}
			global $wp_query;$wp_query->is_404=false;status_header(200);$template=locate_template('finance.php');
			if(!$template){wp_die('قالب امور مالی در دسترس نیست.','',['response'=>503]);}include $template;exit;
		}catch(\DomainException $e){wp_die('این اقدام مجاز نیست یا وضعیت سند تغییر کرده است.','',['response'=>403]);}
		catch(\Throwable $e){wp_die('دسترسی به اطلاعات مالی موقتاً امکان‌پذیر نیست.','',['response'=>503]);}
	}
}
