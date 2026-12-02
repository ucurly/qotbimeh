<?php
namespace Qotbimeh\Core;

final class ControlCenter {
	public const NAV=['overview'=>'نمای کلی','queue'=>'پرونده‌ها','review'=>'بررسی مدارک','assign'=>'ارجاع','people'=>'کارکنان','customers'=>'مشتریان','reports'=>'گزارش‌ها','activity'=>'فعالیت‌ها','notices'=>'اعلان‌ها','workflow'=>'گردش کار','system'=>'مدیریت سامانه'];
	public static function nav(): array {
		Cases::actor(); Cases::allowed(Cases::staff());
		$views=Cases::manager()?self::NAV:array_intersect_key(self::NAV,array_flip(['overview','queue','review','activity','notices']));
		if (!current_user_can('manage_options')) {unset($views['system']);}
		return $views;
	}
	public static function url($view,$args=[]): string {return CasePortal::url('staff',['view'=>$view]+$args);}
	public static function boot(): void {
		// Native deletion would leave historical assignment and actor IDs unresolvable.
		add_action('delete_user',static function($id) {
			if (!Schema::ready()) {return;}
			if (Cases::rows('SELECT id FROM %i WHERE expert=%d OR actor=%d LIMIT 1',Cases::table('assignments'),$id,$id)) {
				wp_die('کارمند دارای سابقه ارجاع را تعلیق کنید.','',['response'=>403]);
			}
		});
	}
	public static function directory($page,$term,$role,$status): array {
		Cases::allowed(Cases::manager()); Cases::actor();
		$args=['role__in'=>in_array($role,['qb_manager','qb_expert'],true)?[$role]:['qb_manager','qb_expert'],'number'=>21,'offset'=>20*($page-1),'orderby'=>'display_name','count_total'=>false];
		if ($term) {$args['search']='*'.$term.'*';$args['search_columns']=['display_name','user_login'];}
		if ($status==='suspended') {$args['meta_key']='_qb_status';$args['meta_value']='suspended';}
		if ($status==='active') {$args['meta_query']=['relation'=>'OR',['key'=>'_qb_status','compare'=>'NOT EXISTS'],['key'=>'_qb_status','value'=>'active']];}
		$users=get_users($args); $loads=[];
		if ($users) {
			$ids=array_map('intval',wp_list_pluck($users,'ID')); update_meta_cache('user',$ids);
			foreach (Cases::rows("SELECT expert,COUNT(*) n FROM %i WHERE expert IN (".implode(',', $ids).") AND status NOT IN ('completed','closed','cancelled') GROUP BY expert",Cases::table('cases')) as $row) {$loads[$row->expert]=$row->n;}
		}
		return [$users,$loads];
	}
	public static function audit($f,$pg): array {
		Cases::allowed(current_user_can('manage_options')); Cases::actor();
		$args=[Cases::table('audit'),Workspace::deadline($f['from'].'T00:00'),Workspace::deadline($f['to'].'T23:59')];$where='created >= %s AND created < DATE_ADD(%s,INTERVAL 1 MINUTE)';
		foreach (['event','actor','outcome','case_ref'] as $col) {if (!empty($f[$col])) {$where.=" AND $col=%s";$args[]=$f[$col];}}
		$args[]=($pg-1)*20;
		return Cases::rows("SELECT event,actor,outcome,created,case_ref FROM %i WHERE $where ORDER BY id DESC LIMIT 21 OFFSET %d",...$args);
	}
	public static function dispatch(): void {
		try {
			$nav=self::nav(); $view=CasePortal::query('view')?:'overview';
			Cases::allowed(isset($nav[$view]));
			$raw=$_SERVER['REQUEST_METHOD']==='POST'?$_POST:$_GET;
			$filters=[];
			foreach (['from','to','status','service','expert','customer','query','queue','sort','active_since','ref','event','actor','outcome','role','account_status','expert_search'] as $name) {
				$filters[$name]=is_string($raw[$name]??null)?sanitize_text_field(wp_unslash($raw[$name])):'';
			}
			$page=max(1,min(10001,(int)($raw['pg']??1)));
			foreach (['from','to','active_since'] as $dateKey) {if (isset($raw['fa_'.$dateKey])) {$v=sanitize_text_field(wp_unslash($raw['fa_'.$dateKey]));$filters[$dateKey]=$v!==''?PersianDate::iso($v):'';}}
			if ($view==='review') {$filters['queue']='review';}
			if ($view==='assign' && !$filters['queue']) {$filters['queue']='unassigned';}
			if ($view==='queue' && CasePortal::query('preset')==='mine' && $_SERVER['REQUEST_METHOD']==='GET') {
				$stored=get_user_meta(get_current_user_id(),'_qb_queue_preset',true);
				if (is_array($stored)) { $filters=array_merge($filters,array_intersect_key($stored,array_flip(['status','service','queue','sort']))); }
			}
			$ws=new Workspace($filters,in_array($view,['queue','review','assign'],true));
			$filters=array_merge($filters,$ws->filters);
			$notice='';
			if ($_SERVER['REQUEST_METHOD']==='POST') {
				Cases::allowed(wp_verify_nonce(Portal::input('_wpnonce'),Portal::nonce_action().$view));
				$op=Portal::input('intent');
				if ($op==='save' && $view==='queue') {
					update_user_meta($ws->actor,'_qb_queue_preset',array_intersect_key($filters,array_flip(['status','service','queue','sort'])));
					$notice='فیلتر شخصی ذخیره شد.';
				} elseif ($op==='export' && $view==='reports') {self::export($ws);}
				elseif ($op==='read' && $view==='notices') {$ws->readNotice(absint(Portal::input('id')),absint(Portal::input('read')));$notice='وضعیت اعلان ثبت شد.';}
				elseif ($op==='specialty' && $view==='people') {
					$id=absint(Portal::input('id')); Cases::allowed(Access::can_manage(get_userdata($id)) && user_can($id,'qb_staff'));
					$value=Cases::text(Portal::input('specialty'),100,false);
					update_user_meta($id,'_qb_specialty',$value); Access::audit('staff_specialty',$id); $notice='تخصص ثبت شد.';
				} elseif ($op==='assign' && $view==='assign') {
					$refs=$_POST['refs']??[]; $token=Portal::input('token');
					Cases::allowed(is_array($refs) && count($refs)>0 && count($refs)<=20 && wp_is_uuid($token,4));
					$expert=Portal::input('target_expert'); Cases::allowed(ctype_digit($expert) && (int)$expert>0);
					$count=0;
					foreach ($refs as $ref) {Cases::allowed(is_string($ref) && preg_match('/^[a-f0-9]{24}$/D',$ref));}
					$refs=array_unique($refs);
					foreach ($refs as $ref) {
						try {Cases::mutate($ref,'assign',['expert'=>$expert,'previous'=>'0','bulk'=>true,'token'=>$token]); ++$count;}
						catch (\DomainException $changed) {continue;}
					}
					$notice=sprintf('%d از %d پرونده ارجاع شد. پرونده‌های تغییرکرده را بررسی کنید.',$count,count($refs));
				} else {Cases::allowed($op==='filter');}
			}
			global $wp_query; $wp_query->is_404=false; status_header(200);
			add_filter('pre_get_document_title',static fn()=>$nav[$view].' | قطبیمه');
			$template=locate_template('workspace.php');
			if (!$template) {wp_die('میز کار در دسترس نیست.','',['response'=>503]);}
			include $template; exit;
		} catch (\DomainException $e) {Access::audit('workspace_denied',0,'denied');wp_die('دسترسی مجاز نیست.','',['response'=>403]);}
		catch (\InvalidArgumentException $e) {wp_die(esc_html($e->getMessage()),'',['response'=>400]);}
		catch (\RuntimeException $e) {wp_die('اطلاعات عملیات در دسترس نیست.','',['response'=>503]);}
	}
	private static function export(Workspace $ws): void {
		$reports=$ws->reports(); Cases::write(Access::audit('report_export'));
		nocache_headers(); header('X-Content-Type-Options: nosniff');header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="operations.csv"');
		$out=fopen('php://output','wb'); fwrite($out,"\xEF\xBB\xBF");
		fputcsv($out,['از (ISO)','تا (ISO)','گزارش','گروه','مقدار','از (شمسی)','تا (شمسی)'],',','"','');
		foreach ($reports as $group=>$rows) {foreach ($rows as $row) {fputcsv($out,array_map([Workspace::class,'csvCell'],[$ws->filters['from'],$ws->filters['to'],$group,$row->label,$row->value,PersianDate::date($ws->filters['from']),PersianDate::date($ws->filters['to'])]),',','"','');}}
		fclose($out);exit;
	}
}
