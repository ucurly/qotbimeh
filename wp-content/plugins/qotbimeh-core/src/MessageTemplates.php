<?php
namespace Qotbimeh\Core;

final class MessageTemplates {
	// label, description/source, synthetic preview (never a working verification code).
	public const VARIABLES=[
		'approved_deadline'=>['موعد داخلی','فقط برای کارشناس فعلی','۱۴۰۵/۰۱/۰۲'],'service_title'=>['عنوان خدمت','عنوان عمومی خدمت','بیمه نمونه'],'brand'=>['نام برند','نام سایت','قطبیمه'],'portal_url'=>['نشانی حساب','صفحه محافظت‌شده','https://example.test/'],'persian_date'=>['زمان ارسال','منطقه زمانی وردپرس','۱۴۰۵/۰۱/۰۱'],
		'otp'=>['کد ورود','فقط از چالش جاری ورود','••••••'],'expiry_minutes'=>['اعتبار (دقیقه)','مدت اعتبار چالش','۲'],
		'customer_name'=>['نام مشتری','نام کوچک حساب مجاز','مشتری نمونه'],'case_number'=>['شماره پرونده','شناسه عمومی پرونده','نمونه'],
		'case_status'=>['وضعیت پرونده','عنوان فارسی وضعیت','در حال بررسی'],'document_name'=>['عنوان مدرک','شرح عمومی مدرک، بدون نام فایل','مدرک درخواستی'],
	];
	public const EVENTS=[
		'policy_issued'=>['ثبت بیمه‌نامه','سند جدیدی در حساب شما در دسترس است.',[],[]],
		'policy_renewal'=>['یادآوری پایان پوشش','اطلاعیه جدیدی در حساب شما در دسترس است.',[],[]],
		'quote_issued'=>['پیشنهاد مالی صادر شد','پیشنهاد مالی صادر شد. جزئیات را در حساب خود ببینید.',[],[]],
		'quote_approved'=>['پیشنهاد مالی پذیرفته شد','پیشنهاد مالی پذیرفته شد. جزئیات را در حساب خود ببینید.',[],[]],
		'quote_rejected'=>['پیشنهاد مالی رد شد','پیشنهاد مالی رد شد. جزئیات را در حساب خود ببینید.',[],[]],
		'order_created'=>['سفارش ثبت شد','سفارش ثبت شد. جزئیات را در حساب خود ببینید.',[],[]],
		'payment_success'=>['پرداخت تأیید شد','پرداخت تأیید شد. جزئیات را در حساب خود ببینید.',[],[]],
		'payment_failed'=>['پرداخت ناموفق بود','پرداخت ناموفق بود. جزئیات را در حساب خود ببینید.',[],[]],
		'refund_processed'=>['استرداد ثبت شد','استرداد ثبت شد. جزئیات را در حساب خود ببینید.',[],[]],

		'otp'=>['کد ورود','قطبیمه؛ کد ورود شما {{otp}} است. اعتبار: {{expiry_minutes}} دقیقه.',['otp'],['expiry_minutes']],
		'registration'=>['ثبت‌نام','کاربر گرامی {{customer_name}}، ثبت‌نام شما در قطبیمه تکمیل شد.',[],['customer_name']],
		'created'=>['ثبت درخواست','درخواست شما با شماره {{case_number}} ثبت شد.',['case_number'],['customer_name']],
		'assigned'=>['ارجاع پرونده','پرونده {{case_number}} ارجاع شد.',['case_number'],[]],
		'status'=>['وضعیت پرونده','وضعیت پرونده {{case_number}} به {{case_status}} تغییر یافت.',['case_number','case_status'],[]],
		'requested'=>['درخواست مدرک','لطفاً {{document_name}} را برای پرونده {{case_number}} بارگذاری کنید.',['case_number'],['document_name']],
		'accepted'=>['پذیرش مدرک','مدرک پرونده {{case_number}} تأیید شد.',['case_number'],['document_name']],
		'rejected'=>['اصلاح مدرک','مدرک پرونده {{case_number}} نیاز به اصلاح دارد.',['case_number'],[]],
		'correction'=>['اصلاح پاسخ','پاسخ فرم پرونده {{case_number}} را بازبینی کنید.',['case_number'],[]],
		'message'=>['پیام تازه','پیام تازه‌ای در پرونده {{case_number}} دارید.',['case_number'],[]],
		'reassigned'=>['ارجاع مجدد','پرونده {{case_number}} به شما ارجاع شد.',['case_number'],[]],
		'reply'=>['پاسخ مشتری','پاسخ تازه برای پرونده {{case_number}} ثبت شد.',['case_number'],[]],
		'completed'=>['تکمیل پرونده','پرونده {{case_number}} تکمیل شد.',['case_number'],[]],
		'deadline'=>['نزدیکی موعد داخلی','موعد داخلی پرونده {{case_number}} نزدیک است.',['case_number'],[]],
		'overdue'=>['گذشت موعد داخلی','موعد داخلی پرونده {{case_number}} گذشته است.',['case_number'],[]],
		'shared'=>['مدرک جدید','یک مدرک در پرونده {{case_number}} در دسترس است.',['case_number'],[]],
	];
	public static function base($event): array {
		if(!isset(self::EVENTS[$event])){throw new \InvalidArgumentException('رویداد معتبر نیست.');}
		[$title,$body,$required,$optional]=self::EVENTS[$event];
		if(in_array($event,['deadline','overdue'],true)){$optional[]='approved_deadline';}
		if($event!=='otp' && $event!=='registration'){$optional[]='service_title';}
		if($event!=='otp'){$optional=array_merge($optional,['brand','portal_url','persian_date']);}
		return compact('title','body','required','optional')+['description'=>$title,'provider'=>'','fallback'=>'','maps'=>[],'retries'=>0];
	}
	public static function load(int $version): array {
		$row=Cases::rows('SELECT definition FROM %i WHERE id=%d',Cases::table('templates'),$version)[0]??null;
		if(!$row){throw new \RuntimeException('template');}return json_decode($row->definition,true,32,JSON_THROW_ON_ERROR);
	}
	public static function render($body,array $values): string {
		return preg_replace_callback('/\{\{([a-z_]+)\}\}/',static function($m)use($values){if(!isset($values[$m[1]])){throw new \InvalidArgumentException('مقدار مورد نیاز پیام موجود نیست.');}return (string)$values[$m[1]];},$body);
	}
	public static function save(string $event,array $input,bool $publish): int {
		Channels::admin();$d=self::base($event);$eligible=array_merge($d['required'],$d['optional']);
		foreach(['title'=>100,'description'=>400,'body'=>700] as $k=>$max){$d[$k]=Cases::text($input[$k]??'',$max);}
		preg_match_all('/\{\{([a-z_]+)\}\}/',$d['body'],$m);
		$other=preg_replace('/\{\{[a-z_]+\}\}/','',$d['body']);
		$d['required']=array_values(array_unique(array_merge($d['required'],(array)($input['required']??[]))));
		if(strpbrk($other,'{}')!==false || array_diff($d['required'],$eligible) || array_diff($m[1],$eligible) || array_diff($d['required'],$m[1])){throw new \InvalidArgumentException('متغیرهای متن با رویداد سازگار نیستند.');}
		$d['optional']=array_values(array_diff($eligible,$d['required']));
		$d['delay']=$event==='otp'?0:max(0,min(1440,(int)($input['delay']??0)));
		$d['email']=$event!=='otp'&&!empty($input['email']);
		$d['provider']=$input['provider']??'';$d['fallback']=$input['fallback']??'';$d['retries']=min(2,max(0,(int)($input['retries']??0)));
		foreach((array)($input['maps']??[]) as $p=>$map){
			if(!isset(SmsAdapters::NAMES[$p]) || !is_array($map)){throw new \InvalidArgumentException('نگاشت نامعتبر');}
			$mode=$map['mode']??'';$approved=!empty($map['approved']);$code=trim($map['pattern']??'');$vars=$map['vars']??[];
			if(!is_array($vars)||count($vars)>10||!in_array($mode,['normal','pattern'],true)||!in_array($mode,SmsAdapters::capabilities($p),true)||$event==='otp'&&$mode!=='pattern'){throw new \InvalidArgumentException('روش ارسال معتبر نیست.');}
			if($mode==='pattern'){
				if(!preg_match('/^[\pL\pN._-]{1,80}$/uD',$code) || in_array($p,['smsir','melli'],true)&&!ctype_digit($code) || array_diff($d['required'],$vars) || array_diff($vars,$eligible)){throw new \InvalidArgumentException('شناسه پترن یا متغیرها ناقص است.');}
				foreach(array_keys($vars) as $i=>$name){if(!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,40}$/D',$name)||$p==='melli'&&$name!=='arg'.($i+1)||$p==='kavenegar'&&!in_array($name,['token','token2','token3','token10','token20'],true)){throw new \InvalidArgumentException('نام متغیر ارائه‌دهنده معتبر نیست.');}}
			}
			$sender=trim($map['sender']??'');if(!preg_match('/^[+0-9]{0,20}$/D',$sender)){throw new \InvalidArgumentException('خط ارسال معتبر نیست.');}
			$d['maps'][$p]=['mode'=>$mode,'approved'=>$approved,'pattern'=>$code,'vars'=>$vars,'sender'=>$sender];
		}
		foreach([$d['provider'],$d['fallback']] as $p){if($p!=='' && !isset($d['maps'][$p])){throw new \InvalidArgumentException('نگاشت سرویس را تنظیم کنید.');}}
		if($d['fallback'] && ($event==='otp'||$d['fallback']===$d['provider'])){throw new \InvalidArgumentException('جایگزین برای این تنظیم مجاز نیست.');}
		if($publish && !$d['provider'] && !$d['email']){throw new \InvalidArgumentException('سرویس اصلی را انتخاب کنید.');}
		if($publish && $d['provider']){
			foreach(array_filter([$d['provider'],$d['fallback']]) as $p){
				$map=$d['maps'][$p];$config=Channels::config(Channels::active($p));
				if($map['mode']==='pattern'&&!$map['approved'] || $map['mode']==='normal'&&!($map['sender']?:$config['sender'])){throw new \InvalidArgumentException('پیش از انتشار، خط ارسال و تأیید الگو را بررسی کنید.');}
			}
		}
		$d['activated']=Cases::now();
		$id=Cases::insert('templates',['event'=>$event,'definition'=>wp_json_encode($d),'actor'=>get_current_user_id(),'created'=>Cases::now()]);

		update_option('qb_template_draft_'.$event,$id,false);if($publish){update_option('qb_template_'.$event,$id,false);}
		Access::audit('message_template_saved');return $id;
	}
}
