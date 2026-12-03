<?php
namespace Qotbimeh\Theme;
use Qotbimeh\Core\{Cases,CasePortal};
defined('ABSPATH') || exit;
[$summary,$actions,$pending,$unread]=Cases::dashboard();
?>
<div class="case-summary">
<div class="case-overview"><div class="case-metric"><?php icon('documents'); ?><h3>پرونده‌های من</h3>
<p><?php echo esc_html(number_format_i18n($summary->total)); ?> پرونده فعال</p></div>
<div class="controls"><?php button(CasePortal::url('cases'),'مشاهده پرونده‌ها'); button(CasePortal::url('intake'),'درخواست مشاوره','tonal'); ?></div></div>
<?php if ($actions): ?><h3>نیازمند پاسخ شما</h3><?php foreach ($actions as $item) { button(CasePortal::url('case',['ref'=>$item->ref]),$item->title,'tonal'); } endif; ?>
<?php if ($pending): ?><h3>مدارک درخواستی</h3><?php foreach ($pending as $item) { button(CasePortal::url('case',['ref'=>$item->ref]).'#documents',$item->title,'secondary'); } endif; ?>
<h3>آخرین فعالیت</h3>
<?php $items=Cases::notices(); if (!$items): ?><p>هنوز فعالیتی ثبت نشده است.</p><?php endif;
foreach (array_slice($items,0,3) as $item): ?><p><a href="<?php echo esc_url(CasePortal::url('case',['ref'=>$item->ref])); ?>"><?php echo esc_html(Cases::EVENTS[$item->event]); ?></a></p><?php endforeach; ?>
<div class="controls"><?php button(CasePortal::url('finance'),'سفارش‌ها و پیشنهادها','secondary'); button(CasePortal::url('alerts'),'اعلان‌ها ('.number_format_i18n($unread->total).')','secondary'); button(get_post_type_archive_link('qb_service'),'خدمات بیمه','ghost'); ?></div></div>
<?php
if(!class_exists(\Qotbimeh\Core\Forms::class)){return;}
$drafts=Cases::rows("SELECT r.token,r.updated,v.schema_json FROM %i r JOIN %i v ON v.id=r.version_id WHERE r.owner=%d AND r.state IN ('draft','review') ORDER BY r.updated DESC LIMIT 10",Cases::table('requests'),Cases::table('form_versions'),get_current_user_id());
if($drafts): ?><h3>درخواست‌های ناتمام</h3><?php foreach($drafts as $draft){button(CasePortal::url('request',['draft'=>$draft->token]),json_decode($draft->schema_json,true)['title'],'secondary');}endif; ?>
