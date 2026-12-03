<?php
namespace Qotbimeh\Core;

final class SetupAdmin {
	private const STEPS=[1=>'معرفی نصب',2=>'سلامت محیط',3=>'صفحه‌ها و مسیرها',4=>'هویت بصری',5=>'اطلاعات تماس',6=>'ناوبری و پایین صفحه',7=>'پیامک و احراز هویت',8=>'پرداخت',9=>'امنیت و نگهداری',10=>'جمع‌بندی'];
	private const STATES=['ok'=>'آماده','draft'=>'پیش‌نویس؛ نیازمند تأیید سردبیر','missing'=>'صفحه موجود نیست','conflict'=>'تداخل نامک؛ صفحه موجود را بررسی کنید','trash'=>'در زباله‌دان','private'=>'انتشار یا دسترسی را بررسی کنید','template'=>'قالب صفحه را بررسی کنید'];
	private static function allowed():bool{return current_user_can('manage_options')&&!Access::suspended(get_current_user_id());}
	private static function guard():void{if(!self::allowed()){wp_die('دسترسی مجاز نیست.','',['response'=>403]);}}
	public static function link($step=0):string{return add_query_arg(array_filter(['page'=>'qb-setup','step'=>$step]),admin_url('options-general.php'));}
	public static function boot():void{
		add_action('admin_menu',static function(){add_options_page('راه‌اندازی قطبیمه','راه‌اندازی قطبیمه','manage_options','qb-setup',[self::class,'screen']);});
		add_action('admin_enqueue_scripts',static function($screen){
			if($screen==='settings_page_qb-setup'){if(Provisioning::compatible()){wp_enqueue_style('qb-setup-font',get_template_directory_uri().'/assets/setup-font.css',[],'0.8.0');}wp_enqueue_style('qb-setup',plugins_url('../assets/setup.css',__FILE__),[],'0.8.0');}
		});
		add_action('admin_post_qb_setup',[self::class,'save']);
		add_action('admin_notices',static function(){
			if(self::allowed()&&!get_option('qb_setup_completed')&&($_GET['page']??'')!=='qb-setup'){echo '<div class="notice notice-info"><p><a href="'.esc_url(self::link()).'">ادامه راه‌اندازی قطبیمه</a></p></div>';}
		});
		add_filter('site_status_tests',static function($tests){
			if(!self::allowed()){return $tests;}
			$tests['direct']['qb_site']=['label'=>'پیکربندی قطبیمه','test'=>static function(){
				self::guard();$ok=!in_array(false,self::checks(),true);
				return ['label'=>$ok?'بررسی‌های پیکربندی قطبیمه انجام شد':'پیکربندی قطبیمه نیازمند بررسی است','status'=>$ok?'good':'recommended','badge'=>['label'=>'قطبیمه','color'=>'blue'],'description'=>'<p>وضعیت نصب و اتصال‌ها در راه‌اندازی نمایش داده می‌شود.</p>','actions'=>'<a href="'.esc_url(self::link(2)).'">بررسی محیط</a>','test'=>'qb_site'];
			}];return $tests;
		});
	}
	private static function checks():array{
		global $wpdb;
		try{PrivateStorage::backend();$private=true;}catch(\Throwable $e){$private=false;}
		$engine=$wpdb->get_var("SELECT SUPPORT FROM information_schema.ENGINES WHERE ENGINE='InnoDB'");
		$key=defined('QB_PROVIDER_KEY')?QB_PROVIDER_KEY:getenv('QB_PROVIDER_KEY');
		$commercial=false;
		if(Schema::ready()){foreach(Cases::rows('SELECT id FROM %i WHERE test_mode=0 AND enabled=1 LIMIT 100',Cases::table('gateways')) as $g){try{PaymentConnections::get($g->id,true);$commercial=true;break;}catch(\Throwable $e){continue;}}}
		$rules=get_option('rewrite_rules',[]);$paths=implode('|',Portal::ROUTES);
		return ['وردپرس ۶٫۹ یا جدیدتر'=>version_compare(get_bloginfo('version'),'6.9','>='),'PHP 8.3+'=>PHP_VERSION_ID>=80300,'نسخه پایگاه داده'=>version_compare($wpdb->db_version(),str_contains($wpdb->db_server_info(),'MariaDB')?'10.6':'8.0','>='),'InnoDB'=>in_array($engine,['DEFAULT','YES'],true),
			'Intl / Sodium / mbstring / fileinfo'=>extension_loaded('intl')&&extension_loaded('sodium')&&extension_loaded('mbstring')&&extension_loaded('fileinfo'),
			'HTTPS'=>is_ssl(),'منطقه زمانی تهران'=>wp_timezone_string()==='Asia/Tehran','ساختار پایگاه داده'=>Schema::ready(),'سازگاری پوسته'=>Provisioning::compatible(),
			'نگاشت صفحه‌های الزامی'=>!array_diff(array_map([Provisioning::class,'state'],array_diff(array_keys(Destinations::PAGES),['refund-policy'])),['ok','draft']),
			'مسیر حساب (پیوند ساده یا بازنویسی)'=>!get_option('permalink_structure')||isset($rules["^account/($paths)/?$"]),
			'فضای خصوصی و مجوز مسیر'=> $private,'اتصال اسکنر (نیازمند آزمون مستقل)'=>has_filter('qb_scan_private_upload')!==false,
			'زمان‌بندی و اجرای اخیر صف'=>wp_next_scheduled('qb_message_tick') && time()-(int)get_option('qb_last_worker')<300,
			'پیکربندی ارسال رمز واقعی'=>get_option('qb_otp_provider')!=='local-harness'&&Delivery::ready(),'کلید محافظت از اطلاعات اتصال'=>strlen((string)base64_decode((string)$key,true))===32,
			'اتصال فعال درگاه تجاری'=>$commercial];
	}
	private static function form($op,$step,$key=''):void{
		echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="qb_setup">';
		foreach(['op'=>$op,'step'=>$step,'key'=>$key] as $n=>$v){echo '<input type="hidden" name="'.esc_attr($n).'" value="'.esc_attr($v).'">';}
		wp_nonce_field('qb_setup|'.$op.'|'.$key);
	}
	public static function save():void{
		self::guard();$op=sanitize_key($_POST['op']??'');$key=sanitize_key($_POST['key']??'');check_admin_referer('qb_setup|'.$op.'|'.$key);
		$step=min(10,max(1,absint($_POST['step']??1)));$ok=true;
		if($op==='next'){update_user_meta(get_current_user_id(),'qb_setup_step',$step);}
		elseif($op==='finish'){update_option('qb_setup_completed',time());update_user_meta(get_current_user_id(),'qb_setup_step',10);}
		elseif($op==='category' && in_array($key,['education','news'],true)){
			$id=absint($_POST['page_id']??0);$ok=!$id||term_exists($id,'category');if($ok){update_option('qb_category_'.$key,$id);}
		}elseif(isset(Destinations::PAGES[$key]) && Provisioning::compatible()){
			$id=Destinations::page($key);
			if($op==='map'){$ok=Provisioning::map($key,absint($_POST['page_id']??0));}
			elseif($op==='repair'&&Provisioning::state($key)==='missing'){Provisioning::run($key);$ok=Provisioning::state($key)!=='missing';}
			elseif($op==='restore'&&$id&&get_post_status($id)==='trash'&&current_user_can('edit_post',$id)){$ok=(bool)wp_untrash_post($id);}
			elseif($op==='template'&&$id&&current_user_can('edit_post',$id)&&Provisioning::state($key)==='template'){update_post_meta($id,'_wp_page_template',Provisioning::template($key));}
			else{$ok=false;}
		}else{$ok=false;}
		wp_safe_redirect(add_query_arg('saved',$ok?'yes':'no',self::link($step)),303);exit;
	}
	private static function registry():void{
		foreach(Destinations::PAGES as $key=>$label){
			$id=Destinations::page($key);$state=Provisioning::state($key);
			echo '<section><h3>'.esc_html($label.($key==='refund-policy'?' (اختیاری)':'')).'</h3><p>'.esc_html(self::STATES[$state]).'</p>';
			if($id && get_post($id)){edit_post_link('ویرایش صفحه','', '',$id);$url=Destinations::url($key);if($url){echo ' · <a href="'.esc_url($url).'">مشاهده</a>';}}
			$ops=['missing'=>['repair','ساخت صفحه'],'trash'=>['restore','بازیابی از زباله‌دان'],'template'=>['template','اعمال قالب پیشنهادی']];
			if(isset($ops[$state])){[$op,$title]=$ops[$state];self::form($op,3,$key);submit_button($title,'secondary','submit',false);echo '</form>';}
			echo '<details><summary>اتصال به صفحه موجود</summary>';self::form('map',3,$key);
			echo '<label>شناسه صفحه <input type="number" min="1" name="page_id" required></label> ';submit_button('ثبت نگاشت','secondary','submit',false);echo '</form></details></section>';
		}
		foreach(['education'=>'مقالات آموزشی','news'=>'اخبار و اطلاعیه‌ها'] as $key=>$label){self::form('category',3,$key);echo '<label>'.esc_html($label).' ';wp_dropdown_categories(['name'=>'page_id','hide_empty'=>false,'show_option_none'=>'بدون دسته','option_none_value'=>0,'selected'=>get_option('qb_category_'.$key)]);echo '</label> ';submit_button('ثبت دسته','secondary','submit',false);echo '</form>';}
		echo '<details><summary>مسیرهای پویا و محافظت‌شده</summary><ul>';
		foreach(array_diff(Destinations::ids(),array_keys(Destinations::PAGES)) as $key){$url=Destinations::url($key);echo '<li><code>'.esc_html($key).'</code> ';if($url){echo '<a href="'.esc_url($url).'">باز کردن</a>';}else{echo 'وابسته به محتوا یا زمینه درخواست';}echo '</li>';}echo '</ul></details>';
	}
	public static function screen():void{
		self::guard();$step=min(10,max(1,absint($_GET['step']??get_user_meta(get_current_user_id(),'qb_setup_step',true))));$done=get_option('qb_setup_completed');
		echo '<div class="wrap qb-setup" dir="rtl"><h1>راه‌اندازی قطبیمه</h1><p>مرحله '.esc_html(number_format_i18n($step)).' از ۱۰</p><progress max="10" value="'.esc_attr($step).'"></progress><nav aria-label="مراحل">';
		foreach(self::STEPS as $i=>$label){echo '<a '.($step===$i?'aria-current="step"':'').' href="'.esc_url(self::link($i)).'">'.esc_html($label).'</a> ';}echo '</nav><h2>'.esc_html(self::STEPS[$step]).'</h2>';
		if(isset($_GET['saved'])){echo '<p role="status">'.(($_GET['saved']==='yes')?'تغییر ثبت شد.':'عملیات انجام نشد. وضعیت، قالب و شناسه صفحه را بررسی کنید.').'</p>';}
		if($step===3){self::registry();}
		elseif(in_array($step,[2,9,10],true)){
			echo '<p>زمان بررسی: '.esc_html((class_exists('IntlDateFormatter')?PersianDate::stamp(gmdate('Y-m-d H:i:s')):'نمایش تاریخ نیازمند Intl است')).'</p>';
			foreach(self::checks() as $label=>$ok){echo '<p><strong>'.esc_html($label).'</strong> · '.($ok?'پیکربندی شناسایی شد':'نیازمند بررسی').'</p>';}
			if($step===10){echo '<p>وضعیت نصب: '.(Provisioning::compatible()&&Schema::ready()?'اجزای سازگار نصب شده‌اند.':'بررسی اجزا لازم است.').'</p><p>آمادگی محیط آزمایشی: مسیرهای دارای هشدار را بررسی و سناریوهای عملیاتی را اجرا کنید. تأیید زنده پیامک، پرداخت، استرداد و آمادگی تولید مستلزم آزمون مستقل است.</p>';}
			echo '<p><a href="'.esc_url(self::link(3)).'">بررسی نگاشت صفحه‌ها</a> · <a href="'.esc_url(admin_url('site-health.php')).'">سلامت سایت</a></p>';
		}else{
			$links=[1=>['options-reading.php','بررسی صفحه نخست و صفحه نوشته‌ها'],4=>['customize.php','تنظیم نشان و ظاهر'],5=>['customize.php?autofocus%5Bsection%5D=qb_brand','اطلاعات کسب‌وکار'],6=>['nav-menus.php','ویرایش فهرست‌ها'],7=>['admin.php?page=qb-channels','مرکز اعلان و اتصال‌های پیامک'],8=>['admin.php?page=qb-finance','مدیریت درگاه‌های پرداخت']];
			[$url,$label]=$links[$step];echo '<p><a class="button" href="'.esc_url(admin_url($url)).'">'.esc_html($label).'</a></p>';
		}
		if($step===1||$step===10){echo '<p>'.($done?'راه‌اندازی اولیه ثبت شده است. ':'نصب اولیه را می‌توانید بدون اتصال بیرونی تکمیل کنید. ').'آمادگی تولید به تأیید محتوای حقوقی، آزمون زنده پرداخت و پیامک، اسکن مدارک و بازیابی پشتیبان نیاز دارد.</p>';}
		if($step>1){echo '<a class="button" href="'.esc_url(self::link($step-1)).'">قبلی</a>';}
		self::form($step===10?'finish':'next',min(10,$step+1));submit_button($step===10?'ثبت پایان راه‌اندازی':'ذخیره و ادامه','primary','submit',false);echo '</form></div>';
	}
}
