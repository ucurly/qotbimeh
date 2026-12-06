<?php
namespace Qotbimeh\Core;

final class FormRequests {
	public static function start(int $service,string $token,int $product=0,int $version=0,string $plan=''): object {
		$id=Cases::actor();Cases::allowed(!Cases::staff() && wp_is_uuid($token,4));
		return Forms::tx(static function()use($id,$service,$token,$product,$version,$plan){
			Cases::rows('SELECT ID FROM %i WHERE ID=%d FOR UPDATE',$GLOBALS['wpdb']->users,$id);
			$existing=Cases::rows('SELECT id FROM %i WHERE token=%s',Cases::table('requests'),$token);
			if($existing){$r=self::owned($token);Cases::allowed((int)$r->product===$product&&(int)$r->product_version===$version&&$r->plan===$plan);return $r;}
			if($product){$d=Products::selection($product,$version,$plan);Cases::allowed($d['service']===$service&&$d['form_version']);$fv=$d['form_version'];}
			else{$form=Forms::available($service);Cases::allowed($form);$fv=$form->published;}
			$count=Cases::rows("SELECT COUNT(*) n FROM %i WHERE owner=%d AND state IN ('draft','review')",Cases::table('requests'),$id)[0]->n;
			if($count>=10){FormSchema::fail('ابتدا یکی از پیش‌نویس‌ها را تکمیل یا حذف کنید.');}
			Cases::insert('requests',['token'=>$token,'owner'=>$id,'version_id'=>$fv,'product'=>$product,'product_version'=>$version,'plan'=>$plan,'state'=>'draft','answers'=>'{}','updated'=>Cases::now()]);return self::owned($token);
		});
	}
	public static function owned($token,$lock=false): object {
		$id=Cases::actor();Cases::allowed(!Cases::staff());
		$r=Cases::rows('SELECT * FROM %i WHERE token=%s AND owner=%d'.($lock?' FOR UPDATE':''),Cases::table('requests'),$token,$id)[0]??null;Cases::allowed($r);return $r;
	}
	public static function files($id): array {
		$out=[];foreach(Cases::rows('SELECT * FROM %i WHERE request_id=%d AND discarded=0 ORDER BY id',Cases::table('form_files'),$id) as $f){$out[$f->field_id][]=$f;}return $out;
	}
	public static function fileNames($files): array {return array_map(fn($rows)=>array_column($rows,'filename'),$files);}
	public static function current($v,$request=null): bool {
		if(!empty($request->product)){try{$d=Products::selection($request->product,$request->product_version,$request->plan);$f=Forms::get($v->form_id);return $d['form_version']===(int)$v->id&&!$f->archived&&($f->active_service||$f->product_only)&&(int)$f->published===(int)$v->id;}catch(\DomainException $e){return false;}}$f=Forms::available($v->service);return $f && (int)$f->published===(int)$v->id;}
	private static function discard($r): void {
		Cases::update('form_files',['discarded'=>1],['request_id'=>$r->id]);Cases::update('requests',['state'=>'discarded','answers'=>'{}','updated'=>Cases::now()],['id'=>$r->id]);
	}
	public static function edit($token,int $revision,string $op,array $incoming,array $uploads,array $remove=[]): array {
		$blobs=[];
		try{return Forms::tx(static function()use($token,$revision,$op,$incoming,$uploads,$remove,&$blobs){
			$r=self::owned($token,true);Cases::allowed(in_array($r->state,['draft','review'],true) && (int)$r->revision===$revision);
			if($op==='discard'){self::discard($r);return [];}
			$v=Forms::version($r->version_id);if(!self::current($v,$r)){FormSchema::fail('نسخه فرم تغییر کرده است. یک درخواست تازه آغاز کنید.');}
			$schema=json_decode($v->schema_json,true);$old=json_decode($r->answers,true);$idx=(int)$r->step;
			$raw=$old;$displayed=[];
			foreach($schema['steps'] as $i=>$s){foreach($s['fields'] as $f){
				if($schema['mode']==='single'||$i===$idx){$displayed[$f['id']]=true;if($r->state!=='review'){$input=$incoming[$f['id']]??'';
					if($f['type']==='range'){
						$input=is_array($input)?array_intersect_key($input,['start'=>true,'end'=>true]):[];
						$input=array_filter($input,'is_string');
					}elseif(in_array($f['type'],FormSchema::MULTI,true)){
						$input=is_array($input)?array_values(array_slice(array_filter($input,'is_string'),0,61)):[];
					}elseif(!is_string($input)){$input='';}
					$raw[$f['id']]=$input;}}
			}}
			$files=self::files($r->id);
			foreach($files as $key=>$rows){
				if(!isset($displayed[$key]) || $r->state==='review'){continue;}
				foreach($rows as $item){if(in_array((string)$item->id,$remove,true)){Cases::update('form_files',['discarded'=>1],['id'=>$item->id,'request_id'=>$r->id]);}}
			}
			$files=self::files($r->id);$uploadErrors=[];$eval=FormSchema::evaluate($schema,$raw,self::fileNames($files));
			foreach($uploads as $key=>$list){
				if(!isset($displayed[$key],$eval['active'][$key])||$eval['active'][$key]['type']!=='file'){continue;}$f=$eval['active'][$key];
				foreach($list as $upload){
					if($upload['error']===UPLOAD_ERR_NO_FILE){continue;}
					try{
					if(count($files[$key]??[])>=$f['files'] || !MobileAuth::allow('private_upload',(string)$r->owner,30,3600)){FormSchema::fail('تعداد فایل یا دفعات ارسال بیش از حد مجاز است.');}
					try{[$name,$mime,$bytes,$tmp]=CaseDocuments::validate($upload,implode(',',$f['formats']));}
					catch(\RuntimeException $scanner){$uploadErrors[$key]=$scanner->getMessage();break;}
					$total=Cases::rows('SELECT COALESCE(SUM(bytes),0) n FROM %i WHERE request_id=%d',Cases::table('form_files'),$r->id)[0]->n;
					if($bytes>$f['mb']*MB_IN_BYTES || $bytes+$total>(int)apply_filters('qb_private_case_limit',64*MB_IN_BYTES)){FormSchema::fail('حجم فایل بیش از حد مجاز است.');}
					$store=PrivateStorage::backend();$blob=$store->put($tmp);$blobs[]=[$store,$blob];
					Cases::insert('form_files',['request_id'=>$r->id,'field_id'=>$key,'storage_key'=>$blob,'filename'=>$name,'mime'=>$mime,'bytes'=>$bytes]);$files=self::files($r->id);
					}catch(\InvalidArgumentException $invalid){$uploadErrors[$key]=$invalid->getMessage();break;}
				}
			}
			$all=$schema['mode']==='single';$check=$op==='next'?($all?null:[$idx]):[];
			$eval=FormSchema::evaluate($schema,$raw,self::fileNames($files),$check);
			$eval['errors']=$uploadErrors+$eval['errors'];
			foreach($files as $key=>$rows){if(!isset($eval['active'][$key])){Cases::update('form_files',['discarded'=>1],['request_id'=>$r->id,'field_id'=>$key]);}}
			$allowed=array_intersect_key($raw,$eval['active']);
			foreach($eval['active'] as $k=>$f){
				if(in_array($f['type'],['profile','file','info','heading'],true)){unset($allowed[$k]);}
				elseif(isset($allowed[$k]) && in_array($f['type'],FormSchema::MULTI,true)){
					$allowed[$k]=array_values(array_intersect((array)$allowed[$k],array_keys($f['options'])));
				}
			}
			if(strlen(Forms::json($allowed))>128000){FormSchema::fail('حجم پاسخ‌ها بیش از حد مجاز است.');}
			$steps=$eval['steps'];$position=array_search($idx,$steps,true);$state='draft';
			if($op==='prev' && $r->state!=='review'){$idx=$steps[max(0,(int)$position-1)]??0;}
			if($op==='next' && !$eval['errors']){
				if($all || !isset($steps[$position+1])){
					$eval=FormSchema::evaluate($schema,$raw,self::fileNames($files));if(!$eval['errors']){$state='review';}
					else{foreach($schema['steps'] as $i=>$s){if(array_intersect(array_column($s['fields'],'id'),array_keys($eval['errors']))){$idx=$i;break;}}}
				}else{$idx=$steps[$position+1];}
			}
			Cases::update('requests',['answers'=>Forms::json($allowed),'step'=>$idx,'state'=>$state,'revision'=>$revision+1,'updated'=>Cases::now()],['id'=>$r->id]);
			return $eval['errors'];
		});}catch(\Throwable $e){foreach($blobs as [$store,$key]){$store->discard($key);}throw $e;}
	}
	public static function submit($token,int $revision): string {
		$r=self::owned($token);$v=Forms::version($r->version_id);$schema=json_decode($v->schema_json,true);
		if($r->state==='submitted'){return Cases::rows('SELECT ref FROM %i WHERE id=%d',Cases::table('cases'),$r->case_id)[0]->ref;}
		Cases::allowed($r->state==='review');
		return Cases::mutate('','create',['token'=>$token,'service'=>$v->service,'title'=>$schema['title'],'body'=>'درخواست ثبت‌شده از طریق فرم مشاوره.'],[],static function($case)use($token,$revision,$schema,$v){
			$locked=self::owned($token,true);$form=Forms::get($v->form_id,true);
			Cases::allowed((int)$locked->revision===$revision && $locked->state==='review' && (int)$form->published===(int)$v->id && ($locked->product?self::current($v,$locked):(int)$form->active_service===(int)$v->service));
			$files=self::files($locked->id);$eval=FormSchema::evaluate($schema,json_decode($locked->answers,true),self::fileNames($files));
			if($eval['errors']){FormSchema::fail('پاسخ‌ها نیاز به بازبینی دارند.');}
			if($locked->product){Products::attach($case,$locked->product,$locked->product_version,$locked->plan,$v->id,$eval['answers']);}
			foreach($files as $field=>$rows){$f=$eval['active'][$field]??null;Cases::allowed($f && $f['type']==='file');
				foreach($rows as $file){
					$doc=Cases::insert('documents',['case_id'=>$case->id,'title'=>$f['label'],'instructions'=>$f['description'],'required'=>(int)$f['required'],'formats'=>implode(',',$f['formats']),'file_limit'=>$f['mb']*MB_IN_BYTES,'visibility'=>'request','state'=>'submitted','revision'=>1,'reason'=>'']);
					Cases::insert('versions',['document'=>$doc,'revision'=>1,'storage_key'=>$file->storage_key,'filename'=>$file->filename,'mime'=>$file->mime,'bytes'=>$file->bytes,'state'=>'submitted','reason'=>'','actor'=>$locked->owner,'created'=>Cases::now()]);
					Cases::write($GLOBALS['wpdb']->delete(Cases::table('form_files'),['id'=>$file->id]));
				}
			}
			Cases::update('requests',['case_id'=>$case->id,'state'=>'submitted','answers'=>Forms::json($eval['answers']),'updated'=>Cases::now()],['id'=>$locked->id]);Cases::write(Access::audit('form_submitted',$locked->owner,'ok',null,$case->ref));
		});
	}
	public static function submission($case): ?object {
		$case=Cases::one($case->ref);return Cases::rows('SELECT * FROM %i WHERE case_id=%d',Cases::table('requests'),$case->id)[0]??null;
	}
	public static function display($field,$value): string {
		if($field['type']==='date'){return PersianDate::date($value);}
		if($field['type']==='range'){return PersianDate::date($value['start']).' — '.PersianDate::date($value['end']);}
		$labels=in_array($field['type'],['boolean','check'],true)?['yes'=>'بله','no'=>'خیر']:$field['options'];
		return implode('، ',array_map(static fn($v)=>$labels[$v]??$v,(array)$value));
	}
	public static function viewData($case): array {
		$r=self::submission($case);if(!$r){return [];}
		$v=Forms::version($r->version_id);$schema=json_decode($v->schema_json,true);$fields=[];
		foreach($schema['steps'] as $s){foreach($s['fields'] as $f){$fields[$f['id']]=$f;}}
		$original=json_decode($r->answers,true);$effective=$original;
		$rows=Cases::rows('SELECT * FROM %i WHERE request_id=%d ORDER BY id',Cases::table('corrections'),$r->id);
		foreach($rows as $item){if($item->state==='approved'){$effective[$item->field_id]=json_decode($item->answer,true);}}
		return compact('r','v','schema','fields','original','effective','rows');
	}
	public static function correct($case,$op): void {
		Forms::tx(static function()use($case,$op){
			$case=Cases::one($case->ref,true);$data=self::viewData($case);Cases::allowed($data);
			$field=Portal::input('field');$f=$data['fields'][$field]??null;
			Cases::allowed($f && isset($data['original'][$field]) && !in_array($f['type'],['file','profile','info','heading'],true));
			if($op==='correct_request'){
				Cases::allowed(Cases::staff());foreach($data['rows'] as $row){Cases::allowed($row->state==='approved');}
				Cases::insert('corrections',['request_id'=>$data['r']->id,'field_id'=>$field,'instruction'=>Cases::text(Portal::input('reason'),800),'answer'=>'null','state'=>'requested','actor'=>get_current_user_id(),'created'=>Cases::now()]);
			}else{
				$row=Cases::rows('SELECT * FROM %i WHERE id=%d AND request_id=%d AND field_id=%s',Cases::table('corrections'),absint(Portal::input('correction')),$data['r']->id,$field)[0]??null;Cases::allowed($row);
				if($op==='correct_approve'){Cases::allowed(Cases::staff() && $row->state==='replied');if($link=Products::binding($case->id)){
						$d=Products::version($link->version);$evaluation=ProductConfig::evaluate($d,[$field=>json_decode($row->answer,true)]+$data['effective'],$link->plan);
						foreach($d['documents'] as $doc){$cond=$doc['condition'];if($cond&&isset($evaluation[$cond])!==isset(json_decode($link->evaluation,true)[$cond])){FormSchema::fail('اصلاح به مجموعه مدارک دیگری نیاز دارد. درخواست جدید ثبت کنید.');}}
						Cases::update('product_cases',['reviewer'=>0,'evaluation'=>Forms::json($evaluation)],['case_id'=>$case->id]);
					}$changes=['state'=>'approved','reviewed'=>Cases::now(),'reviewer'=>get_current_user_id()];}
				else{
					Cases::allowed(!Cases::staff() && $row->state==='requested');$input=wp_unslash($_POST['answers'][$field]??'');
					if($input==='' || $input===[]){FormSchema::fail('پاسخ اصلاحی را وارد کنید.');}
					$answer=FormSchema::value($f,$input);
					// A correction cannot invalidate another answer, visibility or file requirement.
					foreach($data['schema']['steps'] as $s){foreach(array_merge([$s],$s['fields']) as $item){foreach(['when','requireIf'] as $key){
						$rule=$item[$key]??[];if(FormSchema::matches($rule,$data['effective'])!==FormSchema::matches($rule,[$field=>$answer]+$data['effective'])){FormSchema::fail('این تغییر مسیر درخواست را عوض می‌کند. با کارشناس هماهنگ کنید.');}
					}}}
					$changes=['state'=>'replied','answer'=>Forms::json($answer),'replied'=>Cases::now()];
				}Cases::update('corrections',$changes,['id'=>$row->id]);
			}
			Cases::write(Access::audit($op,$case->customer,'ok',null,$case->ref));
			if(Cases::staff()){Cases::notice($case,'correction',$case->customer);}
		});
	}
	public static function cleanup(): void {
		foreach(Cases::rows("SELECT id FROM %i WHERE state IN ('draft','review') AND updated<UTC_TIMESTAMP()-INTERVAL 30 DAY LIMIT 50",Cases::table('requests')) as $row){
			Forms::tx(static function()use($row){$r=Cases::rows("SELECT * FROM %i WHERE id=%d AND state IN ('draft','review') AND updated<UTC_TIMESTAMP()-INTERVAL 30 DAY FOR UPDATE",Cases::table('requests'),$row->id)[0]??null;if($r){self::discard($r);}});
		}
		foreach(Cases::rows('SELECT id FROM %i WHERE discarded=1 LIMIT 100',Cases::table('form_files')) as $item){try{Forms::tx(static function()use($item){$f=Cases::rows('SELECT * FROM %i WHERE id=%d AND discarded=1 FOR UPDATE',Cases::table('form_files'),$item->id)[0]??null;if($f){PrivateStorage::backend()->discard($f->storage_key);Cases::write($GLOBALS['wpdb']->delete(Cases::table('form_files'),['id'=>$f->id]));}});}catch(\RuntimeException $e){continue;}}
	}
}
