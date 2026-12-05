<?php
use Qotbimeh\Core\{Bills,Cases,Forms,FormSchema,PersianDate,PremiumV2,Tariffs,TariffWorkbook,PricingLookup};
if(PHP_SAPI!=='cli'||getenv('QB_DISPOSABLE_TEST')!=='1'){exit(1);}
require '/var/www/html/wp-load.php';
if(wp_get_environment_type()!=='local'||get_option('blog_public')){exit(1);}
function r1($ok,$name){if(!$ok){throw new RuntimeException($name);}echo "R1 $name\n";}
function invalid_r1(callable $fn){try{$fn();}catch(InvalidArgumentException|DomainException $e){return true;}return false;}
wp_set_current_user(get_user_by('login','foundation-test')->ID);
$inputs=[
	'plan'=>['label'=>'طرح نمونه','type'=>'enum','options'=>['alpha','beta'],'required'=>true],
	'units'=>['label'=>'تعداد نمونه','type'=>'decimal','precision'=>2,'min'=>'0','max'=>'50','unit'=>'واحد','required'=>true],
	'flag'=>['label'=>'نمونه اختیاری','type'=>'boolean','required'=>false,'default'=>'no']
];
$table=['dimensions'=>['plan','units'],'outputs'=>['cost','rate'],'rows'=>[
	['plan'=>'alpha','units'=>'[0,2.50)','cost'=>'100','rate'=>'12000'],
	['plan'=>'alpha','units'=>'[2.50,5]','cost'=>'200','rate'=>'12500']
]];
$base=['type'=>'lookup_base','code'=>'base','label'=>'پایه','table'=>'matrix','output'=>'cost'];
$conds=['mode'=>'all','items'=>[['input'=>'units','op'=>'range','value'=>'[2.50,4)'],['mode'=>'any','items'=>[['input'=>'flag','op'=>'eq','value'=>'yes'],['input'=>'plan','op'=>'in','value'=>['alpha']]]]]];
$factor=['type'=>'lookup_factor','code'=>'factor','label'=>'ضریب','table'=>'matrix','output'=>'rate','when'=>$conds];
$multiply=['type'=>'multiply','code'=>'units','label'=>'واحد','input'=>'units'];
$def=['engine'=>2,'inputs'=>$inputs,'tables'=>['matrix'=>$table],'rules'=>[$base,$factor,$multiply],'rounding'=>['mode'=>'half_up','quantum'=>10]];
PremiumV2::check($def);
$calc=fn($d,$facts)=>PremiumV2::calculate($d,$facts);
$facts=['plan'=>'alpha','units'=>'۲٫۵۰'];
$res=$calc($def,$facts);
r1($res['amount']===630&&$res['steps'][0]['match']['row']===$table['rows'][1]&&$res['facts']['flag']==='no','Decimal inputs, nested predicates, multidimensional match and rounding');
r1($calc($def,['plan'=>'alpha','units'=>'2.49'])['steps'][0]['match']['index']===1,'Exclusive numeric boundary');
foreach([['units'=>'2.50'],['plan'=>'alpha','units'=>'2.501'],['plan'=>'beta','units'=>'2.50'],['plan'=>'alpha','units'=>'99']] as $bad){
	r1(invalid_r1(fn()=>$calc($def,$bad)),'Missing, invalid or unmatched fact denied');
}
$reject=$def;
$reject['rules'][]=['type'=>'reject','code'=>'reject','label'=>'رد نمونه','when'=>['input'=>'flag','op'=>'eq','value'=>true]];
PremiumV2::check($reject);$blocked=$calc($reject,$facts+['flag'=>true]);r1(!$blocked['eligible']&&$blocked['amount']===null,'Conditional eligibility rejection');
$fallback=$def;$fallback['tables']['matrix']['fallback']=['cost'=>'4','rate'=>'10000'];
r1($calc($fallback,['plan'=>'beta','units'=>'2.5'])['steps'][0]['match']['fallback'],'Explicit fallback');
$decimal=$def;$decimal['rounding']=['mode'=>'half_up','quantum'=>1,'precision'=>2];
$decimal['rules']=[['code'=>'base','label'=>'پایه','type'=>'base','value'=>1],['code'=>'first','label'=>'ضریب','type'=>'factor_bp','value'=>15000],['code'=>'second','label'=>'ضریب','type'=>'factor_bp','value'=>15000]];
PremiumV2::check($decimal);$precise=$calc($decimal,$facts);
r1($precise['steps'][1]['after']==='1.50'&&$precise['steps'][2]['after']==='2.25'&&$precise['amount']===2,'Configurable fixed working precision, integer settlement');
$overlap=$table;$overlap['rows'][0]['units']='[0,2.50]';r1(isset(PricingLookup::inspect($overlap,$inputs)[1]),'Overlapping matrix rows report index');
$bad=$def;$bad['rules'][1]['when']['items'][0]['input']='unknown';r1(invalid_r1(fn()=>PremiumV2::check($bad)),'Unknown condition reference');
$node=$conds;for($i=0;$i<5;$i++){$node=['mode'=>'all','items'=>[$node]];}$bad['rules'][1]['when']=$node;r1(invalid_r1(fn()=>PremiumV2::check($bad)),'Condition budget');
$tier=['type'=>'progressive','code'=>'tier','label'=>'پله','input'=>'units','tiers'=>[['to'=>'2.00','rate'=>'10'],['to'=>'5.00','rate'=>'20']]];
$d=$def;$d['rules']=[$base,$tier];$d['rounding']['quantum']=1;
PremiumV2::check($d);r1($calc($d,$facts)['amount']===230,'Progressive pricing');$d['rules'][1]['type']='single_bracket';r1($calc($d,$facts)['amount']===250,'Single bracket pricing');
$d['rules']=[['type'=>'base','code'=>'first','label'=>'پایه','value'=>'10000000000'],['type'=>'factor_bp','label'=>'ضریب','code'=>'rate','value'=>'10000000000']];
r1(invalid_r1(fn()=>$calc($d,$facts)),'Integer overflow blocked');
$book=TariffWorkbook::read('/tmp/qb-tariff-large.xlsx');r1(count($book['Rules'])===801&&isset($book['Rules'][2]['Q']),'800 rows and 17 columns read safely');
$file=tempnam(sys_get_temp_dir(),'qbl');file_put_contents($file,str_repeat('x',2097153));r1(invalid_r1(fn()=>TariffWorkbook::read($file)),'Oversized workbook rejected');unlink($file);
$case=Cases::rows('SELECT * FROM %i WHERE customer=%d ORDER BY id DESC LIMIT 1',Cases::table('cases'),get_user_by('login','notify_fixture')->ID)[0];
$day=current_datetime()->format('Y-m-d');$data=['service'=>$case->service,'scope'=>'r1_test','starts'=>$day,'ends'=>$day,'title'=>'نمونه چندبعدی'];
$id=Tariffs::draft($data,$def);Tariffs::publish($id,1,true);
$expiry=PersianDate::date(gmdate('Y-m-d',time()+7*DAY_IN_SECONDS));
$ref=Bills::issue($case->ref,'quote',[],'',$expiry,wp_generate_uuid4(),['tariff'=>$id,'facts'=>$facts]);
$bill=Bills::scope($ref);$snap=fn()=>Cases::rows('SELECT result FROM %i WHERE bill=%d',Cases::table('premium_snapshots'),$bill->id)[0]->result;
$before=$snap();r1(json_decode($before,true)['engine']===2&&(int)$bill->amount===630,'Financial snapshot retains contract and matched row');
$new=Tariffs::draft($data,$def);
r1(invalid_r1(fn()=>Tariffs::publish($new,1,true,$id,99))&&Tariffs::row($id)->state==='active','Stale replacement preserves active tariff');
Tariffs::publish($new,1,true,$id,2);
r1(Tariffs::row($id)->state==='inactive'&&Tariffs::row($new)->state==='active'&&$before===$snap(),'Atomic successor keeps quotation');
$schema=FormSchema::initial();$schema['steps'][0]['fields'][]=['id'=>'units','type'=>'decimal','label'=>'تعداد'];
$form=Forms::change('new',0,0,[],0);
$version=Cases::insert('form_versions',['form_id'=>$form,'schema_json'=>Forms::json(FormSchema::clean($schema,true)),'service'=>$case->service,'created'=>Cases::now()]);
$mapped=$def;$mapped['inputs']['units']+=['version'=>$version,'field'=>'units'];$m=Tariffs::draft(['scope'=>'mapped_sample']+$data,$mapped);Tariffs::publish($m,1,true);
$mapped['inputs']['plan']+=['version'=>$version,'field'=>'units'];r1(invalid_r1(fn()=>Tariffs::draft($data,$mapped)),'Incompatible dynamic form mapping refused');
r1(invalid_r1(fn()=>Bills::issue($case->ref,'quote',[],'',$expiry,wp_generate_uuid4(),['tariff'=>$m,'facts'=>$facts])),'Staff cannot override a mapped field');
Cases::insert('requests',['token'=>wp_generate_uuid4(),'owner'=>$case->customer,'state'=>'submitted','version_id'=>$version,'answers'=>Forms::json(['units'=>'2.50']),'case_id'=>$case->id,'updated'=>Cases::now()]);
$ref=Bills::issue($case->ref,'quote',[],'',$expiry,wp_generate_uuid4(),['tariff'=>$m,'facts'=>['plan'=>'alpha']]);
r1((int)Bills::scope($ref)->amount===630,'Server reads pinned case submission');

