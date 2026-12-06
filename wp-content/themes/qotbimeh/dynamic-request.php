<?php
namespace Qotbimeh\Theme;
use Qotbimeh\Core\{Forms,Portal,CasePortal,FormRequests,FormSchema};
defined('ABSPATH')||exit;
get_header();?>
<section class="request-shell reading-page"><h1><?php echo esc_html($schema['title']); ?></h1>
<?php if($schema['description']): ?><p class="deck"><?php echo esc_html($schema['description']); ?></p><?php endif;
if($notice): ?><p class="notice" role="<?php echo $errors?'alert':'status'; ?>"><?php echo esc_html($notice); ?></p><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="request-form" novalidate>
<?php wp_nonce_field(Portal::nonce_action().$token.':'.$service,'_wpnonce',false); ?>
<input type="hidden" name="revision" value="<?php echo absint($r->revision??0); ?>">
<?php if(!$r): ?><p><?php echo nl2br(esc_html($schema['instructions'])); ?></p><input type="hidden" name="token" value="<?php echo esc_attr(wp_generate_uuid4()); ?>"><button class="btn primary" name="intent" value="start">آغاز درخواست</button>
<?php elseif(!FormRequests::current($v,$r)): ?><p class="notice">این نسخه برای ارسال بسته شده است. پاسخ‌ها به نسخه جدید منتقل نمی‌شوند.</p>
<?php if(Forms::available($v->service)){button(CasePortal::url('request',['service'=>$v->service]),'شروع درخواست تازه');}
elseif(get_post_status($v->service)==='publish'){button(CasePortal::url('intake',['service'=>$v->service]),'بازگشت به مشاوره');}
else{echo '<p>این خدمت اکنون در دسترس نیست.</p>';}
; ?>
<?php elseif($r->state==='review'): ?><h2>بازبینی درخواست</h2>
<?php $eval=FormSchema::evaluate($schema,$raw,FormRequests::fileNames($files));foreach($eval['answers'] as $key=>$answer): ?><div class="answer-row"><strong><?php echo esc_html($eval['active'][$key]['label']); ?></strong><span><?php echo esc_html(FormRequests::display($eval['active'][$key],$answer)); ?></span></div><?php endforeach; ?>
<div class="controls"><button class="btn primary" name="intent" value="submit">تأیید و ثبت پرونده</button><button class="btn secondary" name="intent" value="prev">ویرایش پاسخ‌ها</button></div>
<?php else: ?>
<?php if($schema['instructions']): ?><p><?php echo nl2br(esc_html($schema['instructions'])); ?></p><?php endif;
if($schema['mode']==='steps'): ?><p role="status">مرحله <?php echo $idx+1; ?> از <?php echo count($schema['steps']); ?></p><progress value="<?php echo $idx+1; ?>" max="<?php echo count($schema['steps']); ?>"></progress><?php endif; ?>
<div data-form-definition="<?php echo esc_attr(Forms::json($schema)); ?>" data-prior="<?php echo esc_attr(Forms::json($raw)); ?>"><?php include __DIR__.'/parts/form-fields.php'; ?></div>
<div class="controls"><button class="btn primary" name="intent" value="next">ادامه و بازبینی</button><?php if($idx>0): ?><button class="btn secondary" name="intent" value="prev">مرحله قبل</button><?php endif; ?><button class="btn tonal" name="intent" value="save">ذخیره پیش‌نویس</button></div>
<?php endif; if($r): ?><details><summary>حذف پیش‌نویس</summary><label><input type="checkbox" name="confirm" value="1"> حذف این درخواست را تأیید می‌کنم.</label><button class="btn danger" name="intent" value="discard">حذف درخواست</button></details><?php endif; ?></form></section><?php get_footer(); ?>
