<?php
use Qotbimeh\Core\{Cases,Destinations,Provisioning,Schema};
if(PHP_SAPI!=='cli'||getenv('QB_DISPOSABLE_TEST')!=='1'){exit(1);}
require '/var/www/html/wp-load.php';
if(wp_get_environment_type()!=='local'||get_option('blog_public')||!Schema::ready()||Schema::VERSION!==7){throw new RuntimeException('Disposable schema 7 site required');}
global $wpdb;
function setup_snapshot(){
	global $wpdb;
	$snapshot=[get_option('page_on_front'),get_option('page_for_posts'),get_theme_mods(),get_nav_menu_locations(),get_option('wp_page_for_privacy_policy')];
	foreach(['identity','cases','forms','versions','bills','transactions','refunds','finance_events','notifications'] as $table){
		$snapshot[]=$wpdb->get_results($wpdb->prepare('SELECT * FROM %i',Cases::table($table)),ARRAY_A);
	}return serialize($snapshot);
}
$before=setup_snapshot();delete_option('qb_setup_version');Provisioning::run();
if($before!==setup_snapshot()){throw new RuntimeException('Upgrade changed prior operational rows or settings');}
echo "Existing schema 7 users, cases, versions, notices, prices, transactions, refunds, menus and settings preserved.\n";
