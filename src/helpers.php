<?php
//View helpers for pooch_images, using $config['images']. Prefixed with poochImage, so they
//don't clash with an app's own image helpers.

//The URL of an image saved with pooch_images: its copy for the named size ('small',
//'large'...) when there is one, otherwise the original
if(!function_exists('poochImageUrl')){
	function poochImageUrl($path, $size = null){
		return \PoochImages\Images::shared()->url((string)$path, $size === null ? null : (string)$size);
	}
}

//A srcset listing the image's resized copies, or '' when it has none
if(!function_exists('poochImageSrcset')){
	function poochImageSrcset($path){
		return \PoochImages\Images::shared()->srcset((string)$path);
	}
}

//srcset and sizes attributes for an img tag, escaped, with a leading space, or '' when the
//image has no copies. $sizes is the sizes attribute, such as '(min-width: 800px) 50vw, 100vw'.
if(!function_exists('poochImageAttributes')){
	function poochImageAttributes($path, $sizes){
		return \PoochImages\Images::shared()->attributes((string)$path, (string)$sizes);
	}
}
