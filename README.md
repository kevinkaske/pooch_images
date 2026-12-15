# pooch_images

Image uploads for [Pooch](https://github.com/kevinkaske/pooch) apps.

- Uploads are checked by their contents, not their name or the type the browser claims. Only JPEG, PNG, WebP and GIF are
  accepted, with limits on file size and on pixels.
- Images are saved under random names in `public/uploads/`, saved again without their metadata (such as where a phone
  photo was taken), and turned upright.
- Smaller copies are made for each width you set, with transparency kept. GIFs lose their metadata but keep their frames
  as they are, so animations work. They don't get smaller copies.
- `srcset` helpers let the browser pick the right copy.

Requires PHP 8.3+ with GD (and EXIF, to turn phone photos upright), and Pooch 1.6+.

## Install

```shell
composer require kevinkaske/pooch_images
```

## Config

Every setting is optional. In `config/config.php`:

```php
$config['images'] = array(
	'sizes' => array('small' => 400, 'large' => 1000),
);
```

| Key | Default | |
| --- | --- | --- |
| `folder` | `uploads` | Images are saved under `public/uploads/`. |
| `max_bytes` | `10485760` (10 MB) | The largest file accepted. |
| `max_pixels` | `40000000` | The most pixels (width × height). Decoding a huge image takes a lot of memory. |
| `types` | JPEG, PNG, WebP, GIF | The MIME types accepted, at least one. |
| `sizes` | `small` 400, `large` 1000 | The resized copies: a name and a width for each. Copies are only made narrower than the original. |
| `strip_metadata` | `true` | Save originals again without their metadata. |

PHP's own `upload_max_filesize` and `post_max_size` must be at least `max_bytes`.

## Save uploads

Add `PoochImages\HasImages` to a controller:

```php
class PhotosController extends ApplicationController{
	use PoochImages\HasImages;

	function create(){
		try{
			$path = $this->images()->save($_FILES['photo'] ?? null, 'photos');
		}catch(PoochImages\Refused $e){
			flash('error', $e->getMessage()); //written for the person uploading
			$this->redirect('/photos');
			return;
		}
		//$path is like "uploads/photos/3f9a...c2.jpg", or null when no file was chosen. Store it.
	}
}
```

- `save($file, $folder)`: one upload. Returns its path, or `null` when no file was chosen.
- `saveAll($files, $folder, $max)`: `<input type="file" name="photos[]" multiple>`. All or nothing: if one file is refused,
  the others are deleted and the message names the file.
- `saveFile($file, $folder)`: a file already on the server (imports, sample data), with the same checks.
- `delete($path)`: deletes an image and its copies. Only paths pooch_images made are accepted, so a path from a form
  can't delete anything else.

`Refused` messages are safe to show. Anything else that goes wrong (a folder that can't be written) throws as usual.

`setup/` has a complete example: a migration, `photos_controller.php` and `views/photos/index.php`.

## Show images

```php
<img src="<?php echo h(poochImageUrl($photo['path'], 'small')); ?>"<?php echo poochImageAttributes($photo['path'], '(min-width: 600px) 300px, 100vw'); ?> alt="...">
```

- `poochImageUrl($path, $size)`: the copy for that size, or the original when there's no copy.
- `poochImageSrcset($path)`: a `srcset` listing the copies.
- `poochImageAttributes($path, $sizes)`: escaped `srcset` and `sizes` attributes, or `''` when there are no copies.

URLs work for apps served from a folder. In a controller, the same methods are `$this->images()->url()`, `srcset()` and
`attributes()`.

## Changing sizes

After changing `sizes`, copy `setup/jobs/resize_images.php` to `jobs/`, list your folders in it, and run
`vendor/bin/pooch-job resize_images` once to make the missing copies.

## Development

```shell
composer install
composer test
```

## License

MIT
