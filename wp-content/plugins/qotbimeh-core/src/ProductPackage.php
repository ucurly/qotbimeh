<?php
namespace Qotbimeh\Core;

/** Portable declarations carry references. All local identities are resolved by an administrator. */
final class ProductPackage {
	public const FORMAT='qotbimeh.product';
	public static function parse(string $json):array {
		PricingInputs::require(strlen($json)<=1048576,'حداکثر اندازه بسته یک مگابایت است.');
		$p=json_decode($json,true,48,JSON_THROW_ON_ERROR);
		PricingInputs::require(is_array($p)&&($p['format']??null)===self::FORMAT&&($p['version']??null)===1,'نسخه یا قالب بسته معتبر نیست.');
		$keys=['format','version','references','product','form','tariffs','sources','questions','examples'];
		PricingInputs::require(!array_diff(array_keys($p),$keys)&&is_array($p['product']??null)&&is_array($p['references']??null),'ساختار بسته معتبر نیست.');
		array_walk_recursive($p,static function($v){PricingInputs::require(!is_string($v)||(strlen($v)<=50000&&strip_tags($v)===$v&&!str_contains($v,"\0")),'فقط متن ساده مجاز است.');});
		foreach($p['references'] as $k=>$v){PricingInputs::require(in_array($k,['insurer','service','category','form'],true)&&is_string($v)&&mb_strlen($v)<=180,'ارجاع بسته معتبر نیست.');}
		$raw=$p['product'];
		$allowed=array_diff(array_keys(ProductConfig::clean(Products::initial())),['service','insurer','form_version','image','approved','available','visible']);
		PricingInputs::require(!array_diff(array_keys($raw),$allowed),'بسته حاوی شناسه محلی یا تنظیم غیرمجاز است.');
		$clean=ProductConfig::clean($raw);
		foreach(['plans','coverage','conditions','documents'] as $list){
			foreach($raw[$list]??[] as $r){
				$canonical=$clean[$list][$r['key']];PricingInputs::require(!array_diff_key($r,$canonical),'گزینه ناشناخته در مشخصات محصول.');
				foreach(['available','required','review_needed'] as $flag){PricingInputs::require(!isset($r[$flag])||is_bool($r[$flag]),'وضعیت باید بله یا خیر باشد.');}
			}
		}
		foreach(['sources','questions','examples','tariffs'] as $k){$p[$k]??=[];PricingInputs::require(is_array($p[$k])&&count($p[$k])<=40,'تعداد ورودی‌ها بیش از حد است.');}
		foreach(array_merge($p['sources'],$p['questions']) as $v){PricingInputs::require(is_string($v)&&mb_strlen($v)<=1000,'ارجاع منبع یا پرسش معتبر نیست.');}
		if(isset($p['form'])){$p['form']=FormSchema::clean($p['form'],true);}
		foreach($p['tariffs'] as $scope=>$def){
			Premium::key($scope);PremiumV2::check(self::localDefinition($def,1));
		}
		foreach($p['examples'] as $ex){PricingInputs::require(is_array($ex)&&!array_diff(array_keys($ex),['scope','inputs','expected_irr'])&&isset($p['tariffs'][$ex['scope']??''])&&is_array($ex['inputs']??null)&&is_int($ex['expected_irr']??null)&&$ex['expected_irr']>=0,'نمونه محاسبه معتبر نیست.');}
		return $p;
	}
	public static function map(array $p,array $map):array {
		$tariffs=[];foreach($p['tariffs'] as $key=>$v){
			$name=Premium::key($map[$key]??$key);PricingInputs::require(!isset($tariffs[$name]),'دو تعرفه به یک محدوده نگاشت شده‌اند.');$tariffs[$name]=$v;
		}
		$p['tariffs']=$tariffs;
		if(!empty($p['product']['scope'])){$p['product']['scope']=$map[$p['product']['scope']]??$p['product']['scope'];}
		foreach($p['product']['plans']??[] as $key=>$plan){if(!empty($plan['scope'])){$p['product']['plans'][$key]['scope']=$map[$plan['scope']]??$plan['scope'];}}
		foreach($p['examples'] as &$example){$example['scope']=$map[$example['scope']]??$example['scope'];}unset($example);
		return $p;
	}
	private static function localDefinition(array $def,int $form):array {
		foreach($def['inputs']??[] as $key=>$v){
			PricingInputs::require(!isset($v['version']),'شناسه محلی فرم در بسته مجاز نیست.');
			if(isset($v['field'])){$def['inputs'][$key]['version']=$form;}
		}return $def;
	}
	public static function findings(array $p):array {
		$issues=$p['questions'];
		foreach($p['examples'] as $i=>$ex){
			try{$r=PremiumV2::calculate(self::localDefinition($p['tariffs'][$ex['scope']],1),$ex['inputs']);if($r['eligible']&&$r['amount']===$ex['expected_irr']){continue;}}catch(\InvalidArgumentException $e){}
			$issues[]='نتیجه نمونه محاسبه شماره '.($i+1).' با مبلغ مورد انتظار برابر نیست.';
		}
		$scopes=array_unique(array_filter(array_merge([$p['product']['scope']??''],array_column($p['product']['plans']??[],'scope'))));
		if(($p['product']['pricing']??'consult')==='tariff'&&(!$scopes||array_diff($scopes,array_keys($p['tariffs']))||array_diff($scopes,array_column($p['examples'],'scope'))||!$p['sources'])){$issues[]='تعرفه نیاز به منبع و نمونه محاسبه مستقل دارد.';}
		return $issues;
	}
	public static function commit(array $p,int $service,int $insurer,int $form):int {
		Forms::admin();$p=self::parse(Forms::json($p));
		Cases::allowed(get_post_type($service)==='qb_service'&&get_post_type($insurer)==='qb_insurer');
		if($form){Cases::allowed((int)Forms::version($form)->service===$service);}
		$raw=$p['product']+compact('service','insurer');$raw['form_version']=$form;
		$d=ProductConfig::clean($raw);$digest=hash('sha256',Forms::json([$p,$service,$insurer,$form]));
		return Forms::tx(static function()use($p,$d,$digest,$service,$form){
			Tariffs::lockService($service);
			$prior=Cases::rows('SELECT product FROM %i WHERE digest=%s FOR UPDATE',Cases::table('product_imports'),$digest);
			if($prior){return (int)$prior[0]->product;}
			if(isset($p['form'])){
				if($form){PricingInputs::require(json_decode(Forms::version($form)->schema_json,true)==$p['form'],'فرم انتخابی با بسته سازگار نیست.');}
				else{$formId=Forms::change('new',0,0,[],0);Forms::change('save',$formId,1,$p['form'],$service);$d['form']='dedicated';}
			}
			self::stageRates($p,$d,$service,$form);
			$id=Cases::insert('products',['title'=>$d['title'],'draft'=>Forms::json($d)]);
			Cases::insert('product_imports',['digest'=>$digest,'product'=>$id,'package'=>Forms::json($p)]);
			Cases::write(Access::audit('product_import',$id));return $id;
		});
	}
	private static function stageRates(array $p,array $d,int $service,int $form):void{
		foreach($p['tariffs'] as $scope=>$definition){
			if(!$form&&array_filter($definition['inputs'],static fn($i)=>isset($i['field']))){continue;}
			$rules=self::localDefinition($definition,$form);$priorRate=Cases::rows('SELECT rules FROM %i WHERE service=%d AND scope=%s ORDER BY id DESC LIMIT 1',Cases::table('tariffs'),$service,$scope);
			if($priorRate){PricingInputs::require(json_decode($priorRate[0]->rules,true)==$rules,'شناسه تعرفه با تعریف دیگری تداخل دارد.');continue;}
			PricingInputs::require($d['starts']&&$d['ends'],'تاریخ اعتبار تعرفه را در بسته مشخص کنید.');
			Tariffs::draft(['service'=>$service,'scope'=>$scope,'title'=>mb_substr($d['title'],0,120),'starts'=>$d['starts'],'ends'=>$d['ends']],$rules);
		}
	}
	public static function linkForm(int $id,int $expected):void{
		Forms::admin();Forms::tx(static function()use($id,$expected){
			$row=Products::get($id,true);Cases::allowed(!$row->archived&&(int)$row->revision===$expected);
			$d=json_decode($row->draft,true);$form=$d['form']==='service'?(int)(Forms::available($d['service'])->published??0):$d['form_version'];
			$p=Cases::rows('SELECT package FROM %i WHERE product=%d',Cases::table('product_imports'),$id)[0]??null;
			Cases::allowed($form&&$p);$package=json_decode($p->package,true);$ver=Forms::version($form);
			Cases::allowed((int)$ver->service===$d['service']&&(!isset($package['form'])||$package['form']==json_decode($ver->schema_json,true)));
			Tariffs::lockService($d['service']);self::stageRates($package,$d,$d['service'],$form);Access::audit('product_link_tariff',$id);
		});
	}
	public static function publication(int $id,array $d):void {
		$record=Cases::rows('SELECT package FROM %i WHERE product=%d',Cases::table('product_imports'),$id)[0]??null;if(!$record){return;}
		$p=json_decode($record->package,true);$issues=self::findings($p);PricingInputs::require(!$issues,implode(' ',$issues));
		if($d['form']==='service'){$d['form_version']=(int)(Forms::available($d['service'])->published??0);}
		if(isset($p['form'])){
			$version=$d['form']==='service'?(Forms::available($d['service'])->published??0):$d['form_version'];
			PricingInputs::require($version&&FormSchema::clean($p['form'],true)==json_decode(Forms::version($version)->schema_json,true),'ابتدا نسخه همسان فرم را نگاشت کنید.');
		}
		foreach($p['tariffs'] as $scope=>$def){
			$plans=array_filter($d['plans'],static fn($plan)=>($plan['scope']?:$d['scope'])===$scope);
			PricingInputs::require($plans||$scope===$d['scope'],'محدوده تعرفه با محصول سازگار نیست.');
			$rate=Products::tariff($d,array_key_first($plans)??'');
			PricingInputs::require($scope===$rate->scope&&self::localDefinition($def,$d['form_version'])==json_decode($rate->rules,true),'تعرفه فعال با نسخه بسته همسان نیست.');
		}
	}
	public static function export(int $id):array {
		Forms::admin();$row=Products::get($id);$d=ProductConfig::clean(json_decode($row->draft,true));$refs=[];
		foreach(['service','insurer'] as $key){if($d[$key]){$refs[$key]=(string)get_post_field('post_name',$d[$key]);}}
		$p=['format'=>self::FORMAT,'version'=>1,'references'=>$refs,'product'=>array_diff_key($d,array_flip(['service','insurer','form_version','image','approved','available','visible'])),'sources'=>[],'examples'=>[],'questions'=>[],'tariffs'=>[]];
		$r=Cases::rows('SELECT package FROM %i WHERE product=%d',Cases::table('product_imports'),$id);
		if($r){$old=json_decode($r[0]->package,true);foreach(['sources','questions','examples','tariffs','form'] as $k){if(isset($old[$k])){$p[$k]=$old[$k];}}}
		if($d['form_version']){$p['form']=json_decode(Forms::version($d['form_version'])->schema_json,true);}
		if($d['pricing']==='tariff'){foreach(array_keys($d['plans'])?:[''] as $plan){
			$r=Products::tariff($d,$plan);$def=json_decode($r->rules,true);PricingInputs::require(($def['engine']??0)===2,'خروجی قابل انتقال نیاز به تعرفه نسخه دوم دارد.');
			foreach(array_keys($def['inputs']) as $k){unset($def['inputs'][$k]['version']);}$p['tariffs'][$r->scope]=$def;
		}}
		self::parse(Forms::json($p));return $p;
	}
}
