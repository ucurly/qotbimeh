<?php
namespace Qotbimeh\Core;

final class Portal {
	public const ROUTES = array( 'login','verify','complete','account','settings','logout','staff','cases','case','intake','alerts','file','request','finance' );
	public static string $route = '';
	public static string $notice = '';
	private const BROWSER = 'qb_browser';
	private const TICKET = 'qb_ticket';

	public static function boot(): void {
		add_action( 'init', array( self::class, 'rewrite' ) );
		add_filter( 'query_vars', static function ( $vars ) { $vars[] = 'qb_app'; return $vars; } );
		add_action( 'template_redirect', array( self::class, 'dispatch' ), 0 );
	}
	public static function rewrite(): void {
		add_rewrite_rule( '^account/(' . implode( '|', self::ROUTES ) . ')/?$', 'index.php?qb_app=$matches[1]', 'top' );
	}
	public static function url( $route ): string {
		return get_option( 'permalink_structure' ) ? home_url( '/account/' . $route . '/' ) : add_query_arg( 'qb_app', $route, home_url( '/' ) );
	}
	private static function go( $route ): void {
		$url=self::url($route);
		if ($route==='account' && !empty($_COOKIE['qb_intake_service'])) {
			$service=absint(is_string($_COOKIE['qb_intake_service'])?$_COOKIE['qb_intake_service']:0);
			self::cookie('qb_intake_service','',time()-3600);
			if (get_post_type($service)==='qb_service' && get_post_status($service)==='publish') { $url=add_query_arg('service',$service,self::url('intake')); }
		}
		if($route==='account'&&!empty($_COOKIE['qb_product_intent'])){
			$params=json_decode(wp_unslash((string)$_COOKIE['qb_product_intent']),true);self::cookie('qb_product_intent','',time()-3600);
			if(is_array($params)){$url=CasePortal::url('intake',['product'=>absint($params['product']??0),'version'=>absint($params['version']??0),'plan'=>sanitize_key($params['plan']??'')]);}
		}
		wp_safe_redirect( $url, 303 ); exit;
	}
	private static function cookie( $name, $value, $expiry ): void {
		setcookie( $name, $value, array( 'expires' => $expiry, 'path' => COOKIEPATH ?: '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' ) );
		$_COOKIE[$name] = $value;
	}
	private static function browser(): string {
		return is_string( $_COOKIE[self::BROWSER] ?? null ) && preg_match( '/^[a-f0-9]{64}$/D', $_COOKIE[self::BROWSER] ) ? $_COOKIE[self::BROWSER] : '';
	}
	public static function nonce_action(): string {
		return 'qb_form:' . self::$route . ':' . self::browser();
	}
	public static function input( $name ): string {
		return isset( $_POST[$name] ) && is_string( $_POST[$name] ) ? trim( wp_unslash( $_POST[$name] ) ) : '';
	}
	public static function complete(): bool {
		$u = wp_get_current_user();
		return '' !== (string) $u->first_name && '' !== (string) $u->last_name;
	}
	private static function fail( $message, $status = 403 ): void {
		status_header( $status ); wp_die( esc_html( $message ), '', array( 'response' => $status ) );
	}
	public static function dispatch(): void {
		$route = get_query_var( 'qb_app' );
		if ( ! in_array( $route, self::ROUTES, true ) ) { return; }
		self::$route = $route;
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		if ( ! is_ssl() && ! in_array( wp_get_environment_type(), array( 'local','development' ), true ) ) { self::fail( 'اتصال امن لازم است.', 503 ); }
		if ( ! Schema::ready() ) { self::fail( 'سرویس حساب در دسترس نیست.', 503 ); }
		$template = locate_template( 'account.php' );
		if ( ! $template ) { self::fail( 'بخش حساب در دسترس نیست.', 503 ); }
		if ( ! self::browser() ) {
			if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) { self::fail( 'فرم را دوباره باز کنید.' ); }
			self::cookie( self::BROWSER, bin2hex( random_bytes(32) ), time()+DAY_IN_SECONDS );
		}
		$public = in_array( $route, array( 'login','verify' ), true );
		$user = wp_get_current_user();
		if ( 'staff' === $route ) {
			if ( ! $user->exists() ) { wp_safe_redirect( wp_login_url( self::url( 'staff' ) ) ); exit; }
			if ( ! current_user_can( 'qb_staff' ) && ! current_user_can( 'manage_options' ) ) { Access::audit( 'staff_denied', 0, 'denied' ); self::fail( 'دسترسی مجاز نیست.' ); }
			ControlCenter::dispatch();
		}
		if($route==='finance' && $user->exists() && Cases::staff()){FinancePortal::dispatch();}
		$case_route = in_array($route,['cases','case','intake','alerts','file','request'],true);
		if ($case_route && $user->exists() && Cases::staff() && !Access::suspended($user->ID)) {
			CasePortal::dispatch();
		}
		if ( $user->exists() && ( ! Access::customer( $user ) || Access::suspended( $user->ID ) ) ) { self::fail( 'این بخش ویژه مشتریان است.' ); }
		if ( $user->exists() ) {
			$session = \WP_Session_Tokens::get_instance( $user->ID )->get( wp_get_session_token() );
			if ( empty( $session['qb_mobile'] ) || ! MobileAuth::identity( $user->ID ) ) {
				wp_clear_auth_cookie();
				self::go( 'login' );
			}
		}
		if ( ! $public && ! $user->exists() ) {
			if($route==='intake'&&CasePortal::query('product')){self::cookie('qb_product_intent',wp_json_encode(['product'=>absint(CasePortal::query('product')),'version'=>absint(CasePortal::query('version')),'plan'=>sanitize_key(CasePortal::query('plan'))]),time()+900);}
			if ($route==='intake' && ($service=absint(CasePortal::query('service')))) { self::cookie('qb_intake_service',(string)$service,time()+900); }
			self::go( 'login' );
		}
		if ( $public && $user->exists() ) { self::go( 'account' ); }
		if ( ( $case_route || in_array( $route, array( 'account','settings' ), true ) ) && ! self::complete() ) { self::go( 'complete' ); }

