<?php
namespace Qotbimeh\Core;

final class Operations {
	private static function admin(): bool { return current_user_can( 'manage_options' ); }
	public static function boot(): void {
		add_action( 'admin_menu', static function () {
			$cap = self::admin() ? 'manage_options' : 'qb_staff';
			add_menu_page( 'عملیات بیمه', 'عملیات بیمه', $cap, 'qb-operations', array( self::class, 'directory' ), 'dashicons-id' );
			if ( self::admin() || current_user_can( 'qb_customers' ) ) {
				add_submenu_page( 'qb-operations','مشتریان','مشتریان', $cap,'qb-customers',array( self::class,'directory' ) );
			}
			if ( self::admin() || current_user_can( 'qb_staff_status' ) ) {
				add_submenu_page( 'qb-operations','کارکنان','کارکنان',$cap,'qb-staff',array( self::class,'directory' ) );
			}
			add_submenu_page( 'qb-operations','امنیت ورود','امنیت ورود','manage_options','qb-security',array( self::class,'settings' ) );
		} );
		add_action( 'admin_post_qb_status', array( self::class, 'change' ) );
		add_action( 'admin_post_qb_auth_settings', static function () {
			if ( ! self::admin() ) { wp_die( '', '', array( 'response'=>403 ) ); }
			check_admin_referer( 'qb_auth_settings' );
			$length = (int) Portal::input( 'length' ); $ttl = (int) Portal::input( 'ttl' );
			if ( $length < 6 || $length > 8 || $ttl < 60 || $ttl > 300 ) { wp_die( 'مقدار نامعتبر است.' ); }
			update_option( 'qb_otp_length', $length ); update_option( 'qb_otp_ttl', $ttl );
			update_option( 'qb_otp_provider', sanitize_key( Portal::input( 'provider' ) ) );
			Access::audit( 'auth_settings' ); wp_safe_redirect( admin_url( 'admin.php?page=qb-security' ) ); exit;
		} );
	}
	public static function change(): void {
		$id = absint( Portal::input( 'target' ) );
		$user = get_userdata( $id );
		if ( ! Access::can_manage( $user ) ) { Access::audit( 'status_denied', $id, 'denied' ); wp_die( 'دسترسی مجاز نیست.', '', array( 'response'=>403 ) ); }
		check_admin_referer( 'qb_status_' . $id );
		$status = Portal::input( 'status' );
		if ( ! in_array( $status, array( 'active','suspended' ), true ) ) { wp_die( 'وضعیت نامعتبر است.' ); }
		update_user_meta( $id, '_qb_status', $status );
		if ( 'suspended' === $status ) {
			\WP_Session_Tokens::get_instance( $id )->destroy_all();
			$identity = MobileAuth::identity( $id );
			if ( $identity ) { global $wpdb; $wpdb->delete( $wpdb->prefix . 'qb_challenge', array( 'mobile' => $identity->mobile ) ); }
		}
		Access::audit( $status, $id );
		wp_safe_redirect( admin_url( 'admin.php?page=' . ( Access::customer( $user ) ? 'qb-customers' : 'qb-staff' ) ) ); exit;
	}
	public static function directory(): void {
		$page = sanitize_key( $_GET['page'] ?? '' );
		$staff = 'qb-staff' === $page;
		if ( ! self::admin() && ! current_user_can( $staff ? 'qb_staff_status' : 'qb_customers' ) ) {
			if ( 'qb-operations' === $page && current_user_can( 'qb_staff' ) ) { echo '<div class="wrap"><h1>میز کارشناس</h1><p>هنوز پرونده‌ای به شما ارجاع نشده است.</p></div>'; return; }
			wp_die( '', '', array( 'response'=>403 ) );
		}
		$term = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		$status = sanitize_key( $_GET['status'] ?? '' );
		$number = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$args = array( 'role__in' => $staff ? array( 'qb_expert','qb_manager' ) : array('qb_customer'), 'number'=>25, 'paged'=>$number, 'orderby'=>'ID','order'=>'DESC' );
		if ( $term ) {
			$mobile = MobileAuth::normalize( $term );
			if ( $mobile && ! $staff ) {
				global $wpdb;
				$id = $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM %i WHERE mobile=%s', $wpdb->prefix . 'qb_identity', $mobile ) );
				$args['include'] = array( $id ?: -1 );
			} else {
				// Search native login/display name/email and application profile names.
				global $wpdb;
				$like = '%' . $wpdb->esc_like( $term ) . '%';
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT u.ID FROM %i u LEFT JOIN %i m ON m.user_id=u.ID AND m.meta_key IN ('first_name','last_name') WHERE u.user_login LIKE %s OR u.display_name LIKE %s OR u.user_email LIKE %s OR m.meta_value LIKE %s", $wpdb->users,$wpdb->usermeta,$like,$like,$like,$like ) );
				$args['include'] = $ids ?: array(-1);
			}
		}
		if ( 'suspended' === $status ) { $args['meta_key'] = '_qb_status'; $args['meta_value'] = 'suspended'; }
		if ( 'active' === $status ) { $args['meta_query'] = array( 'relation'=>'OR',array('key'=>'_qb_status','compare'=>'NOT EXISTS'),array('key'=>'_qb_status','value'=>'active') ); }
		$query = new \WP_User_Query( $args );
		?>
		<div class="wrap" dir="rtl"><h1><?php echo $staff ? 'کارکنان بیمه' : 'مشتریان بیمه'; ?></h1>
		<?php if ( $staff && self::admin() && current_user_can('create_users') ) : ?><a class="button" href="<?php echo esc_url(admin_url('user-new.php')); ?>">افزودن کارمند</a><?php endif; ?>
		<form method="get"><input type="hidden" name="page" value="<?php echo esc_attr($page); ?>"><label>جستجو <input name="s" value="<?php echo esc_attr($term); ?>"></label>
		<label>وضعیت <select name="status"><?php foreach(array(''=>'همه','active'=>'فعال','suspended'=>'معلق') as $value=>$label) { printf('<option value="%s" %s>%s</option>',esc_attr($value),selected($value,$status,false),esc_html($label)); } ?></select></label> <button class="button">نمایش</button></form>
		<table class="widefat striped"><thead><tr><th>نام</th><th>اطلاعات حساب</th><th>آخرین ورود (UTC)</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
		<?php foreach ( $query->get_results() as $u ) :
			if ( ! $staff && ! Access::customer($u) ) { continue; }
			$identity = MobileAuth::identity($u->ID); $paused = Access::suspended($u->ID);
			?>
			<tr><td><?php echo esc_html(trim($u->first_name.' '.$u->last_name) ?: $u->display_name); ?></td>
			<td><details><summary>مشخصات حساب</summary><?php echo esc_html(implode(' · ',array_filter(array($identity ? $identity->mobile : '',$u->user_email,$u->user_registered)))); ?></details></td>
			<td><?php echo esc_html(get_user_meta($u->ID,'_qb_last_login',true) ?: '—'); ?></td><td><?php echo $paused ? 'معلق' : 'فعال'; ?></td>
			<td><?php if ( current_user_can('edit_user',$u->ID) && self::admin() ) : ?><a class="button" href="<?php echo esc_url(get_edit_user_link($u->ID)); ?>">ویرایش</a><?php endif; ?>
			<?php if ( Access::can_manage($u) ) : ?><form style="display:inline" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<?php wp_nonce_field('qb_status_'.$u->ID); ?><input type="hidden" name="action" value="qb_status"><input type="hidden" name="target" value="<?php echo absint($u->ID); ?>"><input type="hidden" name="status" value="<?php echo $paused ? 'active':'suspended'; ?>"><button class="button"><?php echo $paused ? 'فعال‌سازی':'تعلیق'; ?></button></form><?php endif; ?></td></tr>
		<?php endforeach; ?></tbody></table>
		<?php echo wp_kses_post(paginate_links(array('base'=>add_query_arg('paged','%#%'),'format'=>'','total'=>ceil($query->get_total()/25),'current'=>$number))); ?></div><?php
	}

