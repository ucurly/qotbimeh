<?php
namespace Qotbimeh\Core;

final class ChannelAdmin {
	public const TABS=['sms'=>'سرویس‌های پیامک','templates'=>'الگوهای پیام','log'=>'تاریخچه ارسال','overview'=>'وضعیت سامانه','rules'=>'قواعد اعلان','email'=>'ایمیل'];
	public static function boot(): void {
		add_action('admin_menu',static function(){add_submenu_page('qb-operations','مرکز اعلان','مرکز اعلان','manage_options','qb-channels',[self::class,'screen']);});
		add_action('admin_enqueue_scripts',static function(){if(($_GET['page']??'')==='qb-channels'){
			$url=plugins_url('assets/',dirname(__DIR__).'/qotbimeh-core.php');
			wp_enqueue_style('qb-notices',$url.'notices.css',[],'0.6');wp_enqueue_script('qb-notices',$url.'notices.js',[],'0.6',true);
		}});
		add_action('admin_post_qb_channels',[self::class,'post']);
	}
	private static function url($tab,$extra=[]): string {return add_query_arg(['page'=>'qb-channels','tab'=>$tab]+$extra,admin_url('admin.php'));}
	private static function form($op,$tab,$extra=[]): void {
		echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('qb_channels');
		foreach(['action'=>'qb_channels','op'=>$op,'tab'=>$tab]+$extra as $n=>$v){echo '<input type="hidden" name="'.esc_attr($n).'" value="'.esc_attr($v).'">';}
	}
	private static function field($name,$label,$value='',$type='text'): void {
		echo '<label>'.esc_html($label).' <input name="'.esc_attr($name).'" type="'.esc_attr($type).'" value="'.esc_attr((string)$value).'"'.($type==='password'?' autocomplete="new-password"':'').'></label>';
	}
	private static function select($name,$label,$options,$value=''): void {
		echo '<label>'.esc_html($label).' <select name="'.esc_attr($name).'">';
		foreach($options as $k=>$v){echo '<option value="'.esc_attr($k).'" '.selected($k,$value,false).'>'.esc_html($v).'</option>';}echo '</select></label>';
	}
	private static function button($label,$end=true): void {echo '<button class="button button-primary">'.esc_html($label).'</button>'.($end?'</form>':'');}
	private static function filters($input): array {
		$f=[];foreach(['q','from','to'] as $k){$f[$k]=is_string($input[$k]??null)?sanitize_text_field(wp_unslash($input[$k])):'';}return $f;
	}
	public static function post(): void {
		if(!current_user_can('manage_options')||Access::suspended(get_current_user_id())){wp_die('دسترسی مجاز نیست.','',['response'=>403]);}Channels::admin();check_admin_referer('qb_channels');$op=Portal::input('op');$p=Portal::input('provider');$event=Portal::input('event');$tab=Portal::input('tab');
		Cases::allowed(isset(self::TABS[$tab]));$notice='ذخیره شد.';$extra=[];
		try{
			switch($op){
				case 'config':
					Channels::save($p,Portal::input('secret'),Portal::input('account'),Portal::input('sender'),Portal::input('enabled')==='1');$extra=['provider'=>$p];break;
				case 'probe':
					Channels::provider($p);$c=Channels::config((int)get_option('qb_last_'.$p));$extra=['provider'=>$p];
					$balance=SmsAdapters::run($p,'balance',$c);$notice='پاسخ سرویس دریافت شد. اعتبار گزارش‌شده: '.$balance;

					update_option('qb_probe_'.$p,['id'=>$c['id'],'at'=>Cases::now()],false);Access::audit('provider_probe');break;
				case 'test_route':
					Channels::provider($p);Cases::allowed(Channels::active($p));update_option('qb_test_sms',$p,false);Access::audit('test_route');break;
				case 'default':
					Cases::allowed(Channels::active($p));update_option('qb_default_sms',$p,false);Access::audit('default_sms');break;
				case 'template':
					$maps=[];foreach(SmsAdapters::NAMES as $provider=>$_){
						$m=wp_unslash($_POST['map'][$provider]??[]);if(empty($m['enabled'])){continue;}
						$vars=[];foreach((array)($m['names']??[]) as $var=>$name){$name=trim($name);if($name!==''){$vars[$name]=$var;}}
						if($provider==='melli'){ksort($vars,SORT_NATURAL);}
						$maps[$provider]=['vars'=>$vars]+$m;
					}
					MessageTemplates::save($event,['title'=>Portal::input('title'),'description'=>Portal::input('description'),'body'=>Portal::input('body'),'provider'=>$p,'fallback'=>Portal::input('fallback'),'delay'=>Portal::input('delay'),'maps'=>$maps,'email'=>Portal::input('email'),'required'=>$_POST['required']??[],'retries'=>Portal::input('retries')],Portal::input('publish')==='1');
					$extra=['event'=>$event];break;
				case 'deactivate':
					MessageTemplates::base($event);update_option('qb_template_'.$event,0,false);Access::audit('message_deactivated');$extra=['event'=>$event];break;
				case 'otp':
					Cases::allowed((new MessageOtp())->configured());update_option('qb_otp_provider','qb-pattern',false);Access::audit('otp_provider_selected');break;
				case 'status':
					$code=Messages::poll(absint(Portal::input('id')));
					$notice='وضعیت گزارش‌شده سرویس: '.$code;Access::audit('sms_status');break;
				case 'in_app':
					MessageTemplates::base($event);Cases::allowed(!in_array($event,['otp','registration','deadline','overdue'],true));
					update_option('qb_in_app_'.$event,Portal::input('enabled')==='1'?1:0,false);Access::audit('in_app_rule');break;
				case 'settings':
					$email=Portal::input('from');Cases::allowed(!$email || is_email($email));update_option('qb_email_sender',$email,false);
					update_option('qb_delivery_days',max(7,min(365,absint(Portal::input('days')))),false);Access::audit('notification_settings');break;
				case 'test':
					Cases::allowed($p==='wp_mail'||Portal::input('confirm_cost')==='1');
					Cases::allowed(MobileAuth::allow('channel_test','global',5,3600));
					self::testSend($p,Portal::input('recipient'));
					$notice='درخواست آزمایشی پذیرفته شد. تحویل به گیرنده هنوز تأیید نشده است.';break;
				case 'cancel':
					global $wpdb;
					$changed=$wpdb->query($wpdb->prepare("UPDATE %i SET state='cancelled',updated=UTC_TIMESTAMP() WHERE id=%d AND state='queued' AND event<>'otp'",Cases::table('dispatch'),absint(Portal::input('id'))));Cases::allowed($changed===1);Access::audit('notification_cancel');break;
				case 'retry':
					global $wpdb;
					$ok=$wpdb->query($wpdb->prepare("UPDATE %i SET state='queued',due=UTC_TIMESTAMP() WHERE id=%d AND state IN ('failed','rejected') AND receipt='' AND event NOT IN ('otp','test') AND attempts<5",Cases::table('dispatch'),absint(Portal::input('id'))));Cases::allowed($ok===1);Access::audit('notification_retry');break;
				case 'export': self::export();
				default:Cases::allowed(false);
			}
		}catch(\DomainException $e){wp_die('دسترسی یا وضعیت عملیات مجاز نیست.','',['response'=>403]);}
		catch(\Throwable $e){$notice=$e instanceof \InvalidArgumentException?$e->getMessage():'درخواست تأیید نشد. تنظیمات و وضعیت سرویس را بررسی کنید.';Access::audit('channel_action_failed',0,'failed');}
		set_transient('qb_channel_notice_'.get_current_user_id(),$notice,90);wp_safe_redirect(self::url($tab,$extra),303);exit;
	}
	private static function testSend($p,$recipient): void {
		$c=null;
		if($p==='wp_mail'){
			$from=get_option('qb_email_sender');Cases::allowed(is_email($from)&&is_email($recipient));
		}else{
			Channels::provider($p);$recipient=MobileAuth::normalize($recipient);
			$c=Channels::config(Channels::active($p));Cases::allowed($recipient&&$c['sender']);
		}
		$now=Cases::now();
		$id=Cases::insert('dispatch',['event_key'=>bin2hex(random_bytes(32)),'event'=>'test','owner'=>0,'masked'=>Messages::mask($c?'sms':'email',$recipient),'channel'=>$c?'sms':'email','version'=>0,'connection'=>$c['id']??0,'provider'=>$p,'state'=>'processing','attempts'=>1,'context'=>'{}','created'=>$now,'updated'=>$now,'due'=>$now]);
		try{
			$receipt='';
			if($c){$receipt=SmsAdapters::run($p,'normal',$c,['mobile'=>$recipient,'body'=>'این یک پیام آزمایشی قطبیمه است.','ref'=>(string)$id]);}
			elseif(!wp_mail($recipient,'آزمون قطبیمه','این یک پیام آزمایشی است.',['From: '.$from])){throw new \RuntimeException('unknown');}
			Cases::update('dispatch',['state'=>'accepted','receipt'=>$receipt],['id'=>$id]);Access::audit('notification_test');
		}catch(\Throwable $e){
			$known=in_array($e->getMessage(),['auth','rejected','limited'],true);
			Cases::update('dispatch',['state'=>$known?'rejected':'unknown','error'=>$known?$e->getMessage():'unknown'],['id'=>$id]);throw $e;
		}
	}
	public static function screen(): void {
		Channels::admin();$tab=sanitize_key($_GET['tab']??'overview');Cases::allowed(isset(self::TABS[$tab]));
		echo '<div class="wrap qb-channel-admin" dir="rtl"><h1>'.esc_html(self::TABS[$tab]).'</h1><nav>';
		foreach(self::TABS as $k=>$label){echo '<a class="button '.($k===$tab?'button-primary':'').'" href="'.esc_url(self::url($k)).'">'.esc_html($label).'</a> ';}echo '</nav>';
		$key='qb_channel_notice_'.get_current_user_id();if($n=get_transient($key)){echo '<p class="notice notice-info" role="status">'.esc_html($n).'</p>';delete_transient($key);}
		try{if($tab==='sms'){self::providers($tab);}elseif($tab==='templates'){self::templates();}elseif($tab==='log'){self::log();}else{self::settings($tab);}}
		catch(\Throwable $e){echo '<p role="alert">داده یا فیلتر معتبر نیست.</p>';}echo '</div>';
	}
	private static function providers($tab): void {
		$names=SmsAdapters::NAMES;
		$docs=['faraz'=>'https://docs.iranpayamak.com/send-pattern-based-sms-13925177e0','kavenegar'=>'https://kavenegar.com/rest.html','melli'=>'https://github.com/Melipayamak/melipayamak-php','ippanel'=>'https://github.com/ippanel/php-rest-sdk','smsir'=>'https://api.sms.ir/swagger/v1/swagger.json'];
		$help=['faraz'=>'کلید API، خط ارسال مجاز و کد الگوی تأییدشده لازم است.','kavenegar'=>'کلید API پنل و نام الگوی تأییدشده برای ورود.','melli'=>'نام کاربری، رمز وب‌سرویس و کد عددی متن خدماتی.','ippanel'=>'کلید سازگار با API v1، خط مجاز و کد الگو.','smsir'=>'کلید API و شناسه عددی الگوی تأییدشده.'];
		foreach($names as $p=>$label){
			$id=(int)get_option('qb_last_'.$p);$row=$id?(Cases::rows('SELECT account,sender FROM %i WHERE id=%d',Cases::table('connections'),$id)[0]??null):null;
			$active=Channels::active($p);echo '<section><h2>'.esc_html($label).'</h2><p>'.esc_html(!$row?'تنظیم نشده':($active?'فعال':'غیرفعال')).'</p>';
			echo '<details '.(($_GET['provider']??'')===$p?'open':'').'><summary>تنظیم اتصال</summary>';
			echo '<p>'.esc_html($help[$p]).' <a href="'.esc_url($docs[$p]).'">راهنمای سرویس</a></p>';
			self::form('config',$tab,['provider'=>$p]);
			if($p==='melli'){self::field('account',$row?'نام کاربری جدید (خالی برای حفظ مقدار فعلی)':'نام کاربری');}
			echo '<p>برای خواندن کلید از محیط میزبان، مقدار <bdi>@environment</bdi> را وارد کنید.</p>';
			self::field('secret',$row?'کلید جدید (خالی برای حفظ مقدار ذخیره‌شده)':'کلید یا رمز پذیرنده','','password');
			self::field('sender','خط ارسال',$row->sender??'');

			self::select('enabled','وضعیت',[0=>'غیرفعال',1=>'فعال'],(int)(bool)$active);self::button('ذخیره اتصال');echo '</details>';
			if($id&&$p!=='faraz'){self::form('probe',$tab,['provider'=>$p]);self::button('آزمون اتصال');}

			if($active){if(get_option('qb_default_sms')===$p){echo '<p>سرویس پیش‌فرض</p>';}else{self::form('default',$tab,['provider'=>$p]);self::button('انتخاب به عنوان پیش‌فرض');}}
			echo $p==='faraz'?'<p>ارسال با الگوی تأییدشده</p>':'<p>ارسال عادی، الگوی ورود، استعلام وضعیت و اعتبار</p>';
			$probe=get_option('qb_probe_'.$p,[]);if($id && (int)($probe['id']??0)===$id){echo '<p>آخرین اتصال تأییدشده '.esc_html(PersianDate::stamp($probe['at'])).'</p>';}
			if($active && $p!=='faraz' && get_option('qb_test_sms')!==$p){self::form('test_route',$tab,['provider'=>$p]);self::button('انتخاب برای آزمون‌ها');}
			if($active&&$p!=='faraz'){self::form('test',$tab,['provider'=>$p]);self::field('recipient','شماره مقصد آزمایشی','','tel');echo '<label><input required type="checkbox" name="confirm_cost" value="1"> هزینه احتمالی ارسال به این شماره را می‌پذیرم.</label>';self::button('ارسال یک پیامک آزمایشی');}
			echo '</section>';
		}
	}
	private static function templates(): void {
		$event=sanitize_key($_GET['event']??'');
		if($event===''){
			echo '<section><h2>فهرست الگوها</h2>';
			foreach(MessageTemplates::EVENTS as $k=>$spec){
				$version=(int)get_option('qb_template_'.$k);echo '<p><a class="button" href="'.esc_url(self::url('templates',['event'=>$k])).'">'.esc_html($spec[0]).'</a> '.esc_html($version?'نسخه فعال '.$version:'غیرفعال').'</p>';
			}echo '</section>';return;
		}
		$base=MessageTemplates::base($event);
		echo '<a class="button" href="'.esc_url(self::url('templates')).'">فهرست الگوها</a>';
		$id=(int)get_option('qb_template_draft_'.$event);
		$copy=absint($_GET['copy']??0);
		if($copy && Cases::rows('SELECT id FROM %i WHERE id=%d AND event=%s',Cases::table('templates'),$copy,$event)){$id=$copy;}
		$d=$id?MessageTemplates::load($id):$base;$allowed=array_merge($base['required'],$base['optional']);
		echo '<section><h2>'.esc_html($base['title']).'</h2><p>نمونه داخلی؛ کد الگوی تأییدشده را از پنل ارائه‌دهنده بگیرید.</p>';
		self::form('template','templates',['event'=>$event]);self::field('title','عنوان',$d['title']);self::field('description','توضیح',$d['description']);
		echo '<label>متن پیام<textarea rows="4" name="body">'.esc_textarea($d['body']).'</textarea></label>';
		foreach($allowed as $var){[$label,$source,$example]=MessageTemplates::VARIABLES[$var];
			echo '<p><button type="button" class="button" data-variable="'.esc_attr($var).'">'.esc_html($label).'</button> '.esc_html($source.' · '.$example).' <label><input type="checkbox" name="required[]" value="'.esc_attr($var).'" '.checked(in_array($var,$d['required'],true),true,false).'> ضروری</label></p>';}
		echo '<p aria-live="polite" data-preview="'.esc_attr(wp_json_encode(array_map(fn($v)=>$v[2],MessageTemplates::VARIABLES))).'">'.esc_html(MessageTemplates::render($d['body'],array_map(fn($v)=>$v[2],MessageTemplates::VARIABLES))).'</p>';
		if($event!=='otp'){self::field('delay','تأخیر ارسال (دقیقه، حداکثر ۱۴۴۰)',$d['delay']??0,'number');self::select('email','ارسال ایمیل',[0=>'غیرفعال',1=>'فعال'],!empty($d['email']));}
		self::select('provider','سرویس اصلی',[''=>'انتخاب کنید']+SmsAdapters::NAMES,$d['provider']?:get_option('qb_default_sms',''));
		if($event!=='otp'){self::select('fallback','جایگزین اختیاری',[''=>'غیرفعال']+SmsAdapters::NAMES,$d['fallback']);self::select('retries','تکرار پس از محدودیت نرخ',[0,1,2],$d['retries']);}
		foreach(SmsAdapters::NAMES as $p=>$label){$map=$d['maps'][$p]??[];$prefix='map['.$p.']';echo '<details><summary>'.esc_html($label).'</summary>';
			self::select($prefix.'[enabled]','نگاشت',[0=>'غیرفعال',1=>'فعال'],(int)(bool)$map);
			self::select($prefix.'[mode]','روش ارسال',['pattern'=>'الگو']+($event==='otp'||$p==='faraz'?[]:['normal'=>'متن معمولی']),$map['mode']??'pattern');
			self::field($prefix.'[pattern]','کد الگو',$map['pattern']??'');self::field($prefix.'[sender]','خط اختصاصی الگو',$map['sender']??'');
			self::select($prefix.'[approved]','وضعیت تأیید',[0=>'در انتظار تأیید',1=>'تأییدشده در پنل ارائه‌دهنده'],(int)($map['approved']??0));
			foreach($allowed as $var){self::field($prefix.'[names]['.$var.']','نام جایگزین '.$var.($p==='melli'?' (arg1، arg2، …)':''),array_search($var,$map['vars']??[],true)?:'');}echo '</details>';
		}
		echo '<button class="button" name="publish" value="0">ذخیره پیش‌نویس</button> <button class="button button-primary" name="publish" value="1">انتشار نسخه</button></form>';
		self::form('deactivate','templates',['event'=>$event]);self::button('غیرفعال‌سازی ارسال');
		if($event==='otp' && (new MessageOtp())->configured()){self::form('otp','templates');self::button('استفاده برای ورود مشتری');}
		echo '</section><section><h2>نسخه‌ها</h2>';
		foreach(Cases::rows('SELECT id,created,definition FROM %i WHERE event=%s ORDER BY id DESC LIMIT 20',Cases::table('templates'),$event) as $v){$old=json_decode($v->definition,true);echo '<details><summary>'.esc_html('#'.$v->id.' · '.PersianDate::stamp($v->created).((int)get_option('qb_template_'.$event)===(int)$v->id?' · فعال':'')).'</summary><p>'.esc_html($old['body']).'</p><a class="button" href="'.esc_url(self::url('templates',['event'=>$event,'copy'=>$v->id])).'">ساخت نسخه از این الگو</a></details>';}
		echo '</section>';
	}
	public const STATES=['queued'=>'در صف','processing'=>'در حال ارسال','accepted'=>'پذیرفته‌شده','pending'=>'در انتظار تحویل','delivered'=>'تحویل‌شده','failed'=>'ناموفق','rejected'=>'ردشده','unknown'=>'نتیجه نامشخص','cancelled'=>'لغوشده'];
	private const ERRORS=['undelivered'=>'اپراتور نرسیدن پیام به گیرنده را گزارش کرد','unknown'=>'پاسخ قطعی دریافت نشد؛ پیش از هر اقدام از پنل سرویس استعلام بگیرید.','limited'=>'سقف درخواست سرویس','auth'=>'احراز هویت سرویس ناموفق بود','cancelled'=>'ارسال مجاز نیست','rejected'=>'سرویس درخواست را رد کرد','unconfigured'=>'تنظیمات یا مقصد ناقص است','mapping'=>'نگاشت پارامترها ناقص است','interrupted'=>'پردازش پیش از ثبت نتیجه متوقف شد'];
	private static function log(): void {
		$page=max(1,absint($_GET['pg']??1));
		$f=self::filters($_GET);$where=['1=1'];$args=[Cases::table('dispatch'),Cases::table('cases')];
		echo '<form method="get"><input type="hidden" name="page" value="qb-channels"><input type="hidden" name="tab" value="log">';
		foreach(['provider'=>SmsAdapters::NAMES,'channel'=>['sms'=>'پیامک','email'=>'ایمیل'],'state'=>self::STATES] as $col=>$opts){
			$v=CasePortal::query($col);self::select($col,['provider'=>'سرویس','channel'=>'کانال','state'=>'وضعیت'][$col],[''=>'همه']+$opts,$v);
			if(isset($opts[$v])){$where[]="d.$col=%s";$args[]=$v;}
		}
		foreach(['from'=>'از تاریخ شمسی','to'=>'تا تاریخ شمسی'] as $k=>$label){self::field($k,$label,$f[$k]);if($f[$k]){
			$day=PersianDate::iso($f[$k]);$dt=new \DateTimeImmutable($day,wp_timezone());$where[]=$k==='from'?'d.created >= %s':'d.created < %s';$args[]=($k==='from'?$dt:$dt->modify('+1 day'))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
		}}
		self::field('q','شماره پرونده یا رسید سرویس',$f['q']);if($f['q']){$where[]='(c.ref=%s OR d.receipt=%s)';$args[]=$f['q'];$args[]=$f['q'];}self::button('جستجو');
		$args[]=20*min(10000,$page-1);
		$rows=Cases::rows('SELECT d.*,c.ref FROM %i d LEFT JOIN %i c ON c.id=d.case_id WHERE '.implode(' AND ',$where).' ORDER BY d.id DESC LIMIT 21 OFFSET %d',...$args);
		if(!$rows){echo '<p>تلاش ارسالی ثبت نشده است.</p>';}
		foreach(array_slice($rows,0,20) as $r){echo '<section data-delivery-state="'.esc_attr($r->state).'"><strong>'.esc_html(MessageTemplates::EVENTS[$r->event][0]??'ارسال آزمایشی').'</strong><p>'.esc_html(implode(' · ',[SmsAdapters::NAMES[$r->provider]??'ایمیل',self::STATES[$r->state]??'نامشخص',$r->ref,'نسخه '.$r->version,'تلاش '.$r->attempts,'ثبت '.PersianDate::stamp($r->created),$r->receipt,$r->status_code,self::ERRORS[$r->error]??'',PersianDate::stamp($r->updated)])).'</p>';
			if($r->masked){echo '<small>گیرنده <bdi>'.esc_html($r->masked).'</bdi></small>';}
			if($r->state==='queued'){echo '<p>زمان برنامه‌ریزی‌شده '.esc_html(PersianDate::stamp($r->due)).'</p>';}
			if($r->state==='queued' && $r->event!=='otp'){self::form('cancel','log',['id'=>$r->id]);self::button('لغو ارسال زمان‌بندی‌شده');}
			if(!$r->receipt && in_array($r->state,['failed','rejected'],true)&&!in_array($r->event,['otp','test'],true)){self::form('retry','log',['id'=>$r->id]);self::button('تلاش مجدد');}if($r->receipt){self::form('status','log',['id'=>$r->id]);self::button('استعلام وضعیت');}echo '</section>';}self::pager($page,$rows);
	}
	private static function pager($page,$rows): void {foreach([$page-1=>'قبلی',$page+1=>'بعدی'] as $n=>$label){if($n>0 && ($n<$page||count($rows)>20)){echo '<a class="button" href="'.esc_url(add_query_arg('pg',$n)).'">'.esc_html($label).'</a>';}}}
	private static function settings($tab): void {
		if($tab==='email'){
			echo '<section><h2>ارسال از طریق وردپرس</h2>';self::form('settings','email');self::field('from','ایمیل فرستنده',get_option('qb_email_sender',''),'email');self::field('days','نگهداری تاریخچه (۷ تا ۳۶۵ روز)',get_option('qb_delivery_days',90),'number');self::button('ذخیره تنظیمات');echo '</section>';
			echo '<section>';self::form('test','email',['provider'=>'wp_mail']);self::field('recipient','ایمیل مقصد آزمایشی','','email');self::button('ارسال ایمیل آزمایشی');echo '</section>';return;
		}
		if($tab==='rules'){
			foreach(MessageTemplates::EVENTS as $event=>$spec){$version=(int)get_option('qb_template_'.$event);$d=$version?MessageTemplates::load($version):[];echo '<section><strong>'.esc_html($spec[0]).'</strong> · '.esc_html(in_array($event,['reply','assigned','reassigned','overdue','deadline'],true)?'کارشناس فعلی':'مشتری').' · '.esc_html(($d['provider']??'')?:'پیامک غیرفعال').(!empty($d['email'])?' · ایمیل فعال':'').'<p><a class="button" href="'.esc_url(self::url('templates',['event'=>$event])).'">تنظیم الگو و کانال‌ها</a></p>';
				if(!in_array($event,['otp','registration','deadline','overdue'],true)){self::form('in_app','rules',['event'=>$event]);self::select('enabled','نمایش در مرکز اعلان',[1=>'فعال',0=>'غیرفعال'],get_option('qb_in_app_'.$event,1));self::button('ذخیره قاعده');}echo '</section>';}return;
		}
		$test=get_option('qb_test_sms');if(isset(SmsAdapters::NAMES[$test]) && Channels::active($test)){echo '<section><h2>پیامک آزمایشی · '.esc_html(SmsAdapters::NAMES[$test]).'</h2>';self::form('test','overview',['provider'=>$test]);self::field('recipient','شماره مقصد آزمایشی','','tel');echo '<label><input required type="checkbox" name="confirm_cost" value="1"> هزینه احتمالی ارسال به این شماره را می‌پذیرم.</label>';self::button('ارسال یک پیامک آزمایشی');echo '</section>';}
		echo '<section><h2>ورود با پیامک</h2><p>'.esc_html(Delivery::ready()?'سرویس انتخاب‌شده پیکربندی شده است.':'سرویس ارسال کد ورود آماده نیست.').'</p><a class="button" href="'.esc_url(self::url('templates',['event'=>'otp'])).'">تنظیم مسیر ورود</a></section>';
		$t=(int)get_option('qb_last_worker');echo '<section><h2>پردازش صف</h2><p>'.esc_html($t?PersianDate::stamp(gmdate('Y-m-d H:i:s',$t)):'در انتظار نخستین اجرا').'</p>'.(time()-$t>300?'زمان‌بندی وردپرس را بررسی کنید.':'').'</section>';
		$failures=Cases::rows("SELECT COUNT(*) n FROM %i WHERE created>=UTC_TIMESTAMP()-INTERVAL 1 DAY AND state IN ('unknown','rejected','failed')",Cases::table('dispatch'))[0]->n;
		if($failures){echo '<p role="status">'.esc_html($failures.' ارسال نیازمند بررسی در ۲۴ ساعت اخیر').'</p>';}
		foreach(self::counts() as $r){echo '<p>'.esc_html(($r->channel==='sms'?'پیامک':'ایمیل').' · '.(self::STATES[$r->state]??'نامشخص').' · '.$r->n).'</p>';}self::form('export','overview');self::button('خروجی آماری CSV');
	}
	private static function counts(): array {return Cases::rows('SELECT channel,state,COUNT(*) n FROM %i GROUP BY channel,state',Cases::table('dispatch'));}
	private static function export(): void {
		Channels::admin();nocache_headers();header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="notifications.csv"');$out=fopen('php://output','wb');fputcsv($out,['channel','state','count']);foreach(self::counts() as $r){fputcsv($out,[Workspace::csvCell($r->channel),Workspace::csvCell($r->state),(int)$r->n]);}Access::audit('notification_export');exit;
	}
}
