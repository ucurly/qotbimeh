<?php
namespace Qotbimeh\Core;

final class Tariffs {
	public static function tables():array {
		$id='id bigint unsigned NOT NULL AUTO_INCREMENT';$actor='actor bigint unsigned NOT NULL';$pk='PRIMARY KEY  (id)';
		return array_map(static fn($v)=>implode(",\n",$v),[
			'tariffs'=>[$id,'service bigint unsigned NOT NULL','scope varchar(40) NOT NULL','version int unsigned NOT NULL','revision int unsigned NOT NULL','title varchar(120) NOT NULL','starts date NOT NULL','ends date NOT NULL','state varchar(10) NOT NULL','rules longtext NOT NULL',$actor,'updated datetime NOT NULL',$pk,'UNIQUE KEY version (service,scope,version)','KEY effective (service,scope,state,starts,ends)'],
			'tariff_imports'=>[$id,'token char(36) NOT NULL','tariff bigint unsigned NOT NULL','sheet varchar(100) NOT NULL','digest char(64) NOT NULL','mapping text NOT NULL','row_count int unsigned NOT NULL',$actor,'created datetime NOT NULL',$pk,'UNIQUE KEY token (token)','KEY tariff (tariff,id)'],
			'premium_snapshots'=>[$id,'tariff bigint unsigned NOT NULL','bill bigint unsigned DEFAULT NULL','revision int unsigned NOT NULL','result longtext NOT NULL',$actor,'created datetime NOT NULL',$pk,'UNIQUE KEY bill (bill,revision)','KEY tariff (tariff,id)']
		]);
	}
	public static function day($s):string {
		if(!is_string($s)){Premium::fail('تاریخ معتبر لازم است.');}
		$s=PersianDate::latin(trim($s));
		if(str_contains($s,'/')){return PersianDate::iso($s);}
		if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$s,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])||(int)$m[1]<1900){Premium::fail('تاریخ معتبر لازم است.');}
		return $s;
	}
	private static function lockService($service):void{
		global $wpdb;
		$row=Cases::rows('SELECT post_status,post_password FROM %i WHERE ID=%d AND post_type=%s FOR UPDATE',$wpdb->posts,$service,'qb_service')[0]??null;
		if(!$row||$row->post_status!=='publish'||$row->post_password!==''){Premium::fail('خدمت منتشرشده معتبر لازم است.');}
	}
	public static function row(int $id,bool $lock=false):object {
		$row=Cases::rows('SELECT * FROM %i WHERE id=%d'.($lock?' FOR UPDATE':''),Cases::table('tariffs'),$id)[0]??null;
		if(!$row){Premium::fail('تعرفه یافت نشد.');}return $row;
	}
	public static function draft(array $data,array $rules,int $id=0,int $revision=0,array $import=[]):int {
		Forms::admin();$service=absint($data['service']??0);$scope=Premium::key($data['scope']??null);
		$title=Cases::text($data['title']??'',120);$starts=self::day($data['starts']??null);$ends=self::day($data['ends']??null);
		if($ends<$starts){Premium::fail('پایان قبل از شروع است.');}
		$valid=Premium::validate($rules);if($valid['errors']){Premium::fail('ردیف '.(array_key_first($valid['errors'])+1).' · '.reset($valid['errors']));}
		$rules=Forms::json($valid['rules']);$actor=get_current_user_id();
		return Forms::tx(static function()use($id,$revision,$service,$scope,$title,$starts,$ends,$rules,$actor,$import){
			self::lockService($service);$fields=compact('title','starts','ends','rules','actor')+['updated'=>Cases::now()];
			if($id){
				$row=self::row($id,true);Cases::allowed($row->state==='draft'&&(int)$row->revision===$revision && (int)$row->service===$service && $row->scope===$scope);
				Cases::update('tariffs',$fields+['revision'=>$revision+1],['id'=>$id]);
			}else{
				$last=Cases::rows('SELECT version FROM %i WHERE service=%d AND scope=%s ORDER BY version DESC LIMIT 1 FOR UPDATE',Cases::table('tariffs'),$service,$scope)[0]??null;
				$id=Cases::insert('tariffs',$fields+compact('service','scope')+['state'=>'draft','revision'=>1,'version'=>1+(int)($last->version??0)]);
			}
			if($import){Cases::insert('tariff_imports',$import+compact('actor')+['created'=>Cases::now(),'tariff'=>$id]);}
			Cases::write(Access::audit($import?'tariff_import':'tariff_draft',$id));return $id;
		});
	}
	public static function publish(int $id,int $revision,bool $enable):void {
		Forms::admin();
		Forms::tx(static function()use($id,$revision,$enable){
			$service=self::row($id)->service;self::lockService($service);
			$r=self::row($id,true);
			Cases::allowed((int)$r->revision===$revision && ($enable?in_array($r->state,['draft','inactive'],true):$r->state==='active'));
			if($enable && Cases::rows("SELECT id FROM %i WHERE service=%d AND scope=%s AND state='active' AND starts<=%s AND ends>=%s AND id<>%d LIMIT 1 FOR UPDATE",Cases::table('tariffs'),$service,$r->scope,$r->ends,$r->starts,$id)){
				Premium::fail('بازه زمانی با نسخه فعال تداخل دارد.');
			}
			Cases::update('tariffs',['state'=>$enable?'active':'inactive','revision'=>$revision+1,'actor'=>get_current_user_id(),'updated'=>Cases::now()],['id'=>$id]);
			Cases::write(Access::audit($enable?'tariff_activate':'tariff_retire',$id));
		});
	}
	public static function compute(object $r,array $inputs,string $day):array {
		$result=Premium::calculate(json_decode($r->rules,true,512,JSON_THROW_ON_ERROR),$inputs);
		return $result+['engine'=>1,'date'=>$day,'tariff'=>(int)$r->id,'version'=>(int)$r->version,'service'=>(int)$r->service,'scope'=>$r->scope,'title'=>$r->title,'starts'=>$r->starts,'ends'=>$r->ends];
	}
	/** Called inside the same transaction as the quote and its immutable line items. */
	public static function quoteResult(int $service,int $id,array $facts):array {
		self::lockService($service);$r=self::row($id,true);$day=current_datetime()->format('Y-m-d');
		Cases::allowed((int)$r->service===$service && $r->state==='active' && $r->starts<=$day && $day<=$r->ends);
		$result=self::compute($r,$facts,$day);if(!$result['eligible']||!$result['amount']){Premium::fail('این درخواست واجد شرایط صدور پیشنهاد مالی نیست.');}return $result;
	}
	public static function record(array $result,?int $bill=null):void {
		Cases::insert('premium_snapshots',['tariff'=>$result['tariff'],'bill'=>$bill,'revision'=>1,'result'=>Forms::json($result),'actor'=>get_current_user_id(),'created'=>Cases::now()]);
	}
}
