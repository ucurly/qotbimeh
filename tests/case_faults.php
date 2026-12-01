<?php
// Installed only by the disposable browser harness; never package in a component.
if (wp_get_environment_type()!=='local') {return;}
add_filter('qb_private_file_limit',static fn()=>1024*1024);
$fault=get_option('qb_disposable_fault');
if ($fault==='storage') {define('QB_PRIVATE_DIR','/nonexistent-qb-test-volume');}
if ($fault==='database') {
	add_filter('query',static function ($query) {
		global $wpdb;
		if (str_starts_with($query,'INSERT INTO `'.$wpdb->prefix.'qb_versions`')) {return 'SELECT * FROM qb_disposable_missing_table';}
		return $query;
	});
}
if ($fault==='scanner') {add_filter('qb_scan_private_upload','__return_false');}
