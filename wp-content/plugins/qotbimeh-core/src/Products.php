<?php
namespace Qotbimeh\Core;

/** Published product configurations and case bindings are append-only. */
final class Products {
	public static function tables():array {
		$id='id bigint unsigned NOT NULL AUTO_INCREMENT';$pk='PRIMARY KEY  (id)';
		return array_map(static fn($v)=>implode(",\n",$v),[
			'products'=>[$id,'title varchar(160) NOT NULL','draft longtext NOT NULL','revision int unsigned NOT NULL DEFAULT 1','published bigint unsigned NOT NULL DEFAULT 0','service bigint unsigned NOT NULL DEFAULT 0','insurer bigint unsigned NOT NULL DEFAULT 0','visible tinyint NOT NULL DEFAULT 0','available tinyint NOT NULL DEFAULT 0','archived tinyint NOT NULL DEFAULT 0','position int unsigned NOT NULL DEFAULT 0',$pk,'KEY catalog (service,visible,archived,position,id)','KEY insurer (insurer,visible,id)'],
			'product_imports'=>['digest char(64) NOT NULL','product bigint unsigned NOT NULL','package longtext NOT NULL','PRIMARY KEY  (digest)','UNIQUE KEY product (product)'],
			'product_versions'=>[$id,'product bigint unsigned NOT NULL','revision int unsigned NOT NULL','config longtext NOT NULL','actor bigint unsigned NOT NULL','created datetime NOT NULL',$pk,'UNIQUE KEY revision (product,revision)'],
			'product_scopes'=>['service bigint unsigned NOT NULL','scope varchar(40) NOT NULL','product bigint unsigned NOT NULL','PRIMARY KEY  (service,scope)'],
			'product_cases'=>['case_id bigint unsigned NOT NULL','product bigint unsigned NOT NULL','version bigint unsigned NOT NULL','insurer bigint unsigned NOT NULL','plan varchar(40) NOT NULL','form_version bigint unsigned NOT NULL DEFAULT 0','evaluation text NOT NULL','reviewer bigint unsigned NOT NULL DEFAULT 0','PRIMARY KEY  (case_id)','KEY filter (product,insurer,plan,case_id)','KEY insurer (insurer,case_id)'],
			'product_adjustments'=>[$id,'bill bigint unsigned NOT NULL','revision int unsigned NOT NULL','original bigint unsigned NOT NULL','amount bigint unsigned NOT NULL','reason varchar(500) NOT NULL','actor bigint unsigned NOT NULL','created datetime NOT NULL',$pk,'UNIQUE KEY change_rev (bill,revision)'],
			'policies'=>[$id,'case_id bigint unsigned NOT NULL','version bigint unsigned NOT NULL','insurer bigint unsigned NOT NULL','plan varchar(40) NOT NULL','number varchar(90) NOT NULL','issued date NOT NULL','starts date NOT NULL','ends date NOT NULL','document bigint unsigned NOT NULL','doc_revision int unsigned NOT NULL','actor bigint unsigned NOT NULL','created datetime NOT NULL','reminded tinyint NOT NULL DEFAULT 0',$pk,'UNIQUE KEY case_id (case_id)','UNIQUE KEY insurer_number (insurer,number)','KEY expiry (reminded,ends,id)']
		]);
	}
	public static function get(int $id,bool $lock=false):object {
		$row=Cases::rows('SELECT * FROM %i WHERE id=%d'.($lock?' FOR UPDATE':''),Cases::table('products'),$id)[0]??null;
		Cases::allowed($row);return $row;
	}
	public static function version(int $id):array {
		$row=Cases::rows('SELECT config FROM %i WHERE id=%d',Cases::table('product_versions'),$id)[0]??null;
		Cases::allowed($row);return json_decode($row->config,true,64,JSON_THROW_ON_ERROR);
	}
	public static function initial():array {
		return ['title'=>'محصول جدید','service'=>0,'insurer'=>0,'form'=>'basic','form_version'=>0,'pricing'=>'consult','scope'=>'','terms'=>'','plans'=>[],'coverage'=>[],'documents'=>[],'conditions'=>[],'visible'=>false,'available'=>false,'approved'=>false,'adjust'=>false,'payment'=>false,'review'=>false];
	}
	public static function change(string $op,int $id,int $expected,array $raw=[]):int {
		Forms::admin();
		return Forms::tx(static function()use($op,$id,$expected,$raw){
			if($op==='new'||$op==='duplicate'){
				$d=$op==='new'?self::initial():json_decode(self::get($id)->draft,true);$d['approved']=$d['available']=$d['visible']=false;
				if($op==='duplicate'){$d['title']=mb_substr($d['title'],0,140).' (رونوشت)';$d['scope']='';foreach($d['plans'] as &$plan){$plan['scope']='';}unset($plan);}
				$original=$id;$id=Cases::insert('products',['title'=>$d['title'],'draft'=>Forms::json($d)]);
				if($op==='duplicate'){
					$source=Cases::rows('SELECT package FROM %i WHERE product=%d',Cases::table('product_imports'),$original);
					if($source){Cases::insert('product_imports',['digest'=>hash('sha256','duplicate|'.$id),'product'=>$id,'package'=>$source[0]->package]);}
				}
			}else{
				$row=self::get($id,true);Cases::allowed(!$row->archived && (int)$row->revision===$expected);
				$changes=['revision'=>$expected+1];
				if($op==='archive'){$changes+=['archived'=>1,'available'=>0,'visible'=>0];}
				elseif(in_array($op,['save','publish'],true)){
					$d=ProductConfig::clean($raw);$changes+=['draft'=>Forms::json($d),'title'=>$d['title']];
					if($op==='publish'){
						ProductPackage::publication($id,$d);$d=ProductConfig::ready($d);$version=Cases::insert('product_versions',['product'=>$id,'revision'=>$expected+1,'config'=>Forms::json($d),'actor'=>get_current_user_id(),'created'=>Cases::now()]);
						if($d['pricing']==='tariff'){
							foreach(array_unique(array_filter(array_merge([$d['scope']],array_column($d['plans'],'scope')))) as $scope){
								global $wpdb;$t=Cases::table('product_scopes');
								Cases::write($wpdb->query($wpdb->prepare('INSERT INTO %i (service,scope,product) VALUES (%d,%s,%d) ON DUPLICATE KEY UPDATE scope=VALUES(scope)',$t,$d['service'],$scope,$id)));
								Cases::allowed((int)Cases::rows('SELECT product FROM %i WHERE service=%d AND scope=%s FOR UPDATE',$t,$d['service'],$scope)[0]->product===$id);
							}
						}
						$changes+=['published'=>$version,'insurer'=>$d['insurer'],'service'=>$d['service'],'visible'=>(int)$d['visible'],'available'=>(int)$d['available'],'position'=>$d['position']];
					}
				}else{Cases::allowed(false);}
				Cases::update('products',$changes,['id'=>$id]);
			}
			Cases::write(Access::audit('product_'.$op,$id));return $id;
		});
	}
	public static function catalog(int $service=0,int $insurer=0,int $page=1):array {
		global $wpdb;
		$sql="SELECT p.id,p.published,p.service,p.insurer,p.available,v.config FROM %i p JOIN %i v ON v.id=p.published JOIN %i i ON i.ID=p.insurer AND i.post_type='qb_insurer' AND i.post_status='publish' AND i.post_password='' JOIN %i s ON s.ID=p.service AND s.post_status='publish' AND s.post_password='' WHERE p.visible=1 AND p.archived=0 AND EXISTS (SELECT 1 FROM %i m WHERE m.post_id=i.ID AND m.meta_key='_qb_public' AND m.meta_value='1')";
		$args=[Cases::table('products'),Cases::table('product_versions'),$wpdb->posts,$wpdb->posts,$wpdb->postmeta];
		if($service){$sql.=' AND p.service=%d';$args[]=$service;}if($insurer){$sql.=' AND p.insurer=%d';$args[]=$insurer;}
		$args[]=max(0,min(10000,$page)-1)*16;return Cases::rows($sql.' ORDER BY p.position,p.id LIMIT 17 OFFSET %d',...$args);
	}
	public static function selection(int $id,int $version,string $plan,bool $apply=true):array {
		$r=self::get($id,$apply);Cases::allowed($version>0&&(int)$r->published===$version&&!$r->archived&&($apply||$r->visible));
		$d=self::version($version);
		Cases::allowed(ProductConfig::publicParents($d));
		if($apply){
			$today=current_datetime()->format('Y-m-d');Cases::allowed($r->available&&$d['approved']&&(!$d['starts']||$d['starts']<=$today)&&(!$d['ends']||$d['ends']>=$today));
			Cases::allowed($d['plans']?isset($d['plans'][$plan])&&$d['plans'][$plan]['available']:$plan==='');
		}
		return $d;
	}
	public static function binding(int $case):?object {
		return Cases::rows('SELECT * FROM %i WHERE case_id=%d',Cases::table('product_cases'),$case)[0]??null;
	}
	public static function attach(object $case,int $id,int $version,string $plan,int $form,array $answers):void {
		$d=self::selection($id,$version,$plan);Cases::allowed((int)$case->service===$d['service'] && $form===$d['form_version']);
		$evaluation=ProductConfig::evaluate($d,$answers,$plan);
		Cases::allowed(!in_array('block_apply',$evaluation,true));
		Cases::insert('product_cases',['case_id'=>$case->id,'product'=>$id,'version'=>$version,'insurer'=>$d['insurer'],'plan'=>$plan,'form_version'=>$form,'evaluation'=>Forms::json($evaluation)]);
		foreach($d['documents'] as $doc){
			if(($doc['plan']&&$doc['plan']!==$plan)||($doc['condition']&&!isset($evaluation[$doc['condition']]))){continue;}
			Cases::insert('documents',['case_id'=>$case->id,'title'=>$doc['label'],'instructions'=>$doc['help'],'required'=>(int)$doc['required'],'formats'=>$doc['formats'],'product_stage'=>$doc['stage']??'issuance','review_needed'=>(int)($doc['review_needed']??true),'visibility'=>'request','state'=>'requested','reason'=>'']);
		}
		Cases::write(Access::audit('product_application',$id,'ok',null,$case->ref));
	}
	public static function tariff(array $d,string $plan):object {
		$scope=$d['plans'][$plan]['scope']??'';$scope=$scope?:$d['scope'];$day=current_datetime()->format('Y-m-d');
		$rates=Cases::rows("SELECT * FROM %i WHERE service=%d AND scope=%s AND state='active' AND starts<=%s AND ends>=%s LIMIT 2",Cases::table('tariffs'),$d['service'],$scope,$day,$day);
		PricingInputs::require(count($rates)===1,'تعرفه معتبر برای این محصول در دسترس نیست.');
		$def=json_decode($rates[0]->rules,true);foreach($def['inputs']??[] as $input){PricingInputs::require(!isset($input['version'])||$input['version']===$d['form_version'],'نسخه فرم تعرفه سازگار نیست.');}
		$key=$d['plan_input']??'';if($key){$input=$def['inputs'][$key]??[];PricingInputs::require(($input['type']??'')==='enum'&&!isset($input['field'])&&in_array($plan,$input['options'],true),'نگاشت طرح تعرفه معتبر نیست.');}
		return $rates[0];
	}
	public static function finance(object $case,string $kind,?array $pricing,array $items):?array {
		$link=self::binding((int)$case->id);if(!$link){return $pricing;}
		$d=self::version($link->version);self::quoteEligible($case,$link,$d);
		Cases::allowed($kind==='quote'&&$d['pricing']!=='consult');
		if($d['pricing']==='tariff'){
			$r=self::tariff($d,$link->plan);Cases::allowed($pricing!==null&&(int)$pricing['tariff']===(int)$r->id);
			if($d['plan_input']){$pricing['facts'][$d['plan_input']]=$link->plan;}
		}else{
			Cases::allowed($pricing===null);foreach($items as $item){Cases::allowed(Bills::number($item['discount']??0,Premium::LIMIT)===0);}
		}
		return $pricing;
	}
	public static function quoteEligible(object $case,object $link,array $d):void {
		Cases::allowed(!Cases::rows("SELECT id FROM %i WHERE case_id=%d AND product_stage='quotation' AND required=1 AND state<>'accepted' AND (review_needed=1 OR state<>'submitted') LIMIT 1",Cases::table('documents'),$case->id));
		$view=$link->form_version?FormRequests::viewData($case):[];
		foreach($view['rows']??[] as $correction){Cases::allowed($correction->state==='approved');}
		$evaluation=ProductConfig::evaluate($d,$view['effective']??[],$link->plan);
		Cases::allowed(!array_intersect(['block_quote','block_apply'],$evaluation)&&(!($d['review']||$d['pricing']==='review'||in_array('review',$evaluation,true))||$link->reviewer));
	}
}
