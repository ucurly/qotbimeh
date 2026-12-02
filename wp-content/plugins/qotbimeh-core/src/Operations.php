<?php
namespace Qotbimeh\Core;

final class Operations {
	private static function admin(): bool { return current_user_can( 'manage_options' ); }
	public static function boot(): void {
		add_action( 'admin_menu', static function () {
			if ( ! Schema::ready() ) { return; }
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
			if ( ! Schema::ready() || ! self::admin() ) { wp_die( '', '', array( 'response'=>403 ) ); }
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
		if ( ! Schema::ready() || ! Access::can_manage( $user ) ) { Access::audit( 'status_denied', $id, 'denied' ); wp_die( 'دسترسی مجاز نیست.', '', array( 'response'=>403 ) ); }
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
			if ( 'qb-operations' === $page && current_user_can( 'qb_staff' ) ) { echo '<div class="wrap"><h1>میز کارشناس</h1><p><a href="' . esc_url(Portal::url('cases')) . '">مشاهده پرونده‌های من</a></p></div>'; return; }
			wp_die( '', '', array( 'response'=>403 ) );
		}
		// Keep personal search terms out of URLs, access logs and referrers.
		$term = sanitize_text_field( Portal::input( 's' ) );
		$status = sanitize_key( Portal::input( 'status' ) );
		$number = max( 1, absint( Portal::input( 'paged' ) ) );
		$args = array(
			'role__in' => $staff ? array( 'qb_expert', 'qb_manager' ) : array( 'qb_customer' ),
			'number' => 25, 'paged' => $number, 'orderby' => 'ID', 'order' => 'DESC',
		);
		$search = static function ( $query ) use ( $term ) {
			global $wpdb;
			$like = '%' . $wpdb->esc_like( $term ) . '%';
			$query->query_where .= $wpdb->prepare(
				" AND (user_login LIKE %s OR display_name LIKE %s OR user_email LIKE %s
				OR EXISTS (SELECT 1 FROM %i n WHERE n.user_id=%i.ID AND n.meta_key IN ('first_name','last_name') AND n.meta_value LIKE %s)
				OR EXISTS (SELECT 1 FROM %i i WHERE i.user_id=%i.ID AND i.mobile=%s))",
				$like, $like, $like, $wpdb->usermeta, $wpdb->users, $like,
				$wpdb->prefix . 'qb_identity', $wpdb->users, MobileAuth::normalize( $term )
			);
		};
		if ( 'suspended' === $status ) { $args['meta_key'] = '_qb_status'; $args['meta_value'] = 'suspended'; }
		if ( 'active' === $status ) { $args['meta_query'] = array( 'relation'=>'OR',array('key'=>'_qb_status','compare'=>'NOT EXISTS'),array('key'=>'_qb_status','value'=>'active') ); }
		if ( $term !== '' ) { add_action( 'pre_user_query', $search ); }
		try {
			$query = new \WP_User_Query( $args );
		} finally {
			remove_action( 'pre_user_query', $search );
		}
		$mobiles=[];
		$ids=array_map('intval',wp_list_pluck($query->get_results(),'ID'));
		if ($ids) {
			update_meta_cache('user',$ids);
			foreach (Cases::rows('SELECT user_id,mobile FROM %i WHERE user_id IN ('.implode(',',$ids).')',Cases::table('identity')) as $record) {
				$mobiles[$record->user_id]=$record;
			}
		}
		?>
		<div class="wrap" dir="rtl"><h1><?php echo $staff ? 'کارکنان بیمه' : 'مشتریان بیمه'; ?></h1>
		<?php if ( $staff && self::admin() && current_user_can('create_users') ) : ?><a class="button" href="<?php echo esc_url(admin_url('user-new.php')); ?>">افزودن کارمند</a><?php endif; ?>
		<form method="post" id="qb-filter"><label>جستجو <input name="s" value="<?php echo esc_attr($term); ?>"></label>
		<label>وضعیت <select name="status"><?php foreach(array(''=>'همه','active'=>'فعال','suspended'=>'معلق') as $value=>$label) { printf('<option value="%s" %s>%s</option>',esc_attr($value),selected($value,$status,false),esc_html($label)); } ?></select></label> <button class="button">نمایش</button></form>
		<table class="widefat striped"><thead><tr><th>نام</th><th>اطلاعات حساب</th><th>آخرین ورود</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
		<?php foreach ( $query->get_results() as $u ) :
			if ( ! $staff && ! Access::customer($u) ) { continue; }
			$identity = $mobiles[$u->ID]??null; $paused = Access::suspended($u->ID);
			?>
			<tr><td><?php echo esc_html(trim($u->first_name.' '.$u->last_name) ?: $u->display_name); ?></td>
			<td><details><summary>مشخصات حساب</summary><?php echo esc_html(implode(' · ',array_filter(array($identity ? $identity->mobile : '',$u->user_email,PersianDate::stamp($u->user_registered),$staff?'':($u->first_name && $u->last_name?'پروفایل کامل':'پروفایل ناقص'))))); ?></details></td>
			<td><?php echo esc_html(PersianDate::stamp((string)get_user_meta($u->ID,'_qb_last_login',true))); ?></td><td><?php echo $paused ? 'معلق' : 'فعال'; ?></td>
			<td><?php if ( current_user_can('edit_user',$u->ID) && self::admin() ) : ?><a class="button" href="<?php echo esc_url(get_edit_user_link($u->ID)); ?>">ویرایش</a><?php endif; ?>
			<?php if (!$staff && Cases::manager()) : ?><a class="button" href="<?php echo esc_url(ControlCenter::url('queue',['customer'=>$u->ID])); ?>">سوابق پرونده</a> <a class="button" href="<?php echo esc_url(ControlCenter::url('activity',['customer'=>$u->ID])); ?>">فعالیت اخیر</a><?php endif; ?>
			<?php if (!$staff && !$paused && $identity && Cases::manager()) : ?><a class="button" href="<?php echo esc_url(CasePortal::url('intake',['customer'=>$u->ID])); ?>">ثبت پرونده</a><?php endif; ?>
			<?php if ( Access::can_manage($u) ) : ?><form style="display:inline" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<?php wp_nonce_field('qb_status_'.$u->ID); ?><input type="hidden" name="action" value="qb_status"><input type="hidden" name="target" value="<?php echo absint($u->ID); ?>"><input type="hidden" name="status" value="<?php echo $paused ? 'active':'suspended'; ?>"><button class="button"><?php echo $paused ? 'فعال‌سازی':'تعلیق'; ?></button></form><?php endif; ?></td></tr>
		<?php endforeach; ?></tbody></table>
		<?php if ( $number > 1 ) : ?><button class="button" form="qb-filter" name="paged" value="<?php echo $number - 1; ?>">قبلی</button><?php endif; ?>
		<?php if ( $number * 25 < $query->get_total() ) : ?><button class="button" form="qb-filter" name="paged" value="<?php echo $number + 1; ?>">بعدی</button><?php endif; ?></div><?php
	}

