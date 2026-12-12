<?php
//Makes any missing resized copies of saved images, for example after you change
//$config['images']['sizes']. Copy to jobs/resize_images.php and run it once:
//  vendor/bin/pooch-job resize_images
class ResizeImagesJob extends ApplicationController{
	use PoochImages\HasImages;

	//The folders under public/uploads/ your app saves images in ('' for uploads/ itself)
	private $folders = array('');

	function index(){
		$made = 0;
		foreach($this->folders as $folder){
			$made += $this->images()->regenerate($folder);
		}
		echo 'Made '.$made." resized copies.\n";
	}
}
