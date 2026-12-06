<?php
use Qotbimeh\Core\{Products,ProductConfig,ProductPackage,Cases,Schema};
if(PHP_SAPI!=='cli'||getenv('QB_DISPOSABLE_TEST')!=='1'){exit(1);}
require '/var/www/html/wp-load.php';
if(wp_get_environment_type()!=='local'||get_option('blog_public')){exit(1);}
function product_assert($ok,$msg){if(!$ok){throw new RuntimeException($msg);}}
function product_denied(callable $f){try{$f();}catch(DomainException|InvalidArgumentException $expected){return;}throw new RuntimeException('Unexpected authorization');}
global $wpdb;
$baseline=[];foreach(['cases','bills','transactions','versions','form_versions','tariffs','notifications','identity'] as $name){
	$baseline[$name]=$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i',Cases::table($name)));
}
foreach(array_keys(Products::tables()) as $name){$wpdb->query($wpdb->prepare('DROP TABLE %i',Cases::table($name)));}
foreach(['forms'=>['product_only'],'requests'=>['product','product_version','plan'],'documents'=>['product_stage','review_needed']] as $name=>$cols){
	foreach($cols as $column){$wpdb->query($wpdb->prepare('ALTER TABLE %i DROP COLUMN %i',Cases::table($name),$column));}
}
update_option(Schema::OPTION,8);Schema::upgrade();Schema::upgrade();
product_assert(Schema::ready(),'Schema 8 migration');foreach($baseline as $name=>$count){
	product_assert($count===$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i',Cases::table($name))),'Prior record count changed');
}
$admin=get_users(['role'=>'administrator','number'=>1])[0];wp_set_current_user($admin->ID);
$insurer=wp_insert_post(['post_type'=>'qb_insurer','post_title'=>'شرکت نمونه آزمون','post_status'=>'publish']);update_post_meta($insurer,'_qb_public','1');
$service=get_posts(['post_type'=>'qb_service','numberposts'=>1])[0]->ID;
$package=ProductPackage::parse(file_get_contents(WP_PLUGIN_DIR.'/qotbimeh-core/resources/example.qbplan'));
$id=ProductPackage::commit($package,$service,$insurer,0);
product_assert(ProductPackage::commit($package,$service,$insurer,0)===$id,'Duplicate import');
$raw=json_decode(Products::get($id)->draft,true);product_denied(fn()=>Products::change('publish',$id,1,$raw));product_assert(!Products::get($id)->published,'Unresolved questions published');
$export=ProductPackage::export($id);product_assert(!isset($export['product']['service'])&&$export['questions']===$package['questions'],'Export lost provenance');
product_denied(fn()=>ProductPackage::parse(json_encode(array_merge($package,['version'=>80]))));
$product=Products::change('new',0,0);$raw['terms']='شرایط مصنوعی آزمون';$raw['approved']=$raw['visible']=$raw['available']=true;
$raw['plans']=[['key'=>'test','label'=>'طرح آزمون','available'=>true]];
Products::change('publish',$product,1,$raw);$v=(int)Products::get($product)->published;
product_assert(Products::selection($product,$v,'test')['terms']===$raw['terms'],'Selection');
product_denied(fn()=>Products::selection($product,$v,'other'));product_denied(fn()=>Products::change('archive',$product,1));
$raw['terms']='نسخه دوم';Products::change('publish',$product,2,$raw);
product_assert(Products::version($v)['terms']!==$raw['terms'],'Historical terms overwritten');
product_denied(fn()=>Products::selection($product,$v,'test'));
wp_set_current_user(0);product_denied(fn()=>Products::change('new',0,0));product_denied(fn()=>ProductPackage::export($product));
echo "Product publication, pinned versions, import, repeat import, blockers, export, optimistic concurrency and authorization passed.\n";
wp_set_current_user($admin->ID);
$company2=wp_insert_post(['post_type'=>'qb_insurer','post_title'=>'شرکت دوم آزمایشی','post_status'=>'publish']);update_post_meta($company2,'_qb_public','1');
$q=$package;$q['questions']=[];$q['sources']=['Synthetic QA workbook, row 1'];$q['product']=['title'=>'طرح مالی آزمایشی','pricing'=>'tariff','form'=>'basic','scope'=>'product_test','terms'=>'شرایط نمونه','starts'=>'2020-01-01','ends'=>'2050-12-31','payment'=>true,'review'=>true];
$q['tariffs']=['product_test'=>['engine'=>2,'inputs'=>[],'tables'=>[],'rules'=>[['code'=>'base','label'=>'پایه آموزشی','type'=>'base','value'=>14500]],'rounding'=>['mode'=>'half_up','quantum'=>1]]];
$q['examples']=[['scope'=>'product_test','inputs'=>[],'expected_irr'=>14500]];
$bad=$q;$bad['examples'][0]['expected_irr']=1;product_assert(count(ProductPackage::findings($bad))===1,'Incorrect premium example passed');
global $wpdb;
$before=$wpdb->get_var('SELECT COUNT(*) FROM '.Cases::table('products'));
$bad=$q;$bad['tariffs']['bad']=['engine'=>5];product_denied(fn()=>ProductPackage::commit($bad,$service,$company2,0));
product_assert($wpdb->get_var('SELECT COUNT(*) FROM '.Cases::table('products'))===$before,'Failed import left product');
$id=ProductPackage::commit($q,$service,$company2,0);$draft=json_decode(Products::get($id)->draft,true);$draft['approved']=$draft['visible']=$draft['available']=true;
$rate=Cases::rows('SELECT * FROM %i WHERE scope=%s',Cases::table('tariffs'),'product_test')[0];
product_assert($rate->state==='draft','Imported tariff activated');
\Qotbimeh\Core\Tariffs::publish($rate->id,1,true);Products::change('publish',$id,1,$draft);$v=(int)Products::get($id)->published;
$customer=get_user_by('login','notify_fixture')->ID;$expert=get_user_by('login','finance_expert')->ID;
wp_set_current_user($customer);
$case=Cases::mutate('','create',['token'=>wp_generate_uuid4(),'service'=>$service,'title'=>'آزمون درخواست','body'=>'آزمون'],[],fn($c)=>Products::attach($c,$id,$v,'',0,[]));
$c=Cases::one($case);product_assert(Products::binding($c->id)->version==$v,'Unbound application');
$exp=\Qotbimeh\Core\PersianDate::date(gmdate('Y-m-d',time()+5*DAY_IN_SECONDS));
$issue=fn($kind,$pricing)=>\Qotbimeh\Core\Bills::issue($case,$kind,[['label'=>'نمونه','quantity'=>1,'unit_price'=>1,'discount'=>0]],'شرایط آزمایشی',$exp,wp_generate_uuid4(),$pricing);
wp_set_current_user($expert);product_denied(fn()=>\Qotbimeh\Core\ProductPolicy::handle($c,'product_review',[]));
wp_set_current_user($admin->ID);product_denied(fn()=>$issue('quote',['tariff'=>$rate->id,'facts'=>[]]));
\Qotbimeh\Core\ProductPolicy::handle($c,'product_review',[]);
product_denied(fn()=>$issue('order',null));product_denied(fn()=>$issue('quote',null));product_denied(fn()=>$issue('quote',['tariff'=>0,'facts'=>[]]));
$quote=$issue('quote',['tariff'=>$rate->id,'facts'=>[]]);product_assert((int)\Qotbimeh\Core\Bills::scope($quote)->amount===14500,'Quotation not server priced');
wp_set_current_user($customer);$order=\Qotbimeh\Core\Bills::decide($quote,1,true);
$gateway=Cases::rows('SELECT id FROM %i WHERE adapter=%s AND enabled=1',Cases::table('gateways'),'fixture')[0];
[$ref]=\Qotbimeh\Core\Ledger::begin($order,$gateway->id,wp_generate_uuid4());\Qotbimeh\Core\Ledger::verify($ref);
product_assert(!\Qotbimeh\Core\ProductPolicy::record($c),'Automatic issuance');
wp_set_current_user($admin->ID);
$doc=Cases::insert('documents',['case_id'=>$c->id,'title'=>'بیمه‌نامه نمونه','instructions'=>'','required'=>0,'formats'=>'pdf','visibility'=>'shared','state'=>'accepted','revision'=>1,'reason'=>'']);
Cases::insert('versions',['document'=>$doc,'revision'=>1,'storage_key'=>bin2hex(random_bytes(32)),'filename'=>'synthetic.pdf','mime'=>'application/pdf','bytes'=>10,'state'=>'accepted','reason'=>'','actor'=>$admin->ID,'created'=>Cases::now()]);
$day=current_datetime()->format('Y-m-d');$policy=['document'=>$doc,'number'=>'synthetic_123','issued'=>$day,'starts'=>$day,'ends'=>$day];
\Qotbimeh\Core\ProductPolicy::handle($c,'product_issue',$policy);product_denied(fn()=>\Qotbimeh\Core\ProductPolicy::handle($c,'product_issue',$policy));
\Qotbimeh\Core\ProductPolicy::remind();\Qotbimeh\Core\ProductPolicy::remind();
product_assert(count(Cases::rows('SELECT id FROM %i WHERE case_id=%d AND event=%s',Cases::table('notifications'),$c->id,'policy_renewal'))===1,'Duplicated reminder');
Products::change('archive',$id,2);product_denied(fn()=>Products::selection($id,$v,''));product_assert(\Qotbimeh\Core\Bills::scope($quote)->amount==14500,'Historical quote changed');
echo "Imported tariff, fixed independent IRR example, commercial controls, paid order, explicit issuance, archive and reminder checks passed.\n";

$bundle=$q;$bundle['product']['scope']='rollback_demo';$bundle['tariffs']=['rollback_demo'=>$q['tariffs']['product_test'],'product_test'=>$q['tariffs']['product_test']];$bundle['tariffs']['product_test']['rules'][0]['value']=16500;$bundle['examples']=[];
product_denied(fn()=>ProductPackage::commit($bundle,$service,$company2,0));
product_assert(!Cases::rows('SELECT id FROM %i WHERE scope=%s',Cases::table('tariffs'),'rollback_demo'),'Nested tariff commit leaked on conflict');
$schema=\\Qotbimeh\\Core\\FormSchema::initial();$schema['steps'][0]['fields']=[['id'=>'units','label'=>'تعداد','type'=>'integer','required'=>true]];
$formId=\\Qotbimeh\\Core\\Forms::change('new',0,0,[],0);\\Qotbimeh\\Core\\Forms::change('product_publish',$formId,1,$schema,$service);$fv=(int)\\Qotbimeh\\Core\\Forms::get($formId)->published;
$d=Products::initial();$d['title']='اختصاصی آزمون';$d['insurer']=$company2;$d['service']=$service;$d['form']='dedicated';$d['form_version']=$fv;$d['terms']='آزمایشی';$d['approved']=$d['available']=true;
$d['conditions']=[['key'=>'under','label'=>'شرط آزمایشی','effect'=>'block_apply','field'=>'units','op'=>'le','value'=>'2']];
$d['documents']=[['key'=>'proof','label'=>'مدرک نمونه','required'=>true,'review_needed'=>true,'stage'=>'quotation']];
$private=Products::change('new',0,0);Products::change('publish',$private,1,$d);$pv=(int)Products::get($private)->published;
wp_set_current_user($customer);product_denied(fn()=>Products::selection($private,$pv,'',false));
$token=wp_generate_uuid4();$draft=\\Qotbimeh\\Core\\FormRequests::start($service,$token,$private,$pv);
product_assert((int)$draft->version_id===$fv,'Wrong dedicated form');
$apply=fn($n)=>Cases::mutate('','create',['token'=>wp_generate_uuid4(),'service'=>$service,'title'=>'آزمون مدارک','body'=>'آزمون'],[],fn($case)=>Products::attach($case,$private,$pv,'',$fv,['units'=>$n]));
product_denied(fn()=>$apply('2'));$allowed=Cases::one($apply('3'));$slot=Cases::rows('SELECT product_stage,required FROM %i WHERE case_id=%d',Cases::table('documents'),$allowed->id);
product_assert(count($slot)===1&&$slot[0]->product_stage==='quotation'&&$slot[0]->required,'Document contract');
echo "Migration from schema 8, nested rollback, dedicated form binding, independent visibility, case eligibility and private document requirements passed.\\n";
