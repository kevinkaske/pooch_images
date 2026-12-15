<?php
//The tests' app folder: a new temporary folder, with public/ inside
define('ROOT', sys_get_temp_dir().'/pooch_images_test_'.bin2hex(random_bytes(4)));
mkdir(ROOT.'/public', 0755, true);
require dirname(__DIR__).'/vendor/autoload.php';
require __DIR__.'/uploads.php';
register_shutdown_function(static function (): void {
	exec('rm -rf '.escapeshellarg(ROOT));
});
