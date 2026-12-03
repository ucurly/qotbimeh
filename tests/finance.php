<?php
use Qotbimeh\Core\{Bills,Cases,Schema,FinanceSchema,FinancePortal,PaymentAdapter,Ledger,FixtureGateway,PaymentConnections,PersianDate};
if(PHP_SAPI!=='cli'||!getenv('QB_DISPOSABLE_TEST')){exit(1);}
require '/var/www/html/wp-load.php';
if(wp_get_environment_type()!=='local'||get_option('blog_public')){exit(1);}
function fin_ok($v,$label){if(!$v){throw new RuntimeException($label);}echo "$label\n";}
function fin_denied($fn){try{$fn();}catch(Throwable $e){return true;}return false;}
global $wpdb;
$before=[];foreach(['cases','versions','identity','notifications','form_versions','dispatch'] as $name){$before[$name]=$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i',Cases::table($name)));}
foreach(array_keys(FinanceSchema::tables()) as $name){$wpdb->query($wpdb->prepare('DROP TABLE %i',Cases::table($name)));}
update_option(Schema::OPTION,6);Schema::upgrade();Schema::upgrade();
fin_ok(Schema::ready(),'Schema 6 upgrade');foreach($before as $name=>$n){fin_ok($wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i',Cases::table($name)))===$n,'Preserved '.$name);}
wp_mkdir_p(WPMU_PLUGIN_DIR);file_put_contents(WPMU_PLUGIN_DIR.'/qb-fixture-gateway.php','<?php if(wp_get_environment_type()==="local"){define("QB_PAYMENT_FIXTURE",true);}');define('QB_PAYMENT_FIXTURE',true);
$admin=get_user_by('login','foundation-test')->ID;$owner=get_user_by('login','notify_fixture')->ID;
$expert=wp_insert_user(['user_login'=>'finance_expert','role'=>'qb_expert','user_pass'=>wp_generate_password()]);
$manager=wp_insert_user(['user_login'=>'finance_manager','role'=>'qb_manager','user_pass'=>wp_generate_password()]);
wp_set_current_user($admin);$connection=PaymentConnections::add('fixture','درگاه آزمایشی','');PaymentConnections::toggle($connection,true);
$service=get_posts(['post_type'=>'qb_service','numberposts'=>1])[0]->ID;
wp_set_current_user($owner);$case=Cases::mutate('','create',['token'=>wp_generate_uuid4(),'service'=>$service,'title'=>'پرونده آزمایشی مالی','body'=>'آزمون']);
$exp=PersianDate::date(gmdate('Y-m-d',time()+7*DAY_IN_SECONDS));$lines=[['label'=>'خدمت نمونه','quantity'=>2,'unit_price'=>1500,'discount'=>250]];
$issue=fn($kind,$token)=>Bills::issue($case,$kind,$lines,'شرایط نمونه',$exp,$token);
fin_ok(fin_denied(fn()=>$issue('order',wp_generate_uuid4())),'Customer price mutation denied');
wp_set_current_user($manager);$token=wp_generate_uuid4();$quote=$issue('quote',$token);fin_ok($quote===$issue('quote',$token),'Idempotent quote issue');
Bills::revise($quote,1,$lines,'نسخه دوم',$exp);fin_ok(fin_denied(fn()=>Bills::revise($quote,1,$lines,'stale',$exp)),'Concurrent stale revision rejected');
$q=Bills::scope($quote);fin_ok($q->amount==2750 && count(Cases::rows('SELECT id FROM %i WHERE bill=%d',Cases::table('bill_revisions'),$q->id))===2,'Exact item math and immutable revisions');
fin_ok(fin_denied(fn()=>PaymentConnections::toggle($connection,false)),'Manager gateway configuration denied');
$other=wp_insert_user(['user_login'=>'finance_other','role'=>'qb_customer','user_pass'=>wp_generate_password()]);Cases::insert('identity',['user_id'=>$other,'mobile'=>'+989129999989','verified_at'=>Cases::now()]);
wp_set_current_user($other);fin_ok(fin_denied(fn()=>Bills::scope($quote)),'Cross-customer lookup denied');
wp_set_current_user($owner);fin_ok(fin_denied(fn()=>Bills::decide($quote,1,true)),'Stale approval denied');$bill=Bills::decide($quote,2,true);fin_ok(Bills::decide($quote,2,true)===$bill,'Quote creates one order');
$token=wp_generate_uuid4();[$tr,$url]=Ledger::begin($bill,$connection,$token);fin_ok(str_contains($url,'qb_payment_return') && Ledger::begin($bill,$connection,$token)===[$tr,''],'Single active payment and callback binding');
fin_ok(fin_denied(fn()=>Bills::cancel($bill)),'Cannot cancel active attempt');
// Separate WP processes concurrently receive the same provider result.
$script='require "/var/www/html/wp-load.php";echo \Qotbimeh\Core\Ledger::verify('.var_export($tr,true).');';
$jobs=[];for($i=0;$i<2;$i++){$proc=proc_open([PHP_BINARY,'-r',$script],[1=>['pipe','w']],$pipes);$jobs[]=[$proc,$pipes[1]];}
foreach($jobs as [$proc,$pipe]){fin_ok(trim(stream_get_contents($pipe))===$bill,'Concurrent callback returns same order');fclose($pipe);proc_close($proc);}
$b=Bills::scope($bill);fin_ok($b->state==='paid'&&Cases::one($case)->status==='submitted','Settlement leaves manual issuance independent');
$n=Cases::rows("SELECT COUNT(*) n FROM %i WHERE bill=%d AND event='payment_success'",Cases::table('finance_events'),$b->id)[0]->n;
fin_ok($n==1 && Cases::rows("SELECT id FROM %i WHERE case_id=%d AND event='payment_success'",Cases::table('notifications'),$b->case_id),'One settlement and authoritative notification');
$r=Ledger::requestRefund($tr,1000,'درخواست نمونه',wp_generate_uuid4());fin_ok(fin_denied(fn()=>Ledger::requestRefund($tr,1751,'زیاد',wp_generate_uuid4())),'Refund reservations cap cumulative amount');
fin_ok(fin_denied(fn()=>Ledger::resolveRefund($tr,$r,'approve')),'Customer cannot authorize refund');
$get=fn($tx)=>Cases::rows('SELECT * FROM %i WHERE ref=%s',Cases::table('transactions'),$tx)[0];
wp_set_current_user($admin);Ledger::resolveRefund($tr,$r,'approve');Ledger::resolveRefund($tr,$r,'approve');fin_ok($get($tr)->state==='partially_refunded','Partial refund replay');
$r=Ledger::requestRefund($tr,1750,'مانده',wp_generate_uuid4());Ledger::resolveRefund($tr,$r,'approve');fin_ok($get($tr)->state==='refunded','Full refund');
$reject=$issue('quote',wp_generate_uuid4());$cancel=$issue('order',wp_generate_uuid4());Bills::cancel($cancel);
wp_set_current_user($owner);Bills::decide($reject,1,false);fin_ok(Bills::scope($reject)->state==='rejected'&&Bills::scope($cancel)->state==='cancelled','Rejection and cancellation');
wp_set_current_user($manager);$cid=Cases::one($case)->id;Cases::update('cases',['expert'=>$expert],['id'=>$cid]);wp_set_current_user($expert);
fin_ok(Bills::scope($bill)->id===$b->id && fin_denied(fn()=>Bills::cancel($cancel)),'Assigned expert read-only');
Cases::update('cases',['expert'=>0],['id'=>$cid]);fin_ok(fin_denied(fn()=>Bills::scope($bill)),'Reassigned expert denied');
final class FaultPaymentAdapter implements PaymentAdapter {
	public $mode='ok';
	public function sandbox():bool{return true;}public function hosts():array{return [];}
	public function configured(object $c):bool{return true;}public function supportsRefunds():bool{return true;}
	public function initialize(object $c,object $t,string $cb):array{
		if($this->mode==='reject'){return ['state'=>'rejected'];}if($this->mode==='timeout'){throw new RuntimeException();}
		return (new FixtureGateway())->initialize($c,$t,$cb);
	}
	public function verify(object $c,object $t):array{
		$r=(new FixtureGateway())->verify($c,$t);
		if(in_array($this->mode,['amount','currency','order','ticket'],true)){$r[$this->mode]='invalid';}
		if($this->mode==='declined'){$r['state']='failed';}return $r;
	}
	public function refund(object $c,object $t,object $r):array{throw new RuntimeException();}
	public function lookupRefund(object $c,object $t,object $r):array{return (new FixtureGateway())->lookupRefund($c,$t,$r);}
}
$a=new FaultPaymentAdapter();add_filter('qb_payment_adapters',fn($providers)=>$providers+['fault'=>$a]);wp_set_current_user($admin);
$f=PaymentConnections::add('fault','خطا','');PaymentConnections::toggle($f,true);
foreach(['amount','currency','ticket','order','reject','timeout','declined'] as $mode){
	wp_set_current_user($admin);$o=$issue('order',wp_generate_uuid4());wp_set_current_user($owner);$a->mode=$mode;[$t]=Ledger::begin($o,$f,wp_generate_uuid4());
	if($mode==='reject'){fin_ok($get($t)->state==='failed','Definitive rejection');continue;}
	if($mode!=='timeout'){Ledger::verify($t);}
	fin_ok(Bills::scope($o)->state==='open','No settlement on '.$mode);$a->mode='ok';Ledger::verify($t);
	if($mode==='declined'){fin_ok($get($t)->review==='late_success','Late settlement flagged');}
	else{fin_ok(Bills::scope($o)->state==='paid','Server-side reconciliation '.$mode);}
}
wp_set_current_user($admin);$order=$issue('order',wp_generate_uuid4());Cases::update('bills',['expires'=>'2020-01-01 00:00:00'],['ref'=>$order]);FinancePortal::maintenance();
fin_ok(Bills::scope($order)->state==='expired','Unused document expires');PaymentConnections::toggle($f,false);
wp_set_current_user($admin);$o=$issue('order',wp_generate_uuid4());PaymentConnections::toggle($f,true);
wp_set_current_user($owner);[$t]=Ledger::begin($o,$f,wp_generate_uuid4());Ledger::verify($t);
$r=Ledger::requestRefund($t,250,'استعلام نمونه',wp_generate_uuid4());wp_set_current_user($admin);
Ledger::resolveRefund($t,$r,'approve');fin_ok($get($t)->state==='refund_pending','Ambiguous refund reserves amount');
Ledger::resolveRefund($t,$r,'reconcile');fin_ok($get($t)->state==='partially_refunded','Inquiry reconciles without resending');
PaymentConnections::toggle($f,false);
