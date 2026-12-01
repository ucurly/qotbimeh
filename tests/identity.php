<?php
/** Run only in the disposable check.sh database. Test secrets stay in process memory. */
use Qotbimeh\Core\{Access,Delivery,MobileAuth,Schema};
if ( PHP_SAPI !== 'cli' || ! getenv( 'QB_DISPOSABLE_TEST' ) ) { exit(1); }
require '/var/www/html/wp-load.php';
if ( wp_get_environment_type() !== 'local' || get_option('blog_public') ) { throw new RuntimeException('Local test installation required'); }
function expect_identity( $ok, $label ) {
	if ( ! $ok ) { throw new RuntimeException( $label ); }
	echo $label . "\n";
}
$dir = sys_get_temp_dir() . '/qb-test-' . bin2hex(random_bytes(8));
mkdir($dir,0700);
define('QB_OTP_TEST_SOCKET', $dir . '/receiver');
$socket = stream_socket_server('udg://' . QB_OTP_TEST_SOCKET,$errno,$error,STREAM_SERVER_BIND);
stream_set_timeout($socket,2);
register_shutdown_function(static function () use ($dir) { unlink(QB_OTP_TEST_SOCKET); rmdir($dir); });
update_option('qb_otp_provider','local-harness');
function challenge( $mobile ) {
	global $socket;
	$token = MobileAuth::request($mobile,'192.0.2.1');
	if ( is_wp_error($token) ) { throw new RuntimeException('Challenge unavailable'); }
	$packet = stream_socket_recvfrom($socket,80);
	return array($token,explode(' ',$packet)[1]);
}
global $wpdb;
Schema::upgrade(); Schema::upgrade();
expect_identity( (int)get_option(Schema::OPTION)===Schema::VERSION && get_role('qb_customer')->has_cap('qb_self') && !get_role('qb_manager')->has_cap('promote_users') && !get_role('qb_expert')->has_cap('qb_customers'), 'Schema and capability migration' );
foreach(array('۰۹۱۲۳۴۵۶۷۸۹','٠٩١٢٣٤٥٦٧٨٩','0098 912 345 6789','+989123456789') as $raw) {
	expect_identity(MobileAuth::normalize($raw)==='+989123456789','Mobile normalization');
}
expect_identity(!MobileAuth::normalize('1234'),'Invalid mobile');
list($ticket,$code)=challenge('09120000001');
expect_identity(is_wp_error(MobileAuth::request('۰۹۱۲۰۰۰۰۰۰۱','192.0.2.1')),'Normalized resend cooldown');
expect_identity(is_wp_error(MobileAuth::verify($ticket,'bad','192.0.2.1')),'Invalid proof');
$worker = '<?php define("QB_OTP_TEST_SOCKET",' . var_export(QB_OTP_TEST_SOCKET,true) . ');require "/var/www/html/wp-load.php";$r=Qotbimeh\\Core\\MobileAuth::verify('.var_export($ticket,true).','.var_export($code,true).',"192.0.2.1");echo is_wp_error($r)?"denied":$r->ID;';
$workers=array();
for($i=0;$i<2;$i++) {
	$process=proc_open(array(PHP_BINARY),array(array('pipe','r'),array('pipe','w'),array('file','/dev/null','a')),$pipes);
	fwrite($pipes[0],$worker);fclose($pipes[0]);$workers[]=array($process,$pipes[1]);
}
$ids=array();
foreach($workers as list($proc,$pipe)) { $result=stream_get_contents($pipe);fclose($pipe);if(proc_close($proc)!==0){throw new RuntimeException('Verification worker failed');} $ids[]=$result; }
sort($ids);
expect_identity(ctype_digit($ids[0]) && 'denied'===$ids[1],'Concurrent verification registers exactly one customer');
$id=(int)$ids[0];$identity=MobileAuth::identity($id);
update_option(Schema::OPTION,1,false);
Schema::upgrade();
expect_identity(MobileAuth::identity($id)->mobile===$identity->mobile && (int)get_option(Schema::OPTION)===Schema::VERSION,'Retry migration preserves identity');
expect_identity($identity->mobile==='+989120000001' && Access::customer(get_userdata($id)),'Verified identity');
expect_identity(is_wp_error(MobileAuth::verify($ticket,$code,'192.0.2.1')),'Replay rejected');
$wpdb->suppress_errors(true);
expect_identity(false===$wpdb->insert($wpdb->prefix.'qb_identity',array('user_id'=>1,'mobile'=>$identity->mobile,'verified_at'=>current_time('mysql',true))),'Database unique constraint');
$wpdb->suppress_errors(false);
$wpdb->query("DELETE FROM {$wpdb->prefix}qb_limit");
list($ticket,$code)=challenge($identity->mobile);
expect_identity(MobileAuth::verify($ticket,$code,'192.0.2.1')->ID===$id,'Existing verified customer');
list($ticket,$code)=challenge('09120000002');
$wpdb->update($wpdb->prefix.'qb_challenge',array('expires'=>time()-1),array('mobile'=>'+989120000002'));
expect_identity(is_wp_error(MobileAuth::verify($ticket,$code,'192.0.2.1')),'Expiry');
list($ticket,$code)=challenge('09120000003');
for($i=0;$i<5;$i++){MobileAuth::verify($ticket,'bad','192.0.2.1');}
expect_identity(is_wp_error(MobileAuth::verify($ticket,$code,'192.0.2.1')),'Attempt budget');
$u=get_userdata($id);$u->add_role('administrator');
$wpdb->query("DELETE FROM {$wpdb->prefix}qb_limit");
list($ticket,$code)=challenge($identity->mobile);
expect_identity(is_wp_error(MobileAuth::verify($ticket,$code,'192.0.2.1')),'Mixed privileged account rejected');
$u->remove_role('administrator');
update_user_meta($id,'_qb_status','suspended');
$wpdb->query("DELETE FROM {$wpdb->prefix}qb_limit");
list($ticket,$code)=challenge($identity->mobile);
expect_identity(is_wp_error(MobileAuth::verify($ticket,$code,'192.0.2.1')),'Suspended customer rejected');
expect_identity((int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}qb_audit WHERE event='registration'")===1,'Registration audit');
unset($code,$ticket);
update_option('qb_otp_provider','');
expect_identity(!Delivery::ready(),'Unconfigured transport fails closed');
update_option('qb_otp_provider','local-harness');
$worker = '<?php define("WP_ENVIRONMENT_TYPE","production");define("QB_OTP_TEST_SOCKET",' . var_export(QB_OTP_TEST_SOCKET,true) . ');require "/var/www/html/wp-load.php";echo Qotbimeh\\Core\\Delivery::ready()?"unsafe":"closed";';
$process = proc_open(array(PHP_BINARY,'-d','display_errors=0'),array(array('pipe','r'),array('pipe','w'),array('file','/dev/null','a')),$pipes);
fwrite($pipes[0],$worker);fclose($pipes[0]);$result=stream_get_contents($pipes[1]);fclose($pipes[1]);
expect_identity(proc_close($process)===0 && 'closed'===$result,'Production environment rejects local transport');
update_option('qb_otp_provider','');

for ( $i = 0; $i < 20; ++$i ) {
	MobileAuth::allow( 'send_ip', '192.0.2.90', 20, 900 );
}
update_option( 'qb_otp_provider', 'local-harness' );
expect_identity( MobileAuth::request( '09120000008', '192.0.2.90' )->get_error_code() === 'limited', 'IP delivery budget' );
update_option( 'qb_otp_provider', '' );
do_action( 'qb_security_cleanup' );
expect_identity( ! $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE expires < %d', $wpdb->prefix . 'qb_challenge', time() ) ), 'Expired challenges purged' );
