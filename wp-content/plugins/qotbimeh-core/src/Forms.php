<?php
namespace Qotbimeh\Core;

final class Forms {
	public static function tables(): array {
		$id='id bigint unsigned NOT NULL AUTO_INCREMENT';$pk='PRIMARY KEY  (id)';
		return array_map(fn($cols)=>implode(",\n",$cols),[
			'forms'=>[$id,'title varchar(160) NOT NULL','draft longtext NOT NULL','service bigint unsigned NOT NULL DEFAULT 0','active_service bigint unsigned DEFAULT NULL','published bigint unsigned NOT NULL DEFAULT 0','product_only tinyint NOT NULL DEFAULT 0','archived tinyint NOT NULL DEFAULT 0','revision bigint unsigned NOT NULL DEFAULT 1',$pk,'UNIQUE KEY active_service (active_service)'],
			'form_versions'=>[$id,'form_id bigint unsigned NOT NULL','schema_json longtext NOT NULL','service bigint unsigned NOT NULL','created datetime NOT NULL',$pk,'KEY form_id (form_id,id)'],
			'requests'=>[$id,'token char(36) NOT NULL','owner bigint unsigned NOT NULL','version_id bigint unsigned NOT NULL','product bigint unsigned NOT NULL DEFAULT 0','product_version bigint unsigned NOT NULL DEFAULT 0',"plan varchar(40) NOT NULL DEFAULT ''",'state varchar(16) NOT NULL','answers longtext NOT NULL','step int unsigned NOT NULL DEFAULT 0','revision bigint unsigned NOT NULL DEFAULT 1','case_id bigint unsigned DEFAULT NULL','updated datetime NOT NULL',$pk,'UNIQUE KEY token (token)','UNIQUE KEY case_id (case_id)','KEY owner (owner,state,id)','KEY updated (state,updated)'],
			'form_files'=>[$id,'request_id bigint unsigned NOT NULL','field_id varchar(48) NOT NULL','storage_key char(64) NOT NULL','filename varchar(220) NOT NULL','mime varchar(32) NOT NULL','bytes bigint unsigned NOT NULL','discarded tinyint NOT NULL DEFAULT 0',$pk,'UNIQUE KEY storage_key (storage_key)','KEY request_id (request_id,field_id)','KEY discarded (discarded,id)'],
			'corrections'=>[$id,'request_id bigint unsigned NOT NULL','field_id varchar(48) NOT NULL','instruction text NOT NULL','answer longtext NOT NULL','state varchar(12) NOT NULL','actor bigint unsigned NOT NULL','reviewer bigint unsigned DEFAULT NULL','created datetime NOT NULL','replied datetime DEFAULT NULL','reviewed datetime DEFAULT NULL',$pk,'KEY request_id (request_id,id)'],
		]);
	}
	public static function boot(): void {
		add_action('admin_menu',static function(){add_submenu_page('qb-operations','فرم‌های خدمات','فرم‌های خدمات','manage_options','qb-forms',[FormAdmin::class,'screen']);});
		add_action('admin_post_qb_forms',[FormAdmin::class,'save']);
		add_action('qb_security_cleanup',[FormRequests::class,'cleanup']);
	}
	public static function tx(callable $fn){
		static $depth=0;
		global $wpdb;
		if($depth){$savepoint='qb_nested_'.$depth;Cases::write($wpdb->query("SAVEPOINT $savepoint"));++$depth;
			try{$value=$fn();Cases::write($wpdb->query("RELEASE SAVEPOINT $savepoint"));return $value;}
			catch(\Throwable $e){$wpdb->query("ROLLBACK TO SAVEPOINT $savepoint");throw $e;}
			finally{--$depth;}
		}
		Cases::write($wpdb->query('START TRANSACTION'));++$depth;
		try{$result=$fn();Cases::write($wpdb->query('COMMIT'));return $result;}catch(\Throwable $e){$wpdb->query('ROLLBACK');throw $e;}finally{--$depth;}
	}
	public static function json($v): string {return json_encode($v,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);}
	public static function admin(): void {Cases::allowed(current_user_can('manage_options') && !Access::suspended(get_current_user_id()) && Schema::ready());}
	public static function get($id,$lock=false): object {
		$row=Cases::rows('SELECT * FROM %i WHERE id=%d'.($lock?' FOR UPDATE':''),Cases::table('forms'),$id)[0]??null;Cases::allowed($row);return $row;
	}
	public static function version($id): object {
		$row=Cases::rows('SELECT * FROM %i WHERE id=%d',Cases::table('form_versions'),$id)[0]??null;Cases::allowed($row);return $row;
	}
	public static function available($service): ?object {
		if(!$service || get_post_type($service)!=='qb_service' || get_post_status($service)!=='publish' || get_post($service)->post_password){return null;}
		return Cases::rows('SELECT * FROM %i WHERE active_service=%d AND archived=0',Cases::table('forms'),$service)[0]??null;
	}
	public static function change($op,$id,$revision,array $schema,$service): int {
		self::admin();
		return self::tx(static function() use($op,$id,$revision,$schema,$service){
			if($op==='new' || $op==='duplicate'){
				if($op==='duplicate'){$source=self::get($id);$schema=json_decode($source->draft,true);$schema['title']=mb_substr($schema['title'],0,150).' (رونوشت)';$service=$source->service;}else{$schema=FormSchema::initial();$service=0;}
				return Cases::insert('forms',['title'=>$schema['title'],'draft'=>self::json($schema),'service'=>$service]);
			}
			$row=self::get($id,true);Cases::allowed((int)$row->revision===$revision && !$row->archived);
			$data=['revision'=>$revision+1];
			if($op==='archive' || $op==='unpublish'){$data+=['active_service'=>null,'product_only'=>0,'archived'=>(int)($op==='archive')];}
			elseif(in_array($op,['save','publish','product_publish'],true)){
				$clean=FormSchema::clean($schema,$op!=='save');$json=self::json($clean);
				$data+=['title'=>$clean['title'],'draft'=>$json,'service'=>$service];
				if($op!=='save'){
					if(get_post_type($service)!=='qb_service'||get_post_status($service)!=='publish'||get_post($service)->post_password){FormSchema::fail('خدمت منتشرشده انتخاب کنید.');}
					$active=self::available($service);if($op==='publish' && $active && (int)$active->id!==$id){FormSchema::fail('ابتدا فرم فعال این خدمت را از انتشار خارج کنید.');}
					$data['published']=Cases::insert('form_versions',['form_id'=>$id,'schema_json'=>$json,'service'=>$service,'created'=>Cases::now()]);$data['active_service']=$op==='publish'?$service:null;$data['product_only']=(int)($op==='product_publish');
				}
			}else{Cases::allowed(false);}
			Cases::update('forms',$data,['id'=>$id]);Cases::write(Access::audit('form_'.$op));return $id;
		});
	}
}