	public static function settings(): void {
		if ( ! Schema::ready() || ! self::admin() ) { wp_die('', '', array('response'=>403)); }
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT event,actor,target,outcome,created FROM %i ORDER BY id DESC LIMIT 25', $wpdb->prefix.'qb_audit' ) );
		?><div class="wrap" dir="rtl"><h1>امنیت و احراز هویت</h1><p><?php echo Delivery::ready() ? 'انتقال کد آماده است.' : 'سرویس ارسال کد در دسترس نیست.'; ?></p>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('qb_auth_settings'); ?><input type="hidden" name="action" value="qb_auth_settings">
		<p><label>شناسه سرویس ارسال <input dir="ltr" name="provider" value="<?php echo esc_attr(get_option('qb_otp_provider','')); ?>"></label></p>
		<p><label>تعداد ارقام <input type="number" name="length" min="6" max="8" value="<?php echo MobileAuth::length(); ?>"></label></p>
		<p><label>اعتبار به ثانیه <input type="number" name="ttl" min="60" max="300" value="<?php echo MobileAuth::ttl(); ?>"></label></p>
		<?php submit_button('ذخیره تنظیمات'); ?></form><h2>رویدادهای اخیر</h2><table class="widefat striped"><thead><tr><th>رویداد</th><th>شناسه کاربر</th><th>شناسه هدف</th><th>نتیجه</th><th>زمان محلی</th></tr></thead><tbody>
		<?php foreach($rows as $row) { $row->created=PersianDate::stamp($row->created); echo '<tr>'; foreach($row as $value) { echo '<td>'.esc_html($value).'</td>'; } echo '</tr>'; } ?></tbody></table></div><?php
	}
}
