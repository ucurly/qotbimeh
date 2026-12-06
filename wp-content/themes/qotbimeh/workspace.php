<?php
namespace Qotbimeh\Theme;
use Qotbimeh\Core\{Workspace,ControlCenter,Cases,Access,Portal,CasePortal,Schema,Delivery};
defined('ABSPATH') || exit;

$manager=Cases::manager();
$role=current_user_can('manage_options')?'مدیریت سامانه':($manager?'مدیریت عملیات':'میز کارشناس');
$number=static fn($n)=>strtr((string)$n,array_combine(range(0,9),preg_split('//u','۰۱۲۳۴۵۶۷۸۹',-1,PREG_SPLIT_NO_EMPTY)));
$time=static fn($utc)=>display_instant($utc);
$form=static function($intent,$class='') use($view) {
	echo '<form method="post" class="'.esc_attr($class).'" action="'.esc_url(ControlCenter::url($view)).'">';
	wp_nonce_field(Portal::nonce_action().$view,'_wpnonce',false);
	echo '<input type="hidden" name="intent" value="'.esc_attr($intent).'">';
};
$hidden=static function($name,$value){echo '<input type="hidden" name="'.esc_attr($name).'" value="'.esc_attr($value).'">';};
$select=static function($name,$label,$choices,$current) {
	echo '<label>'.esc_html($label).'<select name="'.esc_attr($name).'">';
	foreach ($choices as $key=>$text) {echo '<option value="'.esc_attr($key).'" '.selected((string)$key,(string)$current,false).'>'.esc_html($text).'</option>';}
	echo '</select></label>';
};
$field=static function($name,$label,$type,$value) {
	if ($type==='date' && class_exists(\Qotbimeh\Core\PersianDate::class)) {echo '<label>'.esc_html($label).' <input data-jalali dir="ltr" name="fa_'.esc_attr($name).'" value="'.esc_attr(display_day($value)).'"></label>';return;}
	echo '<label>'.esc_html($label).'<input name="'.esc_attr($name).'" type="'.esc_attr($type).'" value="'.esc_attr($value).'"></label>';
};
$pageControls=static function($rows) use($page,$filters,$form,$hidden) {
	foreach ([$page-1=>'قبلی',$page+1=>'بعدی'] as $p=>$label) {
		if ($p>0 && ($p<$page || count($rows)>20)) {
			$form('filter','work-inline');foreach ($filters as $k=>$v) {$hidden($k,$v);} $hidden('pg',$p);
			echo '<button class="btn secondary">'.esc_html($label).'</button></form>';
		}
	}
};
$empty=static function(){echo '<p class="work-empty">موردی برای نمایش در این بازه وجود ندارد.</p>';};
$caseUrl=static fn($ref)=>CasePortal::url('case',['ref'=>$ref]);
$period=in_array($view,['overview','queue','review','assign','reports','activity','system'],true);
$workspace_assets=get_template_directory_uri().'/assets/';
wp_enqueue_style('qb-workspace',$workspace_assets.'workspace.css',['qotbimeh-site'],'0.4.2');
wp_enqueue_script('qb-workspace',$workspace_assets.'workspace.js',[],'0.4.2',['strategy'=>'defer']);
show_admin_bar(false);
get_header(); ?>
<div class="work-shell">
<nav class="work-nav" aria-label="ناوبری عملیات"><strong><?php echo esc_html($role); ?></strong>
<?php $icons=['overview'=>'home','queue'=>'folder','review'=>'documents','assign'=>'layers','people'=>'user','customers'=>'user','reports'=>'services','activity'=>'clock','notices'=>'notifications','workflow'=>'settings','system'=>'shield'];
foreach ($nav as $key=>$label): ?><a href="<?php echo esc_url($key==='customers'?admin_url('admin.php?page=qb-customers'):ControlCenter::url($key)); ?>" <?php echo $view===$key?'aria-current="page"':''; ?>><?php icon($icons[$key]); echo esc_html($label); ?></a><?php endforeach; if(class_exists(\Qotbimeh\Core\FinancePortal::class)){button(Portal::url('finance'),'امور مالی','secondary');} ?></nav>
<section class="work-body"><header class="work-heading"><h1><?php echo esc_html($view==='overview'?$role:$nav[$view]); ?></h1>
<?php if ($view==='overview' || $view==='queue') {button($manager?Portal::url('intake'):ControlCenter::url('review'),$manager?'ثبت پرونده':'بررسی مدارک','primary');} ?></header>
<?php if ($notice): ?><p role="status" class="notice"><?php echo esc_html($notice); ?></p><?php endif;
if ($period || $view==='people'): ?>
<details class="work-filters"><summary>جستجو و فیلتر <?php if ($period): ?><small><?php echo esc_html($filters['from']?display_day($filters['from']).' — '.display_day($filters['to']):'همه تاریخ‌ها'); ?></small><?php endif; ?></summary>
<?php $form('filter','work-fields');
if ($period) {
	$field('from',in_array($view,['activity','system'],true)?'از تاریخ رویداد':'ثبت پرونده از','date',$filters['from']);$field('to','تا تاریخ','date',$filters['to']);
}
if (in_array($view,['overview','queue','review','assign','reports'],true)) {
	$select('status','وضعیت',[''=>'همه']+Cases::STATES,$filters['status']);
	$services=[''=>'همه'];foreach(get_posts(['post_type'=>'qb_service','numberposts'=>100]) as $p){$services[$p->ID]=$p->post_title;}
	$select('service','خدمت',$services,$filters['service']);
	if($manager&&class_exists(\Qotbimeh\Core\Products::class)){
		$products=[''=>'همه'];$companies=[''=>'همه'];$plans=[''=>'همه'];foreach(Cases::rows('SELECT p.id,p.title,v.config FROM %i p JOIN %i v ON v.id=p.published ORDER BY p.id DESC LIMIT 150',Cases::table('products'),Cases::table('product_versions')) as $pr){$config=json_decode($pr->config,true);$products[$pr->id]=$pr->title;$companies[$config['insurer']]=$config['company'];foreach($config['plans'] as $plan){$plans[$plan['key']]=$plan['label'];}}
		$select('product','محصول',$products,$filters['product']);$select('insurer','شرکت',$companies,$filters['insurer']);$select('plan','طرح',$plans,$filters['plan']);
	}
}
if (in_array($view,['queue','review','assign'],true)){
	$field('query',$manager?'شناسه پیگیری، نام یا موبایل مشتری':'شناسه پیگیری','search',$filters['query']);
	$field('active_since','آخرین فعالیت از','date',$filters['active_since']);
	if ($view!=='review') {$select('queue','صف',Workspace::QUEUES,$filters['queue']);}
	$select('sort','ترتیب',[''=>'فعالیت اخیر','oldest'=>'قدیمی‌ترین','deadline'=>'نزدیک‌ترین موعد','priority'=>'بالاترین اولویت'],$filters['sort']);
	if ($manager) {$field('expert','شناسه کارشناس','number',$filters['expert']);}
}
if ($view==='activity' || $view==='system'){
	$field('ref','شناسه پیگیری','text',$filters['ref']); $field('actor','شناسه عامل','number',$filters['actor']);
	if($view==='activity') {$select('event','رویداد',[''=>'همه']+Workspace::OPS,$filters['event']);}
	else {$field('event','نوع رویداد','text',$filters['event']);$select('outcome','نتیجه',[''=>'همه','ok'=>'موفق','denied'=>'رد شده'],$filters['outcome']);}
}
if ($view==='assign') {$field('expert_search','جستجوی کارشناس مقصد','search',$filters['expert_search']);}
if ($view==='queue' && $filters['customer']) {$hidden('customer',$filters['customer']);}
if ($view==='people'){
	$field('query','نام کارمند','search',$filters['query']);$select('role','نقش',[''=>'همه','qb_expert'=>'کارشناس','qb_manager'=>'مدیر'],$filters['role']);
	$select('account_status','وضعیت',[''=>'همه','active'=>'فعال','suspended'=>'معلق'],$filters['account_status']);
} ?><button class="btn secondary">اعمال فیلتر</button><?php if ($view==='queue'): ?><button class="btn tonal" name="intent" value="save">ذخیره وضعیت، خدمت و ترتیب</button><a class="btn ghost" href="<?php echo esc_url(ControlCenter::url('queue',['preset'=>'mine'])); ?>">فیلتر من</a><?php endif; ?></form></details>
<?php endif;
if ($view==='overview'):
$metrics=$ws->overview();
$cards=['active'=>['پرونده فعال','all'],'unassigned'=>['بدون کارشناس','unassigned'],'review'=>['منتظر بررسی مدرک','review'],'overdue'=>['گذشته از موعد','overdue']];
if (!$manager) {$cards['unread']=['اعلان خوانده‌نشده','all'];$metrics->unread=$ws->notices(true)[0]->total;unset($cards['unassigned']);} ?>
<p class="work-caption">وضعیت فعلی پرونده‌های ثبت‌شده در بازه انتخابی</p>
<div class="work-metrics"><?php foreach($cards as $key=>[$label,$queue]): ?><a href="<?php echo esc_url(ControlCenter::url($key==='unread'?'notices':'queue',array_merge(array_intersect_key($filters,array_flip(['from','to','status','service'])),['queue'=>$key==='active'?'active':$queue]))); ?>"><small><?php echo esc_html($label); ?></small><strong><?php echo esc_html($number((int)$metrics->$key)); ?></strong></a><?php endforeach; ?></div>
<div class="work-distribution"><h2>وضعیت پرونده‌ها</h2><?php foreach(['fresh'=>'تازه ثبت‌شده','waiting'=>'منتظر مشتری','completed'=>'تکمیل یا بسته','cancelled'=>'لغو شده'] as $key=>$label): ?><div><span><?php echo esc_html($label); ?></span><meter min="0" max="<?php echo max(1,(int)$metrics->total); ?>" value="<?php echo (int)$metrics->$key; ?>" aria-label="<?php echo esc_attr($label); ?>"></meter><b><?php echo esc_html($number((int)$metrics->$key)); ?></b></div><?php endforeach; ?></div>
<div class="controls work-shortcuts"><?php if (current_user_can('manage_options')) {
	button(ControlCenter::url('system'),'سلامت و امنیت سامانه','tonal');button(admin_url('users.php'),'مدیریت کاربران','secondary');
} elseif ($manager) {
	button(ControlCenter::url('people'),'بار کاری کارکنان','secondary');button(ControlCenter::url('assign'),'ارجاع پرونده‌ها','tonal');button(ControlCenter::url('queue',['queue'=>'finished']),'تازه تکمیل‌شده','secondary');
} else {
	foreach (['action'=>'نوبت اقدام من','recent'=>'ارجاع‌های تازه','upcoming'=>'موعدهای نزدیک','customer'=>'در انتظار مشتری'] as $q=>$name) {button(ControlCenter::url('queue',['queue'=>$q]),$name,'secondary');}
} ?></div><h2>پرونده‌های اخیر</h2>
<?php endif;
if(in_array($view,['overview','queue','review','assign'],true)):
$rows=$ws->queue($page);if(!$rows){$empty();}
if($view==='assign' && $rows){
	$form('assign','work-bulk');$hidden('token',wp_generate_uuid4());
	[$experts,$loads]=ControlCenter::directory(1,$filters['expert_search'],'qb_expert','active');$options=[]; $suggested=null;
	foreach(array_slice($experts,0,20) as $e){$load=$loads[$e->ID]??0;
		$options[$e->ID]=$e->display_name.' · '.$number($load).' فعال · '.(get_user_meta($e->ID,'_qb_specialty',true)?:'تخصص ثبت نشده');
		if (!$suggested || $load<($loads[$suggested->ID]??0)) {$suggested=$e;}}
	if ($suggested) {echo '<p>کمترین بار در فهرست حاضر · '.esc_html($suggested->display_name).' ('.esc_html($number($loads[$suggested->ID]??0)).' پرونده فعال)</p>';}
	$select('target_expert','کارشناس مقصد',[''=>'انتخاب کنید']+$options,'');
	echo '<button class="btn primary">ارجاع انتخاب‌ها</button>';
}
if ($rows): ?><div class="work-table" role="table" aria-label="فهرست پرونده‌ها"><div class="work-case work-labels" role="row">
<?php if($view==='assign'): ?><span role="columnheader">انتخاب</span><?php endif; ?>
<span role="columnheader">خدمت و پرونده</span><span role="columnheader">مشتری / کارشناس</span><span role="columnheader">اقدام و وضعیت</span><span role="columnheader">جزئیات</span></div>
<?php endif; foreach(array_slice($rows,0,$view==='overview'?5:20) as $row):
$owner=get_userdata($row->customer);
$action=match(true){in_array($row->status,['completed','closed','cancelled'],true)=>Cases::STATES[$row->status],!(int)$row->expert=>'نیازمند ارجاع',(bool)$row->needs_review=>'بررسی مدرک',in_array($row->status,['documents','response'],true)=>'منتظر مشتری',default=>'منتظر کارشناس'}; ?>
<div class="work-case" role="row"><?php if ($view==='assign'): ?><span role="cell"><?php if (!$row->expert): ?><label><input type="checkbox" name="refs[]" value="<?php echo esc_attr($row->ref); ?>"> انتخاب</label><?php endif; ?></span><?php endif; ?><div role="cell"><small><?php echo esc_html($row->service_name); ?></small><h3><?php echo esc_html($row->title); ?></h3><bdi><?php echo esc_html($row->ref); ?></bdi></div>
<div role="cell"><span><?php echo esc_html(trim(($owner->first_name??'').' '.($owner->last_name??'')) ?: '—'); ?></span><small><?php echo esc_html($row->expert_name?:'بدون کارشناس'); ?></small></div>
<div role="cell"><strong><?php echo esc_html($action); ?></strong><small><?php echo esc_html(Cases::STATES[$row->status].' · '.Workspace::PRIORITIES[$row->priority]); ?></small>
<?php if($row->deadline): $overdue=$row->deadline<Cases::now() && !in_array($row->status,['completed','closed','cancelled'],true); ?><small><?php echo $overdue?'گذشته از موعد':'موعد داخلی'; ?> · <?php echo esc_html($time($row->deadline)); ?></small><?php endif; ?><small>فعالیت · <?php echo esc_html($time($row->updated)); ?></small></div>
<div role="cell"><?php button($caseUrl($row->ref).($view==='review'?'#documents':''),'مشاهده','secondary'); ?></div></div>
<?php endforeach;if($rows){echo '</div>';} if($view==='assign' && $rows){echo '</form>';} if($view!=='overview'){$pageControls($rows);}
endif; if($view==='people'):
[$users,$loads]=ControlCenter::directory($page,$filters['query'],$filters['role'],$filters['account_status']);
button(admin_url('admin.php?page=qb-staff'),'مدیریت وضعیت کارکنان','secondary');
if(!$users){$empty();} foreach(array_slice($users,0,20) as $u): ?>
<article class="work-person"><h2><?php echo esc_html($u->display_name); ?></h2><p><?php echo esc_html((user_can($u,'qb_customers')?'مدیر':'کارشناس').' · '.(Access::suspended($u->ID)?'معلق':'فعال').' · '.$number($loads[$u->ID]??0).' پرونده فعال'); ?></p><small>آخرین ورود · <?php echo esc_html($time(get_user_meta($u->ID,'_qb_last_login',true))); ?></small>
<p>تخصص · <?php echo esc_html(get_user_meta($u->ID,'_qb_specialty',true)?:'ثبت نشده'); ?></p>
<?php if(Access::can_manage($u)): ?><details><summary>ویرایش تخصص</summary><?php $form('specialty','work-fields');$hidden('id',$u->ID);$field('specialty','تخصص','text',get_user_meta($u->ID,'_qb_specialty',true)); ?><button class="btn secondary">ذخیره</button></form></details><?php endif; ?></article><?php endforeach;$pageControls($users);
endif; if($view==='reports'):
$form('export'); foreach($filters as $key=>$val){$hidden($key,$val);} ?><button class="btn primary">دریافت گزارش CSV</button></form>
<p class="work-caption">مبنای گزارش، تاریخ ثبت پرونده است. زمان‌ها میانگین هستند و خط تیره یعنی داده کافی وجود ندارد.</p><div class="work-reports">
<?php foreach($ws->reports() as $title=>$rows): ?><section><h2><?php echo esc_html($title); ?></h2><?php if(!$rows){$empty();} foreach($rows as $row): ?><div class="work-stat"><span><?php echo esc_html($row->label); ?></span><b><?php echo esc_html($row->value===null?'—':$number($row->value)); ?></b></div><?php endforeach; ?></section><?php endforeach; ?></div>
<?php endif; if($view==='activity'):
$rows=$ws->activity($page,$filters);if(!$rows){$empty();} foreach(array_slice($rows,0,20) as $r): ?><article class="work-event"><div><strong><?php echo esc_html(match($r->operation){'message'=>(int)$r->actor===(int)$r->customer?'پیام مشتری':'پاسخ کارشناس','decide'=>['accepted'=>'تأیید مدرک','rejected'=>'رد مدرک','review'=>'آغاز بررسی'][$r->detail]??'بررسی مدرک','note'=>'یادداشت داخلی',default=>Workspace::OPS[$r->operation]??'عملیات پرونده'}); ?></strong><span><?php echo esc_html($r->title); ?></span><small><?php echo esc_html($time($r->created).' · عامل '.$number($r->actor)); ?></small>
<?php if($r->operation==='priority'): ?><small><?php [$priority,$due]=array_pad(explode('|',$r->detail,2),2,'');echo esc_html((Workspace::PRIORITIES[$priority]??'').' · '.$time($due)); ?></small><?php endif; ?></div><?php button($caseUrl($r->ref),'پرونده','secondary'); ?></article><?php endforeach;$pageControls($rows);
endif; if($view==='notices'):
$rows=$ws->notices(false,$page);if(!$rows){$empty();}foreach(array_slice($rows,0,20) as $r): ?><article class="work-event"><div><strong><?php echo esc_html(Workspace::STAFF_EVENTS[$r->event]); ?></strong><span><?php echo esc_html($r->title.' · '.Workspace::PRIORITIES[$r->priority]); ?></span><small><?php echo esc_html($time($r->created)); ?></small></div>
<?php button($caseUrl($r->ref),'پرونده','secondary');$form('read');$hidden('id',$r->id);$hidden('read',$r->unread); ?><button class="btn tonal"><?php echo $r->unread?'خواندم':'علامت به‌عنوان خوانده‌نشده'; ?></button></form></article><?php endforeach;$pageControls($rows);
endif; if($view==='workflow'): ?><p>اولویت‌های داخلی · <?php echo esc_html(implode('، ',Workspace::PRIORITIES)); ?></p><p>ارجاع با انتخاب مدیر انجام می‌شود. موعد اختیاری را مدیر به وقت محلی ثبت می‌کند.</p><h2>گذارهای مجاز</h2><p>وضعیت بعدی را مدیر یا کارشناس همان پرونده ثبت می‌کند.</p>
<?php foreach(Cases::NEXT as $state=>$targets): ?><div class="work-stat"><strong><?php echo esc_html(Cases::STATES[$state]); ?></strong><span><?php echo esc_html(implode('، ',array_map(fn($s)=>Cases::STATES[$s],$targets))?:'پایان روند'); ?></span></div><?php endforeach;
endif; if($view==='system'): ?><div class="controls"><?php button(admin_url('users.php'),'کاربران و نقش‌ها','secondary');button(admin_url('admin.php?page=qb-security'),'تنظیمات ورود','secondary');button(admin_url('site-health.php'),'سلامت وردپرس','secondary'); ?></div><p><?php echo esc_html('نسخه پایگاه داده '.$number(Schema::VERSION).' · '.(Delivery::ready()?'ارسال کد آماده است':'ارسال کد در دسترس نیست')); ?></p><h2>رویدادهای امنیتی</h2>
<?php $rows=ControlCenter::audit($filters+['case_ref'=>$filters['ref']],$page); if(!$rows){$empty();}foreach(array_slice($rows,0,20) as $r): ?><div class="work-stat"><bdi><?php echo esc_html($r->event); ?></bdi><span><?php echo esc_html($r->outcome.' · '.$number($r->actor).' · '.$time($r->created)); ?></span></div><?php endforeach;$pageControls($rows);
endif; if($view==='customers'): button(admin_url('admin.php?page=qb-customers'),'فهرست مشتریان');endif; ?></section></div><?php get_footer(); ?>