	public static function settings(): void {
		if ( ! self::admin() ) { wp_die('', '', array('response'=>403)); }
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT event,actor,target,outcome,created FROM %i ORDER BY id DESC LIMIT 25', $wpdb->prefix.'qb_audit' ) );
		?><div class="wrap" dir="rtl"><h1>امنیت و احراز هویت</h1><p><?php echo Delivery::ready() ? 'انتقال کد آماده است.' : 'سرویس ارسال کد در دسترس نیست.'; ?></p>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('qb_auth_settings'); ?><input type="hidden" name="action" value="qb_auth_settings">
		<p><label>شناسه سرویس ارسال <input dir="ltr" name="provider" value="<?php echo esc_attr(get_option('qb_otp_provider','')); ?>"></label></p>
		<p><label>تعداد ارقام <input type="number" name="length" min="6" max="8" value="<?php echo MobileAuth::length(); ?>"></label></p>
		<p><label>اعتبار به ثانیه <input type="number" name="ttl" min="60" max="300" value="<?php echo MobileAuth::ttl(); ?>"></label></p>
		<?php submit_button('ذخیره تنظیمات'); ?></form><h2>رویدادهای اخیر</h2><table class="widefat striped"><thead><tr><th>رویداد</th><th>شناسه کاربر</th><th>شناسه هدف</th><th>نتیجه</th><th>زمان UTC</th></tr></thead><tbody>
		<?php foreach($rows as $row) { echo '<tr>'; foreach($row as $value) { echo '<td>'.esc_html($value).'</td>'; } echo '</tr>'; } ?></tbody></table></div><?php
	}
}
