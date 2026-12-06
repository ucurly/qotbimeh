<?php
namespace Qotbimeh\Core;

final class ProductConfig {
	private static function rows(array $data,string $key):array {
		$rows=$data[$key]??[];PricingInputs::require(is_array($rows)&&count($rows)<=40,'فهرست بیش از حد بزرگ است.');return $rows;
	}
	public static function clean(array $raw):array {
		$d=Products::initial();
		foreach(['title','english','summary','description','highlights','eligibility','exclusions','faq','terms'] as $key){
			$d[$key]=Cases::text($raw[$key]??'',in_array($key,['title','english'],true)?160:4000,$key==='title');
		}
		foreach(['service','insurer','form_version','image','position'] as $key){$d[$key]=absint($raw[$key]??0);}
		foreach(['visible','available','approved','adjust','payment','review'] as $key){$flag=$raw[$key]??false;PricingInputs::require(is_bool($flag),'وضعیت گزینه معتبر نیست.');$d[$key]=$flag;}
		foreach(['pricing'=>['consult','tariff','review','negotiated'],'form'=>['basic','service','dedicated']] as $key=>$allowed){
			$d[$key]=$raw[$key]??$allowed[0];PricingInputs::require(in_array($d[$key],$allowed,true),'گزینه پیکربندی معتبر نیست.');
		}
		foreach(['scope','plan_input'] as $key){$d[$key]=empty($raw[$key])?'':Premium::key($raw[$key]);}
		foreach(['starts','ends'] as $key){$d[$key]=empty($raw[$key])?'':Tariffs::day($raw[$key]);}
		PricingInputs::require(!$d['starts']||!$d['ends']||$d['starts']<=$d['ends'],'بازه تاریخ معکوس است.');
		foreach(['plans','coverage','conditions','documents'] as $section){
			foreach(self::rows($raw,$section) as $row){
				$key=Premium::key($row['key']??null);PricingInputs::require(!isset($d[$section][$key]),'شناسه تکراری است.');
				$r=['key'=>$key,'label'=>Cases::text($row['label']??'',150)];
				$r['help']=Cases::text($row['help']??'',1000,false);
				if($section==='plans'){$r['scope']=empty($row['scope'])?'':Premium::key($row['scope']);$r['available']=!empty($row['available']);}
				else{$r['plan']=$row['plan']??'';PricingInputs::require($r['plan']===''||isset($d['plans'][$r['plan']]),'شناسه طرح معتبر نیست.');}
				if($section==='coverage'){
					$r['category']=Cases::text($row['category']??'',100,false);$r['inclusion']=$row['inclusion']??'included';
					PricingInputs::require(in_array($r['inclusion'],['included','optional','excluded'],true),'نوع پوشش معتبر نیست.');
					foreach(['limit','person','event','aggregate','deductible','percent'] as $k){
						$v=trim(PersianDate::latin((string)($row[$k]??'')));if(!in_array($v,['','unlimited','na'],true)){Bills::number($v,$k==='percent'?10000:99999999999999);}$r[$k]=$v;
					}
				}
				if($section==='conditions'){
					$r['effect']=$row['effect']??'info';$r['field']=Cases::text($row['field']??'',48,false);$r['op']=$row['op']??'eq';$r['value']=Cases::text($row['value']??'',120,false);
					PricingInputs::require(in_array($r['effect'],['info','review','block_apply','block_quote'],true)&&in_array($r['op'],['eq','ne','ge','le'],true),'شرط معتبر نیست.');
				}
				if($section==='documents'){
					$r['stage']=$row['stage']??'issuance';$r['review_needed']=$row['review_needed']??true;
					PricingInputs::require(in_array($r['stage'],['quotation','issuance'],true)&&is_bool($r['review_needed']),'مرحله مدرک معتبر نیست.');
					$r['formats']=$row['formats']??'pdf,jpg,png';PricingInputs::require(in_array($r['formats'],['pdf','jpg','png','pdf,jpg,png'],true),'قالب مدرک معتبر نیست.');
					$r['required']=!empty($row['required']);$r['condition']=$row['condition']??'';PricingInputs::require(!$r['condition']||isset($d['conditions'][$r['condition']]),'شرط مدرک معتبر نیست.');
				}
				$d[$section][$key]=$r;
			}
		}
		return $d;
	}
	public static function publicParents(array $d):bool {
		foreach(['service'=>'qb_service','insurer'=>'qb_insurer'] as $k=>$type){$p=get_post($d[$k]);if(!$p||$p->post_type!==$type||$p->post_status!=='publish'||$p->post_password){return false;}}
		return (bool)get_post_meta($d['insurer'],'_qb_public',true);
	}
	public static function ready(array $d):array {
		PricingInputs::require(get_post_type($d['service'])==='qb_service'&&get_post_type($d['insurer'])==='qb_insurer','شرکت و خدمت را انتخاب کنید.');
		$d['company']=get_the_title($d['insurer']);$d['service_title']=get_the_title($d['service']);
		if($d['available']){PricingInputs::require($d['approved']&&$d['terms']!==''&&self::publicParents($d),'برای پذیرش درخواست، تأیید مدیر، شرایط و والدهای عمومی لازم است.');}
		PricingInputs::require(!$d['image']||wp_attachment_is_image($d['image']),'تصویر عمومی معتبر لازم است.');
		PricingInputs::require(!$d['adjust']||in_array($d['pricing'],['review','negotiated'],true),'تعدیل دستی برای این شیوه قیمت‌گذاری مجاز نیست.');
		PricingInputs::require(!$d['payment']||$d['pricing']!=='consult','مشاوره بدون قیمت با پرداخت سازگار نیست.');
		if($d['form']==='service'){$d['form_version']=(int)(Forms::available($d['service'])->published??0);}
		if($d['form']==='basic'){$d['form_version']=0;}
		$fields=[];
		if($d['form']!=='basic'){
			$v=Forms::version($d['form_version']);$f=Forms::get($v->form_id);
			PricingInputs::require(!$f->archived&&(int)$f->published===(int)$v->id&&(int)$v->service===$d['service']&&($f->active_service||$f->product_only),'فرم منتشرشده این خدمت لازم است.');
			foreach(json_decode($v->schema_json,true)['steps'] as $step){$fields+=array_column($step['fields'],null,'id');}
		}
		foreach($d['conditions'] as $r){
			if(!$r['field']){PricingInputs::require($r['effect']==='info'||$r['plan']!=='','شرط عملیاتی نیاز به ورودی یا طرح دارد.');continue;}
			$f=$fields[$r['field']]??[];PricingInputs::require(in_array($f['type']??'',['integer','boolean','check','radio','select'],true),'شرط به فیلد سازگار نیاز دارد.');
			if($f['type']==='integer'){PricingInputs::number($r['value'],0,true);}
			else{PricingInputs::require(in_array($r['op'],['eq','ne'],true)&&in_array($r['value'],isset($f['options'])&&$f['options']?array_keys($f['options']):['yes','no'],true),'مقدار شرط معتبر نیست.');}
		}
		if($d['pricing']==='tariff'&&$d['available']){foreach(array_keys($d['plans'])?:[''] as $plan){Products::tariff($d,$plan);}}
		return $d;
	}
	public static function evaluate(array $d,array $answers,string $plan):array {
		$result=[];foreach($d['conditions'] as $key=>$r){
			if($r['plan']&&$plan!==$r['plan']){continue;}
			if($r['field']){
				PricingInputs::require(isset($answers[$r['field']])&&$answers[$r['field']]!=='','پاسخ لازم برای ارزیابی شرایط در دسترس نیست.');
				$v=(string)$answers[$r['field']];$target=$r['value'];
				$match=match($r['op']){'eq'=>$v===$target,'ne'=>$v!==$target,'ge'=>PricingInputs::number($v,0,true)>=PricingInputs::number($target,0,true),'le'=>PricingInputs::number($v,0,true)<=PricingInputs::number($target,0,true)};
				if(!$match){continue;}
			}
			$result[$key]=$r['effect'];
		}return $result;
	}
}
