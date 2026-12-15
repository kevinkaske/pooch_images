<?php
declare(strict_types=1);

namespace PoochImages;

use InvalidArgumentException;

/**
 * Reads $config['images'] and fills in defaults. Every setting is optional:
 *
 *   $config['images'] = array(
 *       'max_bytes' => 10485760,
 *       'sizes'     => array('small' => 400, 'large' => 1000),
 *   );
 */
final class Settings
{
	/** The types pooch_images can check, copy and resize, and their file extensions */
	public const TYPES = [
		'image/jpeg' => 'jpg',
		'image/png' => 'png',
		'image/webp' => 'webp',
		'image/gif' => 'gif',
	];

	private const DEFAULTS = [
		// Images are saved under public/<folder>/
		'folder' => 'uploads',
		// The app's public/ folder
		'public_dir' => null,
		// The largest file accepted, in bytes, and the most pixels (width x height). Decoding
		// a huge image takes a lot of memory, even when the file is small.
		'max_bytes' => 10485760,
		'max_pixels' => 40000000,
		// What may be uploaded
		'types' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
		// Resized copies made of each image: a name for each, and its width in pixels
		'sizes' => ['small' => 400, 'large' => 1000],
		// Save originals again without their metadata (such as where a phone photo was taken).
		// GIFs keep their frames as they are, so animations keep working.
		'strip_metadata' => true,
	];

	/** @return array<string,mixed> */
	public static function fromConfig(array $config): array
	{
		$settings = array_merge(self::DEFAULTS, is_array($config['images'] ?? null) ? $config['images'] : []);

		$settings['folder'] = trim((string) $settings['folder'], '/');
		if (!self::isFolder($settings['folder']) || $settings['folder'] === '') {
			throw new InvalidArgumentException("images folder must be a folder under public/, such as 'uploads'.");
		}
		$settings['public_dir'] = rtrim((string) ($settings['public_dir'] ?? (defined('ROOT') ? ROOT.'/public' : '')), '/');
		if ($settings['public_dir'] === '') {
			throw new InvalidArgumentException('images public_dir must be set when ROOT isn\'t defined.');
		}

		foreach (['max_bytes', 'max_pixels'] as $name) {
			if (!is_int($settings[$name]) || $settings[$name] < 1) {
				throw new InvalidArgumentException("images {$name} must be a whole number above 0.");
			}
		}

		$types = [];
		foreach ((array) $settings['types'] as $type) {
			if (!isset(self::TYPES[$type])) {
				throw new InvalidArgumentException('images types can only include '.implode(', ', array_keys(self::TYPES)).'.');
			}
			$types[] = $type;
		}
		if ($types === []) {
			throw new InvalidArgumentException('images types must include at least one type, such as image/jpeg.');
		}
		$settings['types'] = $types;

		$sizes = [];
		foreach ((array) $settings['sizes'] as $name => $width) {
			if (!is_string($name) || !preg_match('/^[a-z0-9_]+$/', $name) || !is_int($width) || $width < 16 || $width > 8000) {
				throw new InvalidArgumentException("images sizes must be names and widths in pixels, such as array('small' => 400).");
			}
			$sizes[$name] = $width;
		}
		asort($sizes);
		$settings['sizes'] = $sizes;
		$settings['strip_metadata'] = (bool) $settings['strip_metadata'];
		return $settings;
	}

	/** '' or folder names of lower-case letters, numbers, "-" and "_", separated by "/" */
	public static function isFolder(string $folder): bool
	{
		return $folder === '' || preg_match('#^[a-z0-9_-]+(/[a-z0-9_-]+)*$#', $folder) === 1;
	}
}
