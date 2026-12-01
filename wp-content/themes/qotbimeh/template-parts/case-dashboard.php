<?php
namespace Qotbimeh\Theme;
use Qotbimeh\Core\{Cases,CasePortal};
defined('ABSPATH') || exit;
$id=Cases::actor();
$actions=Cases::rows("SELECT ref,title FROM %i WHERE customer=%d AND status IN ('documents','response') ORDER BY updated DESC LIMIT 4",Cases::table('cases'),$id);
$summary=Cases::rows("SELECT COUNT(*) AS total FROM %i WHERE customer=%d AND status NOT IN ('closed','completed','cancelled')",Cases::table('cases'),$id)[0];
$pending=Cases::rows("SELECT c.ref,d.title FROM %i d JOIN %i c ON c.id=d.case_id WHERE c.customer=%d AND d.visibility='request' AND d.state IN ('requested','rejected') ORDER BY d.id DESC LIMIT 4",Cases::table('documents'),Cases::table('cases'),$id);
$unread=Cases::rows('SELECT COUNT(*) AS total FROM %i WHERE recipient=%d AND unread=1',Cases::table('notifications'),$id)[0];
?>
<div class="case-summary">
<h3>پرونده‌های من</h3>
<p><?php echo esc_html(number_format_i18n($summary->total)); ?> پرونده فعال</p>
<div class="controls"><?php button(CasePortal::url('cases'),'مشاهده پرونده‌ها'); button(CasePortal::url('intake'),'درخواست مشاوره','tonal'); ?></div>
<?php if ($actions): ?><h3>نیازمند پاسخ شما</h3><?php foreach ($actions as $item) { button(CasePortal::url('case',['ref'=>$item->ref]),$item->title,'tonal'); } endif; ?>
<?php if ($pending): ?><h3>مدارک درخواستی</h3><?php foreach ($pending as $item) { button(CasePortal::url('case',['ref'=>$item->ref]).'#documents',$item->title,'secondary'); } endif; ?>
<h3>آخرین فعالیت</h3>
<?php $items=Cases::notices(); if (!$items): ?><p>هنوز فعالیتی ثبت نشده است.</p><?php endif;
foreach (array_slice($items,0,3) as $item): ?><p><a href="<?php echo esc_url(CasePortal::url('case',['ref'=>$item->ref])); ?>"><?php echo esc_html(Cases::EVENTS[$item->event]); ?></a></p><?php endforeach; ?>
<div class="controls"><?php button(CasePortal::url('alerts'),'اعلان‌ها ('.number_format_i18n($unread->total).')','secondary'); button(get_post_type_archive_link('qb_service'),'خدمات بیمه','ghost'); ?></div></div>
