<?php
declare(strict_types=1);

namespace PoochImages;

use finfo;
use GdImage;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Image uploads for a Pooch app.
 *
 * - An upload is checked by its contents, not its name or the type the browser claims.
 * - Its size and its dimensions are limited before it's decoded.
 * - It's saved under a random name, in public/<folder>/, without its metadata.
 * - Smaller copies are made for each width in `sizes`, with phone photos turned upright
 *   and transparency kept.
 *
 * Paths are relative to public/, such as "uploads/products/3f9a...c2.jpg". Store them in
 * your table and pass them to url(), srcset() and delete().
 */
final class Images
{
	private const UNREADABLE = 'The image couldn\'t be read. Try saving it again, or as another type.';

	/** @var array<string,mixed> */
	private array $settings;

	/** @param array<string,mixed> $config the app's $config, with $config['images'] */
	public function __construct(array $config)
	{
		$this->settings = Settings::fromConfig($config);
	}

	/** Images for $config['images']. Without an argument, reads the app's global $config. */
	public static function fromConfig(?array $config = null): self
	{
		$config ??= is_array($GLOBALS['config'] ?? null) ? $GLOBALS['config'] : [];
		return new self($config);
	}

	/** The instance the view helpers use, built from the app's global $config the first time. */
	public static function shared(): self
	{
		static $shared = null;
		return $shared ??= self::fromConfig();
	}

	/** @return array<string,mixed> */
	public function settings(): array
	{
		return $this->settings;
	}

	// Saving

