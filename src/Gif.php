<?php
declare(strict_types=1);

namespace PoochImages;

/**
 * Reads a GIF block by block, since GD can't save an animated one again.
 */
final class Gif
{
	/** The application extensions that say how many times an animation repeats */
	private const LOOPS = ['NETSCAPE2.0', 'ANIMEXTS1.0'];

	/**
	 * The GIF with only its frames, their timing and its loop count. Comments, XMP and
	 * anything after its end are left out; everything kept is copied byte for byte. Returns
	 * null when it's cut short, has no frames, or a frame has more than $maxPixels.
	 */
	public static function clean(string $gif, int $maxPixels): ?string
	{
		$length = strlen($gif);
		if ($length < 13 || !in_array(substr($gif, 0, 6), ['GIF87a', 'GIF89a'], true)) {
			return null;
		}
		$at = 13 + self::colorTable(ord($gif[10]));
		if ($at > $length) {
			return null;
		}
		$clean = substr($gif, 0, $at);
		$frames = 0;
		// A graphic control extension (timing and transparency) belongs to the frame after it
		$control = '';
		while ($at < $length) {
			$start = $at;
			$block = $gif[$at];
			if ($block === "\x21") {
				$end = self::skipData($gif, $at + 2);
				if ($end === null) {
					return null;
				}
				$at = $end;
				$label = $gif[$start + 1];
				$extension = substr($gif, $start, $at - $start);
				if ($label === "\xF9") {
					$control = $extension;
				} elseif ($label === "\xFF" && in_array(substr($extension, 3, 11), self::LOOPS, true)) {
					$clean .= $extension;
				} elseif ($label === "\x01") {
					// Plain text, which browsers don't show, uses up the control before it
					$control = '';
				}
			} elseif ($block === "\x2C") {
				if ($at + 10 > $length) {
					return null;
				}
				$size = unpack('vwidth/vheight', $gif, $at + 5);
				$pixels = $size['width'] * $size['height'];
				if ($pixels < 1 || $pixels > $maxPixels) {
					return null;
				}
				// The descriptor, its color table, the LZW code size, then the pixels
				$end = self::skipData($gif, $at + 10 + self::colorTable(ord($gif[$at + 9])) + 1);
				if ($end === null) {
					return null;
				}
				$at = $end;
				$clean .= $control.substr($gif, $start, $at - $start);
				$control = '';
				$frames++;
			} else {
				// The trailer. Anything else here isn't part of the image, and browsers stop too.
				break;
			}
		}
		return $frames === 0 ? null : $clean."\x3B";
	}

	/** The bytes in the color table these flags describe, or 0 when there isn't one */
	private static function colorTable(int $flags): int
	{
		return ($flags & 0x80) === 0 ? 0 : 3 * (2 << ($flags & 7));
	}

	/** The position after the data sub-blocks at $at, or null when the file ends first */
	private static function skipData(string $gif, int $at): ?int
	{
		$length = strlen($gif);
		while ($at < $length) {
			$size = ord($gif[$at]);
			$at += $size + 1;
			if ($size === 0) {
				return $at;
			}
		}
		return null;
	}
}
