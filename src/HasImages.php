<?php
declare(strict_types=1);

namespace PoochImages;

/**
 * Gives a Pooch controller (or job) $this->images(), built from $config['images'] the first
 * time it's used. It's protected, so Pooch never routes a URL to it.
 *
 *   class PhotosController extends ApplicationController{
 *       use PoochImages\HasImages;
 *   }
 */
trait HasImages
{
	private ?Images $poochImages = null;

	protected function images(): Images
	{
		return $this->poochImages ??= new Images((array) $this->config);
	}
}