// Two successors compete for the same predecessor revision in separate WP processes.
$admin=get_current_user_id();$candidates=[Tariffs::draft($data,$def),Tariffs::draft($data,$def)];$jobs=[];
foreach($candidates as $candidate){
	$script='require "/var/www/html/wp-load.php";wp_set_current_user('.$admin.');try{\\Qotbimeh\\Core\\Tariffs::publish('.$candidate.',1,true,'.$new.',2);echo "active";}catch(DomainException|InvalidArgumentException $e){echo "conflict";}';
	$proc=proc_open([PHP_BINARY,'-r',$script],[1=>['pipe','w']],$pipes);$jobs[]=[$proc,$pipes[1]];
}
$out=[];foreach($jobs as [$proc,$pipe]){$out[]=trim(stream_get_contents($pipe));fclose($pipe);proc_close($proc);}
sort($out);r1($out===['active','conflict']&&$snap()===$before,'Concurrent replacement has one winner and preserves old quote');

$tomorrow=current_datetime()->modify('+1 day')->format('Y-m-d');
$future=Tariffs::draft(['starts'=>$tomorrow,'ends'=>$tomorrow,'scope'=>'rollback_r1']+$data,$def);
$active=Tariffs::draft(['scope'=>'rollback_r1']+$data,$def);
Tariffs::publish($future,1,true);Tariffs::publish($active,1,true);
$wide=Tariffs::draft(['scope'=>'rollback_r1','ends'=>$tomorrow]+$data,$def);
r1(invalid_r1(fn()=>Tariffs::publish($wide,1,true,$active,2))&&Tariffs::row($active)->state==='active'&&Tariffs::row($wide)->state==='draft','Third-version conflict rolls retirement back');