	/**
	 * Save one uploaded image, such as $_FILES['photo'], in public/<folder>/<$folder>/.
	 * Returns its path, or null when no file was chosen.
	 *
	 * @throws Refused when it's too large, not an allowed image, or didn't arrive
	 */
	public function save(mixed $file, string $folder = ''): ?string
	{
		if (!is_array($file) || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
			return null;
		}
		if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
			throw new Refused($this->tooLarge());
		}
		if ($file['error'] !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
			throw new Refused('The image couldn\'t be uploaded. Please try again.');
		}
		return $this->store($file['tmp_name'], $folder, true);
	}

	/**
	 * Save several uploaded images, such as $_FILES['photos'] from
	 * <input type="file" name="photos[]" multiple>. All or nothing: if one is refused, the
	 * ones already saved are deleted, and the message names the file.
	 *
	 * @param int|null $max the most images allowed in this upload
	 * @return list<string> the saved paths
	 * @throws Refused
	 */
	public function saveAll(mixed $files, string $folder = '', ?int $max = null): array
	{
		$files = self::files($files);
		if ($max !== null && count($files) > $max) {
			throw new Refused($max <= 0 ? 'No more images can be added.' : 'Choose at most '.$max.' '.($max === 1 ? 'image' : 'images').'.');
		}
		$paths = [];
		foreach ($files as $file) {
			try {
				$path = $this->save($file, $folder);
			} catch (Throwable $e) {
				foreach ($paths as $saved) {
					$this->delete($saved);
				}
				if (!$e instanceof Refused) {
					throw $e;
				}
				$name = is_string($file['name'] ?? null) && count($files) > 1 ? self::displayName($file['name']).': ' : '';
				throw new Refused($name.$e->getMessage());
			}
			if ($path !== null) {
				$paths[] = $path;
			}
		}
		return $paths;
	}

	/**
	 * Save an image that's already on the server (an import, or sample data), with the same
	 * checks as an upload. The original file is left where it is.
	 *
	 * @throws Refused
	 */
	public function saveFile(string $file, string $folder = ''): string
	{
		if (!is_file($file) || !is_readable($file)) {
			throw new Refused('The image couldn\'t be read.');
		}
		return $this->store($file, $folder, false);
	}

	// Resized copies

	/**
	 * Make the resized copies of a saved image that are narrower than it: one for each width
	 * in `sizes`. GIFs don't get copies, since GD would lose their animation. Returns how many
	 * were made. Never throws: without a copy, url() and srcset() use the original.
	 */
	public function makeSizes(string $path): int
	{
		try {
			$file = $this->absolute($path);
			$info = is_file($file) ? @getimagesize($file) : false;
			if ($info === false || $info[2] === IMAGETYPE_GIF || $info[0] * $info[1] > $this->settings['max_pixels']) {
				return 0;
			}
			$source = self::decode($file, $info[2]);
			if ($source === null) {
				return 0;
			}
			$width = imagesx($source);
			$height = imagesy($source);
			$made = 0;
			foreach ($this->widths() as $target) {
				if ($width <= $target) {
					continue;
				}
				$copy = imagecreatetruecolor($target, max(1, (int) round($height * $target / $width)));
				imagealphablending($copy, false);
				imagesavealpha($copy, true);
				imagecopyresampled($copy, $source, 0, 0, 0, 0, imagesx($copy), imagesy($copy), $width, $height);
				$made += self::encode($copy, self::sizedPath($file, $target), $info[2], false) ? 1 : 0;
			}
			return $made;
		} catch (Throwable $e) {
			error_log('pooch_images: couldn\'t resize '.basename($path).': '.$e->getMessage());
			return 0;
		}
	}

	/**
	 * Make any missing copies for every image in public/<folder>/<$folder>/, for example after
	 * changing `sizes`. Returns how many missing copies were made.
	 */
	public function regenerate(string $folder = ''): int
	{
		$dir = $this->directory($folder);
		$made = 0;
		foreach (glob($dir.'/*') ?: [] as $file) {
			if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|gif)$/', basename($file))) {
				continue;
			}
			$missing = array_filter($this->widths(), static fn (int $width): bool => !is_file(self::sizedPath($file, $width)));
			if ($missing === []) {
				continue;
			}
			$this->makeSizes($this->relative($file));
			foreach ($missing as $width) {
				$made += is_file(self::sizedPath($file, $width)) ? 1 : 0;
			}
		}
		return $made;
	}

	/**
	 * Delete a saved image and all its copies. Only paths this class made are accepted, so a
	 * path from a form can't delete anything else. Returns false when the path isn't one.
	 */
	public function delete(string $path): bool
	{
		try {
			$file = $this->absolute($path);
		} catch (InvalidArgumentException) {
			return false;
		}
		$copies = glob(preg_replace('/\.(jpg|png|webp|gif)$/', '-[0-9]*.$1', $file)) ?: [];
		foreach (array_merge([$file], $copies) as $each) {
			if (is_file($each)) {
				unlink($each);
			}
		}
		return true;
	}

	// URLs

	/**
	 * The image's URL: its copy for the named size ('small', 'large'...) when there is one,
	 * otherwise the original.
	 */
	public function url(string $path, ?string $size = null): string
	{
		$file = $this->absolute($path);
		if ($size !== null && isset($this->settings['sizes'][$size]) && is_file(self::sizedPath($file, $this->settings['sizes'][$size]))) {
			return appUrl('/'.self::sizedPath($path, $this->settings['sizes'][$size]));
		}
		return appUrl('/'.$path);
	}

	/**
	 * A srcset listing the image's copies, and the original when it's no wider than the
	 * widest size, or '' when it has no copies.
	 */
	public function srcset(string $path): string
	{
		$file = $this->absolute($path);
		$entries = [];
		$widths = $this->widths();
		foreach ($widths as $width) {
			if (is_file(self::sizedPath($file, $width))) {
				$entries[] = appUrl('/'.self::sizedPath($path, $width)).' '.$width.'w';
			}
		}
		if ($entries === []) {
			return '';
		}
		if (count($entries) < count($widths)) {
			$info = @getimagesize($file);
			if ($info !== false) {
				// Browsers turn a JPEG that kept its EXIF orientation, so 5 to 8 (a quarter turn) swap its sides
				$turned = $info[2] === IMAGETYPE_JPEG && self::orientation($file) >= 5;
				$entries[] = appUrl('/'.$path).' '.$info[$turned ? 1 : 0].'w';
			}
		}
		return implode(', ', $entries);
	}

	/**
	 * srcset and sizes attributes for an <img>, escaped, with a leading space, or '' when the
	 * image has no copies: <img src="..."<?php echo $images->attributes($path, '(min-width: 800px) 50vw, 100vw'); ?>>
	 */
	public function attributes(string $path, string $sizes): string
	{
		$srcset = $this->srcset($path);
		return $srcset === '' ? '' : ' srcset="'.h($srcset).'" sizes="'.h($sizes).'"';
	}

	/** "uploads/abc.jpg" at 400 wide is "uploads/abc-400.jpg" */
	public static function sizedPath(string $path, int $width): string
	{
		return (string) preg_replace('/\.(jpg|png|webp|gif)$/', '-'.$width.'.$1', $path);
	}

	/**
	 * $_FILES['photos'] from <input type="file" name="photos[]" multiple> as a list of
	 * one-file arrays, leaving out empty slots. A single file comes back as a list of one.
	 *
	 * @return list<array<string,mixed>>
	 */
	public static function files(mixed $files): array
	{
		if (!is_array($files) || !isset($files['name'])) {
			return [];
		}
		if (!is_array($files['name'])) {
			return ($files['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$files];
		}
		$list = [];
		foreach (array_keys($files['name']) as $i) {
			$file = [];
			foreach (['name', 'type', 'tmp_name', 'error', 'size'] as $key) {
				$file[$key] = $files[$key][$i] ?? null;
			}
			if ($file['error'] !== UPLOAD_ERR_NO_FILE) {
				$list[] = $file;
			}
		}
		return $list;
	}

	// Internals

	/**
	 * The widths in `sizes`, narrowest first. Two names can share a width, and so a copy.
	 *
	 * @return list<int>
	 */
	private function widths(): array
	{
		return array_values(array_unique($this->settings['sizes']));
	}

	private function store(string $source, string $folder, bool $uploaded): string
	{
		$bytes = filesize($source);
		if ($bytes === false || $bytes > $this->settings['max_bytes']) {
			throw new Refused($this->tooLarge());
		}
		$mime = (new finfo(FILEINFO_MIME_TYPE))->file($source);
		$info = @getimagesize($source);
		if (!in_array($mime, $this->settings['types'], true) || $info === false || $info['mime'] !== $mime) {
			throw new Refused('Upload '.$this->describeTypes().' image.');
		}
		if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > $this->settings['max_pixels']) {
			throw new Refused('The image is too large: the limit is '.$this->describePixels().'.');
		}

		// Decoded even when the original is kept as it is, so a damaged file is never saved
		$gif = null;
		if ($info[2] === IMAGETYPE_GIF) {
			$gif = Gif::clean((string) file_get_contents($source), $this->settings['max_pixels']);
			$image = $gif === null ? null : self::decode($source, IMAGETYPE_GIF);
		} else {
			$image = self::decode($source, $info[2]);
		}
		if ($image === null) {
			throw new Refused(self::UNREADABLE);
		}

		$dir = $this->directory($folder);
		if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
			throw new RuntimeException('Could not create the image folder '.$dir.'. Check its permissions.');
		}
		$name = bin2hex(random_bytes(16)).'.'.Settings::TYPES[$mime];
		// Written under a hidden name first and renamed into place, so nobody ever sees a
		// half-written image. public/.htaccess never serves hidden files.
		$temporary = $dir.'/.tmp-'.$name;
		try {
			if ($this->settings['strip_metadata'] && $gif !== null) {
				if (file_put_contents($temporary, $gif) !== strlen($gif)) {
					throw new RuntimeException('Could not save the image in '.$dir.'. Check its permissions.');
				}
			} elseif ($this->settings['strip_metadata']) {
				if (!self::encode($image, $temporary, $info[2], true)) {
					throw new Refused(self::UNREADABLE);
				}
			} elseif (!($uploaded ? move_uploaded_file($source, $temporary) : copy($source, $temporary))) {
				throw new RuntimeException('Could not save the image in '.$dir.'. Check its permissions.');
			}
			if (!rename($temporary, $dir.'/'.$name)) {
				throw new RuntimeException('Could not save the image in '.$dir.'. Check its permissions.');
			}
		} finally {
			if (is_file($temporary)) {
				unlink($temporary);
			}
		}

		unset($image); // frees its memory before makeSizes() decodes the saved file
		$path = $this->relative($dir.'/'.$name);
		$this->makeSizes($path);
		return $path;
	}

	/** Decoded and, for a JPEG, turned the way its EXIF orientation says */
	private static function decode(string $file, int $type): ?GdImage
	{
		$image = match ($type) {
			IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
			IMAGETYPE_PNG => @imagecreatefrompng($file),
			IMAGETYPE_WEBP => @imagecreatefromwebp($file),
			IMAGETYPE_GIF => @imagecreatefromgif($file),
			default => false,
		};
		if ($image === false) {
			return null;
		}
		if (!imageistruecolor($image)) {
			imagepalettetotruecolor($image);
		}
		imagealphablending($image, false);
		imagesavealpha($image, true);
		return $type === IMAGETYPE_JPEG ? self::upright($image, $file) : $image;
	}

	/** Originals are saved at a higher quality than copies */
	private static function encode(GdImage $image, string $file, int $type, bool $original): bool
	{
		return match ($type) {
			IMAGETYPE_JPEG => imagejpeg($image, $file, $original ? 90 : 82),
			IMAGETYPE_PNG => imagepng($image, $file, 6),
			IMAGETYPE_WEBP => imagewebp($image, $file, $original ? 90 : 80),
			IMAGETYPE_GIF => imagegif($image, $file),
			default => false,
		};
	}

	/** Applies a JPEG's EXIF orientation, which saving it again would otherwise lose */
	private static function upright(GdImage $image, string $file): GdImage
	{
		$orientation = self::orientation($file);
		if (in_array($orientation, [2, 7], true)) {
			imageflip($image, IMG_FLIP_HORIZONTAL);
		} elseif (in_array($orientation, [4, 5], true)) {
			imageflip($image, IMG_FLIP_VERTICAL);
		}
		$angle = [3 => 180, 5 => -90, 6 => -90, 7 => -90, 8 => 90][$orientation] ?? 0;
		return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
	}

	/** A JPEG's EXIF orientation, 1 to 8. 1 (upright) when it has none, or PHP has no EXIF. */
	private static function orientation(string $file): int
	{
		$exif = function_exists('exif_read_data') ? @exif_read_data($file) : false;
		$orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
		return $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
	}

	/** public/<folder>/<$folder> */
	private function directory(string $folder): string
	{
		$folder = trim($folder, '/');
		if (!Settings::isFolder($folder)) {
			throw new InvalidArgumentException('Not an image folder: '.$folder.'. Use lower-case letters, numbers, "-" and "_".');
		}
		return $this->settings['public_dir'].'/'.$this->settings['folder'].($folder === '' ? '' : '/'.$folder);
	}

	/** The file for a path this class made, or InvalidArgumentException for anything else */
	private function absolute(string $path): string
	{
		$folder = preg_quote($this->settings['folder'], '#');
		if (!preg_match('#^'.$folder.'(/[a-z0-9_-]+)*/[a-f0-9]{32}\.(jpg|png|webp|gif)$#', $path)) {
			throw new InvalidArgumentException('Not an image path from pooch_images: '.$path);
		}
		return $this->settings['public_dir'].'/'.$path;
	}

	private function relative(string $file): string
	{
		return substr($file, strlen($this->settings['public_dir']) + 1);
	}

	private function tooLarge(): string
	{
		$bytes = $this->settings['max_bytes'];
		$limit = match (true) {
			$bytes >= 1048576 => round($bytes / 1048576, 1).' MB',
			$bytes >= 1024 => round($bytes / 1024).' KB',
			default => $bytes.($bytes === 1 ? ' byte' : ' bytes'),
		};
		return 'The image is too large. The limit is '.$limit.'.';
	}

	/** "40 megapixels", or "250,000 pixels" below one megapixel */
	private function describePixels(): string
	{
		$pixels = $this->settings['max_pixels'];
		return $pixels >= 1000000 ? round($pixels / 1000000, 1).' megapixels' : number_format($pixels).($pixels === 1 ? ' pixel' : ' pixels');
	}

	/** "a JPEG, PNG, WebP or GIF" */
	private function describeTypes(): string
	{
		$names = array_map(static fn (string $type): string => ['image/jpeg' => 'JPEG', 'image/png' => 'PNG',
			'image/webp' => 'WebP', 'image/gif' => 'GIF'][$type], $this->settings['types']);
		$last = array_pop($names);
		return 'a '.($names === [] ? $last : implode(', ', $names).' or '.$last);
	}

	/** A file name for a message, without control characters */
	private static function displayName(string $name): string
	{
		$name = trim((string) preg_replace('/[\x00-\x1f\x7f]/', '', basename($name)));
		return function_exists('mb_substr') ? mb_substr($name, 0, 100) : substr($name, 0, 100);
	}
}
