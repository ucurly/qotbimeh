<?php
if(PHP_SAPI!=='cli'||getenv('QB_DISPOSABLE_TEST')!=='1'){exit(1);}
require '/var/www/html/wp-load.php';
if(wp_get_environment_type()!=='local'||get_option('blog_public')){throw new RuntimeException('Disposable site required');}
require_once ABSPATH.'wp-admin/includes/plugin.php';
$plugin='qotbimeh-core/qotbimeh-core.php';
wp_set_current_user(get_user_by('login','foundation-test')->ID);
if(getenv('QB_INSTALL_STEP')==='deactivate'){
	if(!\Qotbimeh\Core\Provisioning::compatible()){throw new RuntimeException('Plugin-first installation failed');}
	deactivate_plugins($plugin);
}else{
	if(class_exists(\Qotbimeh\Core\Schema::class)){throw new RuntimeException('Core unexpectedly loaded');}
	ob_start();do_action('admin_notices');$notice=ob_get_clean();
	if(!str_contains($notice,'۰٫۸')){throw new RuntimeException('Missing compatibility notice');}
	$result=activate_plugin($plugin);if(is_wp_error($result)){throw new RuntimeException('Theme-first activation failed');}
	echo "Theme-first activation and missing core notice passed.\n";
}
