<?php
namespace Qotbimeh\Core;

final class Channels {
	public static function tables(): array {
		$id='id bigint unsigned NOT NULL AUTO_INCREMENT';$pk='PRIMARY KEY  (id)';
		return array_map(fn($a)=>implode(",\n",$a),[
			'connections'=>[$id,'provider varchar(20) NOT NULL','account varchar(100) NOT NULL','sender varchar(32) NOT NULL','secret text NOT NULL','created datetime NOT NULL',$pk,'KEY provider (provider,id)'],
			'templates'=>[$id,'event varchar(30) NOT NULL','definition text NOT NULL','actor bigint unsigned NOT NULL','created datetime NOT NULL',$pk,'KEY event (event,id)'],
			'dispatch'=>[$id,'event_key char(64) NOT NULL',"channel varchar(8) NOT NULL DEFAULT 'sms'",'connection bigint unsigned NOT NULL DEFAULT 0','case_id bigint unsigned NOT NULL DEFAULT 0',"status_code varchar(32) NOT NULL DEFAULT ''","masked varchar(24) NOT NULL DEFAULT ''",'event varchar(30) NOT NULL','owner bigint unsigned NOT NULL','version bigint unsigned NOT NULL','provider varchar(20) NOT NULL','state varchar(20) NOT NULL','attempts int NOT NULL DEFAULT 0','receipt varchar(96) NOT NULL DEFAULT \'\'','error varchar(24) NOT NULL DEFAULT \'\'','context text NOT NULL','created datetime NOT NULL','updated datetime NOT NULL','due datetime NOT NULL',$pk,'UNIQUE KEY event_key (event_key)','KEY queue (state,due)'],
		]);
	}
	public static function admin(): void {Cases::allowed(Schema::ready() && current_user_can('manage_options') && !Access::suspended(get_current_user_id()));}
	public static function provider($name): void {Cases::allowed(isset((SmsAdapters::NAMES)[$name]));}
	private static function key(): string {
		$key=base64_decode(defined('QB_PROVIDER_KEY')?QB_PROVIDER_KEY:(getenv('QB_PROVIDER_KEY')?:''),true);
		if(!function_exists('sodium_crypto_secretbox') || strlen((string)$key)!==32){throw new \RuntimeException('کلید رمزگذاری ارائه‌دهندگان روی میزبان تنظیم نشده است.');}
		return $key;
	}
	public static function config(int $id): array {
		$row=Cases::rows('SELECT * FROM %i WHERE id=%d',Cases::table('connections'),$id)[0]??null;
		if(!$row){throw new \RuntimeException('unconfigured');}
		$packed=base64_decode($row->secret,true);
		if ($packed===false || strlen($packed)<41){throw new \RuntimeException('credential_key');}
		$key=self::key();$plain=sodium_crypto_secretbox_open(substr($packed,24),substr($packed,0,24),$key);
		if($plain===false){throw new \RuntimeException('credential_key');}
		$data=json_decode($plain,true);
		if(!is_array($data)){$data=['account'=>$row->account,'secret'=>$plain];}
		$env=$data['secret']==='@environment';
		if($env){$data['secret']=getenv('QB_SMS_'.strtoupper($row->provider).'_SECRET')?:'';}
		if($data['secret']===''){throw new \RuntimeException('unconfigured');}
		return ['id'=>$id,'provider'=>$row->provider,'sender'=>$row->sender,'environment'=>$env]+$data;
	}
	public static function active($name): int {return (int)get_option('qb_active_'.$name,0);}
	public static function save($name,$secret,$account,$sender,$enabled): void {
		self::admin();self::provider($name);
		if(!$enabled && $secret===''){update_option('qb_active_'.$name,0,false);Access::audit('provider_disabled');return;}
		$previous=(int)get_option('qb_last_'.$name,0);
		if($previous && ($secret==='' || $name==='melli' && $account==='')){
			$old=self::config($previous);
			if($secret===''){$secret=$old['environment']?'@environment':$old['secret'];}
			if($account===''){$account=$old['account'];}
		}
		if ($secret==='@environment' && !getenv('QB_SMS_'.strtoupper($name).'_SECRET')){throw new \InvalidArgumentException('کلید سرویس روی میزبان تنظیم نشده است.');}
		if($secret==='' || strlen($secret)>512 || preg_match('/[\x00-\x20\x7f]/',$secret) || strlen($account)>100 || !preg_match('/^[+0-9]{0,20}$/D',$sender)){throw new \InvalidArgumentException('مشخصات اتصال معتبر نیست.');}
		if($enabled && in_array($name,['ippanel','faraz'],true) && !$sender){throw new \InvalidArgumentException('خط ارسال برای این سرویس الزامی است.');}
		if($name==='melli' && trim($account)===''){throw new \InvalidArgumentException('نام کاربری الزامی است.');}
		$key=self::key();$nonce=random_bytes(24);$cipher=base64_encode($nonce.sodium_crypto_secretbox(wp_json_encode(['secret'=>$secret,'account'=>$account]),$nonce,$key));
		$id=Cases::insert('connections',['provider'=>$name,'account'=>'','sender'=>$sender,'secret'=>$cipher,'created'=>Cases::now()]);
		update_option('qb_last_'.$name,$id,false);update_option('qb_active_'.$name,$enabled?$id:0,false);Access::audit('provider_configuration');
	}
	public static function boot(): void {
		add_filter('qb_otp_providers',static function($providers){$providers[]=new MessageOtp();return $providers;});
		add_action('qb_registration_complete',[Messages::class,'welcome']);
		add_action('qb_message_tick',[Messages::class,'work']);
		add_filter('cron_schedules',static function($v){$v['qb_minute']=['interval'=>60,'display'=>'هر دقیقه'];return $v;});
		add_action('show_user_profile',static function($user){
			if(!user_can($user,'qb_staff')){return;}wp_nonce_field('qb_staff_preferences','qb_staff_nonce');echo '<h2>اعلان‌های پرونده‌های من</h2>';
			foreach(['sms'=>'پیامک به شماره تأییدشده','email'=>'ایمیل'] as $key=>$label){echo '<label><input type="checkbox" name="qb_staff_channels[]" value="'.esc_attr($key).'" '.checked('1',get_user_meta($user->ID,'_qb_channel_'.$key,true),false).'> '.esc_html($label).'</label> ';}
		});
		add_action('personal_options_update',static function($id){
			if($id!=get_current_user_id()||Access::suspended($id)||!current_user_can('qb_staff')||!wp_verify_nonce(Portal::input('qb_staff_nonce'),'qb_staff_preferences')){return;}
			foreach(['sms','email'] as $key){update_user_meta($id,'_qb_channel_'.$key,in_array($key,(array)($_POST['qb_staff_channels']??[]),true)?'1':'0');}
		});
		add_action('init',static function(){if(Schema::ready() && !wp_next_scheduled('qb_message_tick')){wp_schedule_event(time()+60,'qb_minute','qb_message_tick');}});
		ChannelAdmin::boot();
	}
}
