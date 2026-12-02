<?php
namespace Qotbimeh\Core;

final class FormSchema {
	public const TYPES=['text'=>'متن کوتاه','long'=>'متن بلند','integer'=>'عدد صحیح','decimal'=>'عدد اعشاری','email'=>'ایمیل','mobile'=>'موبایل','tel'=>'تلفن','select'=>'فهرست انتخاب','multi'=>'چند انتخاب','radio'=>'گزینه تکی','check'=>'تأیید','checks'=>'گروه انتخاب','boolean'=>'بله یا خیر','date'=>'تاریخ شمسی','range'=>'بازه تاریخ','file'=>'مدرک خصوصی','info'=>'راهنما','heading'=>'عنوان بخش','profile'=>'مشخصات تأییدشده'];
	public const CHOICES=['select','multi','radio','checks'];
	public const MULTI=['multi','checks'];
	public static function initial(): array {
		return ['title'=>'فرم جدید','description'=>'','instructions'=>'','mode'=>'steps','behavior'=>'case','steps'=>[['id'=>'step_start','label'=>'اطلاعات درخواست','description'=>'','fields'=>[]]]];
	}
	public static function fail(string $msg): never {throw new \InvalidArgumentException($msg);}
	private static function text($v,int $limit,bool $required=false): string {
		if (!is_string($v) || mb_strlen($v)>$limit || ($required && trim($v)==='') || wp_strip_all_tags($v)!==$v) {self::fail('متن یا طول فیلد معتبر نیست.');} return trim($v);
	}
	private static function id($id): string {
		if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{0,47}$/D',$id)) {self::fail('شناسه معتبر نیست.');}return $id;
	}
	private static function rules($rule,array $prior): array {
		if (!$rule) {return [];}
		if (!is_array($rule) || !in_array($rule['mode']??'', ['all','any'],true) || !is_array($rule['items']??null) || count($rule['items'])>6 || !$rule['items']) {self::fail('گروه شرط معتبر نیست.');}
		$out=[];foreach ($rule['items'] as $r) {
			$id=self::id($r['field']??'');$source=$prior[$id]??null;$op=$r['op']??'';
			if (!$source || !in_array($source['type'],array_merge(self::CHOICES,['boolean','check','text']),true) || !in_array($op,['eq','ne'],true)) {self::fail('شرط باید به یک فیلد انتخابی یا متنی پیشین اشاره کند.');}
			$value=self::text($r['value']??'',160,true);
			if (in_array($source['type'],self::CHOICES,true) && !isset($source['options'][$value]) || in_array($source['type'],['boolean','check'],true) && !in_array($value,['yes','no'],true)) {self::fail('مقدار شرط در گزینه‌های فیلد نیست.');}
			$out[]=['field'=>$id,'op'=>$op,'value'=>$value];
		}return ['mode'=>$rule['mode'],'items'=>$out];
	}
	public static function clean(array $raw,bool $publish=false): array {
		$result=['title'=>self::text($raw['title']??'',160,true),'description'=>self::text($raw['description']??'',1000),'instructions'=>self::text($raw['instructions']??'',2000)];
		if (!in_array($raw['mode']??'',['single','steps'],true) || ($raw['behavior']??'')!=='case' || !is_array($raw['steps']??null) || !$raw['steps'] || count($raw['steps'])>12) {self::fail('تنظیمات فرم معتبر نیست.');}
		$result+=['mode'=>$raw['mode'],'behavior'=>'case','steps'=>[]];$prior=[];$ids=[];
		foreach ($raw['steps'] as $s) {
			$id=self::id($s['id']??'');if(isset($ids[$id])){self::fail('شناسه تکراری است.');}$ids[$id]=1;
			$step=['id'=>$id,'label'=>self::text($s['label']??'',160,true),'description'=>self::text($s['description']??'',1000),'when'=>self::rules($s['when']??[],$prior),'fields'=>[]];
			if (!is_array($s['fields']??null)) {self::fail('فهرست فیلد معتبر نیست.');}
			foreach ($s['fields'] as $f) {
				$id=self::id($f['id']??'');$type=$f['type']??'';
				if (!is_string($type) || !isset(self::TYPES[$type]) || isset($ids[$id]) || count($prior)>=80) {self::fail('نوع، تعداد یا شناسه فیلد معتبر نیست.');}$ids[$id]=1;
				$field=['id'=>$id,'type'=>$type,'label'=>self::text($f['label']??'',160,true),'description'=>self::text($f['description']??'',1000),'placeholder'=>self::text($f['placeholder']??'',120),'error'=>self::text($f['error']??'',200),'required'=>!empty($f['required']),'half'=>!empty($f['half']),'when'=>self::rules($f['when']??[],$prior),'requireIf'=>self::rules($f['requireIf']??[],$prior),'default'=>self::text($f['default']??'',200)];
				$field['options']=[];
				if (in_array($type,self::CHOICES,true)) {
					if (!is_array($f['options']??null) || !$f['options'] || count($f['options'])>60) {self::fail('گزینه‌های انتخاب را تعیین کنید.');}
					foreach($f['options'] as $key=>$label){$field['options'][self::id($key)]=self::text($label,160,true);}
				}
				foreach(['min','max','minLength','maxLength'] as $k){
					$n=$f[$k]??''; if($n!=='' && (!is_numeric($n) || !is_finite((float)$n) || str_contains($k,'Length') && (!ctype_digit((string)$n) || $n>8000))) {self::fail('حد فیلد معتبر نیست.');}
					$field[$k]=$n===''?'':(string)$n;
				}
				foreach([['min','max'],['minLength','maxLength']] as [$a,$b]){if($field[$a]!=='' && $field[$b]!=='' && (float)$field[$a]>(float)$field[$b]){self::fail('حداقل از حداکثر بیشتر است.');}}
				$field['profile']=in_array($f['profile']??'',['first_name','last_name','mobile'],true)?$f['profile']:'mobile';
				$field['formats']=array_values(array_intersect(array_keys(CaseDocuments::TYPES),(array)($f['formats']??array_keys(CaseDocuments::TYPES))));
				$field['files']=(int)($f['files']??1);$field['mb']=(int)($f['mb']??4);
				if($type==='file' && (!$field['formats'] || $field['files']<1 || $field['files']>4 || $field['mb']<1 || $field['mb']>8)){self::fail('محدوده فایل معتبر نیست.');}
				if($field['default']!==''){
					if(in_array($type,['file','range','profile','info','heading','multi','checks'],true)){self::fail('این نوع فیلد مقدار پیش‌فرض ندارد.');}
					self::value($field,$field['default']);
				}
				$prior[$id]=$field;$step['fields'][]=$field;
			}$result['steps'][]=$step;
		}if($publish && !$prior){self::fail('فرم خالی قابل انتشار نیست.');}return $result;
	}
	public static function matches(array $rule,array $answers): bool {
		if(!$rule){return true;}$hits=[];
		foreach($rule['items'] as $r){$present=array_key_exists($r['field'],$answers);$equal=in_array($r['value'],(array)($answers[$r['field']]??[]),true);$hits[]=$present && ($r['op']==='eq'?$equal:!$equal);}
		return $rule['mode']==='all'?!in_array(false,$hits,true):in_array(true,$hits,true);
	}
	public static function evaluate(array $schema,array $raw,array $files=[],?array $validateSteps=null,array $profileSnapshot=[]): array {
		$answers=[];$errors=[];$active=[];$steps=[];
		foreach($schema['steps'] as $idx=>$s){
			if(!self::matches($s['when'],$answers)){continue;}$steps[]=$idx;
			foreach($s['fields'] as $f){$id=$f['id'];$t=$f['type'];if(!self::matches($f['when'],$answers)){continue;}$active[$id]=$f;
				if(in_array($t,['heading','info'],true)){continue;}
				$value=$t==='file'?($files[$id]??[]):($raw[$id]??'');
				if($t==='profile'){$u=wp_get_current_user();$value=$profileSnapshot[$id]??($f['profile']==='mobile'?(MobileAuth::identity($u->ID)->mobile??''):$u->{$f['profile']});}
				try{
					if(is_string($value)){$value=trim($value);}
					if($value==='' || $value===[] || $value===null || $t==='range' && is_array($value) && empty($value['start']) && empty($value['end'])){if($f['required'] || $f['requireIf'] && self::matches($f['requireIf'],$answers)){self::fail('تکمیل این فیلد الزامی است.');}continue;}
					$answers[$id]=self::value($f,$value);
				}catch(\InvalidArgumentException $e){if($validateSteps===null || in_array($idx,$validateSteps,true)){$errors[$id]=$f['error']?:$e->getMessage();}}
			}
		}return compact('answers','errors','active','steps');
	}
	public static function value(array $f,$v){
		$t=$f['type'];
		if($t==='file'){return array_values($v);}
		if(in_array($t,self::MULTI,true)){if(!is_array($v) || count($v)>60){self::fail('انتخاب معتبر نیست.');}foreach($v as $x){if(!is_string($x)||!isset($f['options'][$x])){self::fail('انتخاب معتبر نیست.');}} return array_values(array_unique($v));}
		if($t==='range'){if(!is_array($v) || !is_string($v['start']??null) || !is_string($v['end']??null)){self::fail('بازه تاریخ معتبر نیست.');}$a=PersianDate::iso($v['start']??'');$b=PersianDate::iso($v['end']??'');if($a>$b){self::fail('پایان بازه پیش از آغاز است.');}return ['start'=>$a,'end'=>$b];}
		if(!is_string($v) || trim($v)==='' || ($t==='check' && $v!=='yes')){self::fail('مقدار معتبر نیست.');}$v=trim($v);
		if(mb_strlen($v)>($f['maxLength']!==''?(int)$f['maxLength']:8000) || mb_strlen($v)<(int)$f['minLength']){self::fail('طول مقدار معتبر نیست.');}
		if(in_array($t,['select','radio'],true) && !isset($f['options'][$v]) || in_array($t,['boolean','check'],true) && !in_array($v,['yes','no'],true)){self::fail('گزینه معتبر نیست.');}
		if($t==='integer'||$t==='decimal'){$v=str_replace('٫','.',PersianDate::latin($v));if(!preg_match($t==='integer'?'/^-?\d{1,15}$/D':'/^-?\d{1,15}(?:\.\d{1,8})?$/D',$v) || $f['min']!=='' && $v<$f['min'] || $f['max']!=='' && $v>$f['max']){self::fail('عدد در بازه مجاز وارد کنید.');}}
		if($t==='mobile' && !($v=MobileAuth::normalize($v))){self::fail('موبایل معتبر وارد کنید.');}
		if($t==='tel' && !preg_match('/^\+?[0-9 ()-]{5,24}$/D',$v=PersianDate::latin($v))){self::fail('تلفن معتبر وارد کنید.');}
		if($t==='email' && !is_email($v)){self::fail('ایمیل معتبر وارد کنید.');}
		if($t==='date'){return PersianDate::iso($v);}
		return $v;
	}
}
