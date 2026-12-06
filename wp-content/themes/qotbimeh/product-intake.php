<?php namespace Qotbimeh\Theme;
defined('ABSPATH')||exit;get_header();?>
<section class="request-shell reading-page"><h1><?php echo esc_html($d['title']);?></h1><p><?php echo esc_html($d['company'].' · '.($d['plans'][$plan]['label']??$d['service_title']));?></p>
<form method="post" class="request-form"><?php wp_nonce_field($action);?><input type="hidden" name="token" value="<?php echo esc_attr(wp_generate_uuid4());?>">
<?php if(!$d['form_version']):?><label>شرح درخواست<textarea name="body" maxlength="3000"></textarea></label><?php endif;?>
<p><?php echo nl2br(esc_html($d['terms']));?></p><label><input type="checkbox" required name="accept" value="1"> شرایط درخواست را مطالعه کردم.</label>
<button class="btn primary"><?php echo $d['form_version']?'ادامه و تکمیل فرم':'ثبت درخواست';?></button></form></section><?php get_footer();?>
