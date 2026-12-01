<?php
namespace Qotbimeh\Core;

final class PrivateStorage implements PrivateStore {
	private string $root;
	public static function backend(): PrivateStore {
		$backend = apply_filters( 'qb_private_store', null );
		return $backend instanceof PrivateStore ? $backend : new self();
	}
	public function __construct() {
		$path = defined('QB_PRIVATE_DIR') ? QB_PRIVATE_DIR : getenv('QB_PRIVATE_DIR');
		$this->root = is_string($path) ? rtrim($path,'/') : '';
		$this->check();
	}
	private function check(): void {
		$root = $this->root;
		clearstatcache(true);
		$web = realpath(($_SERVER['DOCUMENT_ROOT'] ?? '') ?: ABSPATH);
		$wp = realpath(ABSPATH);
		if (!$root || !$web || !$wp || realpath($root) !== $root || !is_dir($root) || !is_writable($root) || (fileperms($root) & 0077)) {
			throw new \RuntimeException('فضای خصوصی در دسترس نیست.');
		}
		$public_roots=[$web,$wp,realpath(WP_CONTENT_DIR)];
		$uploads=wp_get_upload_dir();
		if (is_dir($uploads['basedir'])) { $public_roots[]=realpath($uploads['basedir']); }
		if (wp_get_environment_type()==='production' && (!defined('QB_VERIFIED_PRIVATE_DIR') || QB_VERIFIED_PRIVATE_DIR!==$root)) {
			throw new \RuntimeException('مسیر ذخیره‌سازی خصوصی تأیید نشده است.');
		}
		foreach ($public_roots as $public) {
			if (!$public || str_starts_with($root.'/',rtrim($public,'/').'/') || str_starts_with($public.'/',$root.'/')) {
				throw new \RuntimeException('مسیر ذخیره‌سازی خصوصی معتبر نیست.');
			}
		}
	}
	public function put( string $upload ): string {
		$this->check();
		$key = bin2hex(random_bytes(32));
		$path = $this->root.'/'.$key;
		$input = fopen($upload,'rb');
		if (!$input) { throw new \RuntimeException('فایل موقت در دسترس نیست.'); }
		$out = @fopen($path,'xb');
		if (!$out) { fclose($input); throw new \RuntimeException('ذخیره فایل انجام نشد.'); }
		try {
			if (disk_free_space($this->root)<filesize($upload) || !chmod($path,0600) || stream_copy_to_stream($input,$out) !== filesize($upload) || !fflush($out) || !fsync($out)) { throw new \RuntimeException('ذخیره کامل نشد.'); }
		} catch (\Throwable $e) { unlink($path); throw $e; }
		finally { fclose($out); fclose($input); }
		return $key;
	}
	private function path(string $key): string {
		$this->check();
		if (!preg_match('/^[a-f0-9]{64}$/D',$key)) { throw new \RuntimeException('فایل در دسترس نیست.'); }
		$path = $this->root.'/'.$key;
		if (realpath($path) !== $path || !is_file($path) || (fileperms($path) & 0077) || stat($path)['nlink'] !== 1) { throw new \RuntimeException('فایل در دسترس نیست.'); }
		return $path;
	}
	public function open(string $key) {
		$file = @fopen($this->path($key),'rb');
		if (!$file) { throw new \RuntimeException('دریافت فایل انجام نشد.'); }
		return $file;
	}
	public function discard(string $key): void { unlink($this->path($key)); }
}
