<?php
use Qotbimeh\Core\{PrivateStorage,Cases,MobileAuth};
if (PHP_SAPI!=='cli' || !getenv('QB_DISPOSABLE_TEST')) {exit(1);}
require '/var/www/html/wp-load.php';
if (wp_get_environment_type()!=='local' || get_option('blog_public')) {exit(1);}
function must_deny(callable $fn) {
	try { $fn(); } catch (DomainException|RuntimeException $e) { return; }
	throw new RuntimeException('Negative case unexpectedly permitted');
}
$root=getenv('QB_PRIVATE_DIR');
foreach ([ABSPATH,$root.'/absent'] as $dir) {
	putenv('QB_PRIVATE_DIR='.$dir); must_deny(fn()=>new PrivateStorage());
}
putenv('QB_PRIVATE_DIR='.$root);
$store=new PrivateStorage();
must_deny(fn()=>$store->open('../index.php'));
$fake=bin2hex(random_bytes(32));
symlink(ABSPATH.'index.php',$root.'/'.$fake);
try {must_deny(fn()=>$store->open($fake));} finally {unlink($root.'/'.$fake);}
global $wpdb;
$customer=wp_insert_user(['user_login'=>'case-fixture-private','user_pass'=>wp_generate_password(),'role'=>'qb_customer']);
$other=wp_insert_user(['user_login'=>'case-fixture-other','user_pass'=>wp_generate_password(),'role'=>'qb_customer']);
foreach ([$customer,$other] as $i=>$id) {
	Cases::insert('identity',['mobile'=>'+98910000000'.$i,'user_id'=>$id,'verified_at'=>Cases::now()]);
}
$service=get_posts(['post_type'=>'qb_service','numberposts'=>1])[0];
$data=['title'=>'آزمایش','body'=>'آزمایش','service'=>$service->ID,'token'=>wp_generate_uuid4()];
wp_set_current_user($customer);
$ref=Cases::mutate('','create',$data);
if (Cases::mutate('','create',$data)!==$ref || count(Cases::listing())!==1 || count(Cases::notices())!==1) {throw new RuntimeException('Duplicate case or notification');}
wp_set_current_user($other);
must_deny(fn()=>Cases::one($ref));
must_deny(fn()=>\Qotbimeh\Core\CaseDocuments::download($ref,1,1));
wp_set_current_user($customer);
update_user_meta($customer,'_qb_status','suspended');
must_deny(fn()=>Cases::one($ref));
echo "Storage root, path containment, symlink rejection, duplicate submission, owner isolation and suspension passed.\n";
// A short source stream advertises a larger size, like a partial storage write.
class QbShortSource {
	public $context;
	private $done=false;
	public function stream_open($path,$mode,$options,&$opened_path){return true;}
	public function stream_read($count){if ($this->done) {return '';} $this->done=true;return 'x';}
	public function stream_eof(){return $this->done;}
	public function stream_stat(){return ['size'=>20];}
	public function url_stat($path,$flags){return ['size'=>20];}
}
stream_wrapper_register('qbshort',QbShortSource::class);
$count=count(glob($root.'/*'));
must_deny(fn()=>$store->put('qbshort://fixture'));
if (count(glob($root.'/*'))!==$count) {throw new RuntimeException('Partial blob retained');}
echo "Partial file cleanup passed.\n";