		if($route==='finance'){if(!self::complete()){self::go('complete');}FinancePortal::dispatch();}
		if ($case_route) { CasePortal::dispatch(); }
		if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			if ( ! wp_verify_nonce( self::input( '_wpnonce' ), self::nonce_action() ) ) { self::fail( 'اعتبار فرم پایان یافته است.' ); }
			self::submit();
		}
		if ( 'verify' === $route && empty( $_COOKIE[self::TICKET] ) ) { self::go( 'login' ); }
		global $wp_query;
		$wp_query->is_404 = false;
		status_header( 200 );
		add_filter( 'pre_get_document_title', static fn() => 'حساب مشتری | ' . get_bloginfo( 'name' ) );
		include $template; exit;
	}

	private static function submit(): void {
		$route = self::$route;
		$ip = $_SERVER['REMOTE_ADDR'] ?? '';
		$token = is_string( $_COOKIE[self::TICKET] ?? null ) ? $_COOKIE[self::TICKET] : '';
		if ( 'login' === $route || ( 'verify' === $route && 'resend' === self::input( 'intent' ) ) ) {
			$phone = 'login' === $route ? self::input( 'mobile' ) : MobileAuth::pending_mobile( $token );
			$result = MobileAuth::request( $phone, $ip );
			if ( ! is_wp_error( $result ) ) {
				self::cookie( self::TICKET, $result, time()+900 );
				self::go( 'verify' );
			}
			self::$notice = match ( $result->get_error_code() ) {
				'mobile' => 'شماره موبایل معتبر وارد کنید.',
				'limited' => 'تعداد درخواست‌ها زیاد است. کمی بعد دوباره تلاش کنید.',
				default => 'ارسال کد در حال حاضر در دسترس نیست.',
			};
		} elseif ( 'verify' === $route ) {
			$user = MobileAuth::verify( $token, self::input( 'code' ), $ip );
			if ( is_wp_error( $user ) ) { self::$notice = 'کد نادرست یا منقضی شده است. دوباره تلاش کنید.'; return; }
			self::cookie( self::TICKET, '', time()-3600 );
			add_filter( 'attach_session_information', static function ( $info ) { $info['qb_mobile'] = true; return $info; } );
			wp_set_current_user( $user->ID ); wp_set_auth_cookie( $user->ID, false, is_ssl() );
			do_action( 'wp_login', $user->user_login, $user );
			self::go( self::complete() ? 'account' : 'complete' );
		} elseif ( 'logout' === $route ) {
			wp_logout(); self::cookie( self::BROWSER, '', time()-3600 ); self::go( 'login' );
		} elseif ( in_array( $route, array( 'settings','complete' ), true ) ) {
			$first = sanitize_text_field( self::input( 'first_name' ) );
			$last = sanitize_text_field( self::input( 'last_name' ) );
			$email = self::input( 'email' );
			if ( ! $first || ! $last || strlen( $first ) > 200 || strlen( $last ) > 200 || ( $email && ( strlen( $email ) > 100 || ! is_email( $email ) ) ) ) {
				self::$notice = 'نام، نام خانوادگی و ایمیل را بررسی کنید.'; return;
			}
			$id = get_current_user_id();
			$result = wp_update_user( array( 'ID' => $id, 'first_name' => $first, 'last_name' => $last, 'user_email' => $email ) );
			if ( is_wp_error( $result ) ) { self::$notice = 'ذخیره اطلاعات امکان‌پذیر نیست.'; return; }
			update_user_meta( $id, '_qb_reminders', '1' === self::input( 'reminders' ) ? '1' : '0' );
			foreach(['sms','email'] as $channel){update_user_meta($id,'_qb_channel_'.$channel,self::input('notify_'.$channel)==='1'?'1':'0');}
			if ($route==='complete') {Messages::welcome($id);}
			Access::audit( 'profile_updated', $id );
			if (!empty($_COOKIE['qb_intake_service'])) { self::go('account'); }
			wp_safe_redirect( add_query_arg( 'saved', '1', self::url( 'account' ) ), 303 ); exit;
		}
	}
}
