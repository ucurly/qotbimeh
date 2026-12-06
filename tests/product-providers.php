<?php
use Qotbimeh\Core\{MerchantGateway,SmsAdapters};
if(PHP_SAPI!=='cli'||getenv('QB_DISPOSABLE_TEST')!=='1'){exit(1);}
require '/var/www/html/wp-load.php';
if(wp_get_environment_type()!=='local'){exit(1);}
define('QB_PAY_SYNTHETIC','00000000-0000-4000-8000-000000000001');
$t=(object)['ticket'=>'123456','currency'=>'IRR','amount'=>'48500','ref'=>'synthetic_attempt','order_ref'=>'synthetic_order'];
$c=(object)['credential'=>'QB_PAY_SYNTHETIC'];
$reply=[];$calls=[];
add_filter('pre_http_request',static function($pre,$args,$url)use(&$reply,&$calls){
	if(empty($args['sslverify'])||$args['redirection']!==0){throw new RuntimeException('Invalid transport options');}
	$calls[]=[wp_parse_url($url,PHP_URL_HOST),wp_parse_url($url,PHP_URL_PATH),json_decode($args['body'],true)];
	return ['response'=>['code'=>200],'body'=>wp_json_encode($reply)];
},10,3);
foreach(['zarinpal','zibal','idpay'] as $name){
	$a=new MerchantGateway($name);
	$reply=match($name){'zarinpal'=>['data'=>['code'=>100,'ref_id'=>'777']],'zibal'=>['status'=>1,'result'=>100,'amount'=>48500,'paidAt'=>'2026-01-01','refNumber'=>'777'],'idpay'=>['status'=>100,'order_id'=>$t->ref,'id'=>$t->ticket,'amount'=>'48500','track_id'=>'777']};
	$r=$a->verify($c,$t);if($r['amount']!=='48500'||$r['confirmation']!=='777'||$r['state']!=='successful'){throw new RuntimeException('Evidence mismatch');}
	if($name==='zarinpal'&&end($calls)[2]['amount']!==48500){throw new RuntimeException('Wrong verification unit');}
	$reply=$name==='zarinpal'?[]:array_replace($reply,['amount'=>4850]);
	try{$a->verify($c,$t);throw new LogicException('Ambiguous evidence accepted');}catch(DomainException $ok){}
}
$reply=['status'=>'success','data'=>7654];
if(SmsAdapters::run('faraz','pattern',['secret'=>'synthetic','sender'=>'10000'],['mobile'=>'09120000000','vars'=>['code'=>'synthetic'],'pattern'=>'synthetic'])!=='7654'){throw new RuntimeException('Pattern evidence');}
if(end($calls)[0]!=='api.iranpayamak.com'||end($calls)[2]['recipient']!=='09120000000'){throw new RuntimeException('Faraz contract');}
echo "Mocked merchant verification in IRR, amount mismatch, ambiguous evidence and Faraz pattern contracts passed.\n";
