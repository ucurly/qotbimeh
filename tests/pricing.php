<?php
use Qotbimeh\Core\{Bills,Cases,Forms,PersianDate,Premium,Schema,Tariffs,TariffWorkbook};
if(PHP_SAPI!=='cli'||getenv('QB_DISPOSABLE_TEST')!=='1'){exit(1);}
require '/var/www/html/wp-load.php';
if(wp_get_environment_type()!=='local'||get_option('blog_public')){exit(1);}
function expect_price($ok,$label){if(!$ok){throw new RuntimeException($label);}echo "$label\n";}
function denied_price($fn){try{$fn();}catch(Exception $e){return true;}return false;}
global $wpdb;
function prior_records(){
    $rows=[get_theme_mods(),get_option('page_on_front')];
    foreach(['identity','cases','versions','form_versions','bills','bill_revisions','transactions','refunds','notifications'] as $name){
        $rows[]=Cases::rows('SELECT * FROM %i',Cases::table($name));
    }
    return serialize($rows);
}
$before=prior_records();
foreach(array_keys(Tariffs::tables()) as $name){$wpdb->query($wpdb->prepare('DROP TABLE %i',Cases::table($name)));}
update_option(Schema::OPTION,7);Schema::upgrade();Schema::upgrade();
expect_price(Schema::ready()&&prior_records()===$before,'Schema 7 upgrade preserves operational and financial records');
$file='/tmp/qb-tariff.xlsx';$sheets=TariffWorkbook::read($file);
expect_price(array_keys($sheets)===['Guide','Rules'],'Read two worksheets');
$map=['code'=>'A','label'=>'B','type'=>'C','value'=>'D'];$sheet=$sheets['Rules'];
$preview=TariffWorkbook::preview($sheet,$map);$rules=$preview['rules'];
expect_price(!$preview['errors']&&count($rules)===2,'Mapped synthetic rule rows');
$bad=$sheet;$bad[3]['A']=$bad[2]['A'];$bad[4]=['A'=>'missing'];$bad[5]=$sheet[3];$bad[5]['D']='1.3';
expect_price(array_keys(TariffWorkbook::preview($bad,$map)['errors'])===[3,4,5],'Row-level duplicate, missing and numeric validation');
$mapped=$sheet;foreach($mapped as &$row){[$row['A'],$row['D']]=[$row['D'],$row['A']];}unset($row);
expect_price(TariffWorkbook::preview($mapped,['code'=>'D','value'=>'A']+$map)===$preview,'Mapping works independently of column order');
expect_price(denied_price(fn()=>TariffWorkbook::preview($sheet,['code'=>'B']+$map)),'Ambiguous mapping rejected');
$tmp=tempnam(sys_get_temp_dir(),'qbt');file_put_contents($tmp,'bad');
expect_price(denied_price(fn()=>TariffWorkbook::read($tmp)),'Malformed archive rejected');
copy($file,$tmp);$zip=new ZipArchive();$zip->open($tmp);$entry='xl/worksheets/sheet2.xml';
$xml=str_replace('<is><t>1001','<f>1+1</f><is><t>1001',$zip->getFromName($entry));$zip->addFromString($entry,$xml);$zip->close();
expect_price(denied_price(fn()=>TariffWorkbook::read($tmp)),'Formula cell rejected');unlink($tmp);
expect_price(denied_price(fn()=>Tariffs::day('2025-02-29')),'Impossible date rejected');
$result=Premium::calculate($rules,[]);expect_price($result['amount']===1502&&$result===Premium::calculate($rules,[]),'Half-up factor is deterministic');
$extra=fn($type,$v)=>['code'=>$type,'label'=>$type,'type'=>$type,'value'=>$v];
$guard=$extra('reject',0)+['fact'=>'input','operator'=>'gt','threshold'=>4];
$full=array_merge($rules,[$extra('discount_bp',5000),$extra('minimum',760),$extra('maximum',770),$guard]);
expect_price(Premium::calculate($full,['input'=>4])['amount']===760&&!Premium::calculate($full,['input'=>5])['eligible'],'Discount, final floor, conditional rejection');
expect_price(Premium::calculate(array_merge($rules,[$extra('maximum',770)]),[])['amount']===770,'Final ceiling');
$admin=get_user_by('login','foundation-test')->ID;$manager=get_user_by('login','finance_manager')->ID;
$case=Cases::rows('SELECT * FROM %i WHERE customer=%d ORDER BY id DESC LIMIT 1',Cases::table('cases'),get_user_by('login','notify_fixture')->ID)[0];
$day=current_datetime()->format('Y-m-d');$data=['service'=>$case->service,'scope'=>'synthetic','starts'=>$day,'ends'=>$day,'title'=>'تعرفه آزمایشی'];
wp_set_current_user($manager);
expect_price(denied_price(fn()=>Tariffs::draft($data,$rules)),'Manager cannot administer tariffs');
wp_set_current_user($admin);
$import=['token'=>wp_generate_uuid4(),'sheet'=>'Rules','digest'=>hash_file('sha256',$file),'mapping'=>Forms::json($map),'row_count'=>2];
$id=Tariffs::draft($data,$rules,0,0,$import);Tariffs::publish($id,1,true);
$suppress=$wpdb->suppress_errors(true);
try{expect_price(denied_price(fn()=>Tariffs::draft($data,$rules,0,0,$import)),'Interrupted import rolls back');}finally{$wpdb->suppress_errors($suppress);}
expect_price(count(Cases::rows('SELECT id FROM %i',Cases::table('tariffs')))===1&&Tariffs::row($id)->state==='active','Previous active version preserved');
expect_price(denied_price(fn()=>Tariffs::draft($data,$rules,$id,2)),'Published rules immutable');
$new=Tariffs::draft($data,[$extra('base',500)]);expect_price(denied_price(fn()=>Tariffs::publish($new,1,true)),'Inclusive overlapping dates rejected');
wp_set_current_user($manager);
$quote=Bills::issue($case->ref,'quote',[],'شرایط نمونه',PersianDate::date(gmdate('Y-m-d',time()+7*DAY_IN_SECONDS)),wp_generate_uuid4(),['tariff'=>$id,'facts'=>[]]);
$b=Bills::scope($quote);$snapshot=fn()=>Cases::rows('SELECT result FROM %i WHERE bill=%d',Cases::table('premium_snapshots'),$b->id)[0]->result;
$original=$snapshot();expect_price((int)$b->amount===1502&&json_decode($original,true)['steps']===$result['steps'],'Quotation and full breakdown persist at both inclusive date boundaries');
wp_set_current_user($admin);Tariffs::publish($id,2,false);Tariffs::publish($new,1,true);
expect_price($snapshot()===$original&&(int)Bills::scope($quote)->amount===1502,'Replacement tariff preserves historical quotation');
$past=current_datetime()->modify('-1 day')->format('Y-m-d');
$future=current_datetime()->modify('+1 day')->format('Y-m-d');
foreach([$past,$future] as $date){
    $outside=Tariffs::draft(['scope'=>'boundary','starts'=>$date,'ends'=>$date]+$data,$rules);
    Tariffs::publish($outside,1,true);
    expect_price(denied_price(fn()=>Forms::tx(fn()=>Tariffs::quoteResult((int)$case->service,$outside,[]))),'Outside effective dates denied');
}
$jobs=[];$data['scope']='parallel';
foreach([1,2] as $i){$candidate=Tariffs::draft($data,$rules);
    $script='require "/var/www/html/wp-load.php";wp_set_current_user('.(int)$admin.');try{\Qotbimeh\Core\Tariffs::publish('.$candidate.',1,true);echo "active";}catch(InvalidArgumentException $e){echo "conflict";}';
    $proc=proc_open([PHP_BINARY,'-r',$script],[1=>['pipe','w']],$pipes);$jobs[]=[$proc,$pipes[1]];
}
$out=[];foreach($jobs as [$proc,$pipe]){$out[]=trim(stream_get_contents($pipe));fclose($pipe);proc_close($proc);}
sort($out);expect_price($out===['active','conflict'],'Independent publication workers serialize conflicting writes');
