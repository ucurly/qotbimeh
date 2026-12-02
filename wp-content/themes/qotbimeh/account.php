<?php
namespace Qotbimeh\Theme;
use Qotbimeh\Core\{Portal,MobileAuth,Delivery};
defined( 'ABSPATH' ) || exit;
$route = Portal::$route;
$labels = array( 'login'=>'ورود با موبایل','verify'=>'تأیید شماره موبایل','complete'=>'تکمیل پروفایل','account'=>'حساب من','settings'=>'تنظیمات حساب','logout'=>'خروج از حساب' );
if ( ! isset( $labels[$route] ) ) { return; }
$user = wp_get_current_user();
$identity = $user->exists() ? MobileAuth::identity( $user->ID ) : null;
wp_enqueue_script( 'qb-account', get_template_directory_uri().'/assets/account.js', array(), '0.4.0', array('strategy'=>'defer') );
get_header();
?>
<section class="identity-panel reading-page">
<div class="filemark"><?php icon( in_array($route,array('login','verify'),true) ? 'shield':'user' ); ?></div>
<h1><?php echo esc_html($labels[$route]); ?></h1>
<?php if ( Portal::$notice ) : ?><p class="notice error" role="alert"><?php echo esc_html(Portal::$notice); ?></p><?php endif; ?>
<?php if ( 'account' === $route ) : ?>
<?php if ( isset($_GET['saved']) ) : ?><p role="status" class="notice">اطلاعات حساب ذخیره شد.</p><?php endif; ?>
<h2><?php echo esc_html(trim($user->first_name.' '.$user->last_name)); ?></h2>
<?php get_template_part('template-parts/case-dashboard'); ?>
<details class="case-profile"><summary>اطلاعات و تنظیمات حساب</summary><dl><dt>موبایل تأییدشده</dt><dd dir="ltr"><?php echo esc_html($identity->mobile ?? '—'); ?></dd>
<dt>ایمیل</dt><dd><?php echo esc_html($user->user_email ?: 'ثبت نشده'); ?></dd></dl>
<div class="controls"><?php button(Portal::url('settings'),'ویرایش حساب'); button(Portal::url('logout'),'خروج','secondary'); ?></div>
</details>
<?php elseif ( in_array($route,array('login','verify'),true) && ! Delivery::ready() ) : ?>
<p class="notice">ارسال کد در حال حاضر در دسترس نیست. لطفاً بعداً تلاش کنید.</p>
<?php else : ?>
<form method="post" action="<?php echo esc_url(Portal::url($route)); ?>" class="identity-form">
<?php wp_nonce_field(Portal::nonce_action(),'_wpnonce',false); ?>
<?php if ( 'login' === $route ) : ?>
<p>با کد یک‌بارمصرف وارد حساب خود شوید.</p><label>شماره موبایل<input name="mobile" type="tel" dir="ltr" inputmode="tel" autocomplete="tel" maxlength="30" required></label>
<button class="btn primary">دریافت کد</button>
<?php elseif ( 'verify' === $route ) : ?>
<label>کد پیامک‌شده<input class="otp" name="code" type="text" dir="ltr" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9۰-۹٠-٩]{6,8}" minlength="6" maxlength="8" required></label>
<button class="btn primary">تأیید و ورود</button>
<?php elseif ( 'logout' === $route ) : ?>
<button class="btn primary">تأیید خروج</button>
<?php else : ?>
<label>نام<input name="first_name" autocomplete="given-name" maxlength="60" value="<?php echo esc_attr($user->first_name); ?>" required></label>
<label>نام خانوادگی<input name="last_name" autocomplete="family-name" maxlength="60" value="<?php echo esc_attr($user->last_name); ?>" required></label>
<label>ایمیل (اختیاری)<input type="email" dir="ltr" name="email" autocomplete="email" value="<?php echo esc_attr($user->user_email); ?>"></label>
<?php foreach(['sms'=>'پیامک','email'=>'ایمیل'] as $channel=>$label): ?><label><input type="checkbox" name="notify_<?php echo esc_attr($channel);?>" value="1" <?php checked('1',get_user_meta($user->ID,'_qb_channel_'.$channel,true));?>> اطلاع‌رسانی پرونده با <?php echo esc_html($label);?></label><?php endforeach;?>
<label><input type="checkbox" name="reminders" value="1" <?php checked('1',get_user_meta($user->ID,'_qb_reminders',true)); ?>> یادآوری تمدید در آینده</label>
<button class="btn primary">ذخیره اطلاعات</button>
<?php endif; ?></form>
<?php if ( 'verify' === $route ) : ?><div class="controls"><form method="post" action="<?php echo esc_url(Portal::url('verify')); ?>">
<?php wp_nonce_field(Portal::nonce_action(),'_wpnonce',false); ?><input type="hidden" name="intent" value="resend"><button class="btn secondary" data-resend="<?php echo MobileAuth::cooldown(); ?>">ارسال دوباره</button></form>
<a class="btn ghost" href="<?php echo esc_url(Portal::url('login')); ?>">تغییر شماره</a></div><?php endif; ?>
<?php endif; ?></section><?php get_footer(); ?>
