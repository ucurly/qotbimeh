<?php
namespace Qotbimeh\Core;

final class CasePortal {
	public static ?object $case=null;
	public static function url($route,$args=[]): string { return add_query_arg($args,Portal::url($route)); }
	public static function query($name): string { return is_string($_GET[$name]??null)?sanitize_text_field(wp_unslash($_GET[$name])):''; }
	public static function dispatch(): void {
		$route=Portal::$route;
		$ref=self::query('ref');
		try {
			Cases::actor();
			if($route==='intake'&&self::query('product')!==''){ProductPortal::intake();}
			if ($route==='request') { FormPortal::dispatch(); }
			if ($route==='intake' && !Cases::staff()) {
				$service=absint($_SERVER['REQUEST_METHOD']==='POST'?Portal::input('service'):self::query('service'));
				if ($service && Forms::available($service)) {wp_safe_redirect(self::url('request',['service'=>$service]),303);exit;}
			}
			if ($route==='case' || $route==='file') { self::$case=Cases::one($ref); }
			if ($route==='alerts') { Cases::allowed(!Cases::staff()); }
			if ($route==='intake') { Cases::allowed(!Cases::staff() || Cases::manager()); }
			if ($route==='file') { CaseDocuments::download($ref,(int)self::query('document'),(int)self::query('revision')); }
			if ($_SERVER['REQUEST_METHOD']==='POST') {
				Cases::allowed(wp_verify_nonce(Portal::input('_wpnonce'),Portal::nonce_action().$ref));
				$op=Portal::input('intent');
				if($route==='case'&&in_array($op,['product_review','product_issue'],true)){
					ProductPolicy::handle(self::$case,$op,wp_unslash($_POST));wp_safe_redirect(self::url('case',['ref'=>$ref,'saved'=>1]),303);exit;
				}
				if ($route==='case' && in_array($op,['correct_request','correct_reply','correct_approve'],true)) {
					FormRequests::correct(self::$case,$op);
					wp_safe_redirect(self::url('case',['ref'=>$ref,'saved'=>1]).'#answers',303);exit;
				}
				if ($route==='alerts' && $op==='read') {
					Cases::markRead((int)Portal::input('notification')); $next=self::url('alerts');
				} else {
					Cases::allowed($route==='intake' && $op==='create' || $route==='case' && $op!=='create');
					$data=[];
					foreach (['token','title','body','service','customer','expert','status','reason','format','instructions','required','revision','document','decision','previous','priority','deadline'] as $name) {
						$data[$name]=Portal::input($name);
					}
					if ($op==='priority' && isset($_POST['fa_deadline'])) {$day=Portal::input('fa_deadline');$data['deadline']=$day?PersianDate::iso($day).'T'.Portal::input('fa_clock'):'';}
					if (in_array($op,['share','internal','upload'],true) && !MobileAuth::allow('private_upload',(string)get_current_user_id(),30,3600)) { throw new \RuntimeException('تعداد ارسال‌ها زیاد است. بعداً تلاش کنید.'); }
					$ref=Cases::mutate($ref,$op,$data,$_FILES['file']??[]);
					$next=self::url('case',['ref'=>$ref,'saved'=>1]);
				}
				wp_safe_redirect($next,303); exit;
			}
		} catch (\DomainException $e) {
			Access::audit('case_denied',0,'denied');
			wp_die('دسترسی مجاز نیست.','',['response'=>403]);
		} catch (\InvalidArgumentException|\RuntimeException $e) {
			if ($route==='file') { wp_die('دریافت فایل امکان‌پذیر نیست.','',['response'=>503]); }
			Portal::$notice=$e->getMessage();
		}
		global $wp_query;
		$wp_query->is_404=false;
		status_header(200);
		add_filter('pre_get_document_title',static fn()=>'پرونده‌های بیمه | '.get_bloginfo('name'));
		$template=locate_template('case-portal.php');
		if (!$template) { wp_die('بخش پرونده‌ها در دسترس نیست.','',['response'=>503]); }
		include $template; exit;
	}
}
