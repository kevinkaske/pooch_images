<?php
declare(strict_types=1);

namespace PoochImages\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use PoochImages\Images;
use PoochImages\Refused;
use PoochImages\Settings;

final class ImagesTest extends TestCase
{
	private string $scratch;

	protected function setUp(): void
	{
		$GLOBALS['config'] = ['address' => 'https://www.example.com', 'controller_indent' => false];
		$this->scratch = sys_get_temp_dir().'/pooch_images_src_'.bin2hex(random_bytes(4));
		mkdir($this->scratch);
	}

	protected function tearDown(): void
	{
		exec('rm -rf '.escapeshellarg($this->scratch).' '.escapeshellarg(ROOT.'/public/uploads'));
		unset($GLOBALS['config']);
	}

	private static function images(array $settings = []): Images
	{
		return new Images(['images' => $settings]);
	}

	/** A JPEG with a red top-left corner, and an EXIF block with Orientation (and a GPS pointer) */
	private function jpeg(int $w, int $h, ?int $orientation = null): string
	{
		$image = imagecreatetruecolor($w, $h);
		imagefilledrectangle($image, 0, 0, $w - 1, $h - 1, imagecolorallocate($image, 40, 120, 200));
		imagefilledrectangle($image, 0, 0, (int) ($w / 4), (int) ($h / 4), imagecolorallocate($image, 255, 0, 0));
		ob_start();
		imagejpeg($image, null, 95);
		$data = ob_get_clean();
		if ($orientation !== null) {
			// IFD0 with Orientation and a GPSInfo pointer to an (empty) GPS IFD
			$tiff = 'II*'."\0".pack('V', 8).pack('v', 2)
				.pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
				.pack('vvVV', 0x8825, 4, 1, 38).pack('V', 0)
				.pack('v', 0).pack('V', 0);
			$app1 = "Exif\0\0".$tiff;
			$data = substr($data, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($data, 2);
		}
		return $this->write('photo.jpg', $data);
	}

	private function write(string $name, string $data): string
	{
		$file = $this->scratch.'/'.bin2hex(random_bytes(3)).'-'.$name;
		file_put_contents($file, $data);
		return $file;
	}

	private static function file(string $path): string
	{
		return ROOT.'/public/'.$path;
	}

	/** Is the pixel at (x, y) red? */
	private static function red(string $file, int $x, int $y): bool
	{
		$image = imagecreatefromstring(file_get_contents($file));
		$color = imagecolorsforindex($image, imagecolorat($image, $x, $y));
		return $color['red'] > 200 && $color['green'] < 60 && $color['blue'] < 60;
	}

	public function testSavesUnderARandomNameWithResizedCopies(): void
	{
		$path = self::images()->saveFile($this->jpeg(1600, 1200), 'products');
		self::assertMatchesRegularExpression('#^uploads/products/[a-f0-9]{32}\.jpg$#', $path);
		self::assertSame([1600, 1200], array_slice(getimagesize(self::file($path)), 0, 2));
		self::assertSame([400, 300], array_slice(getimagesize(self::file(Images::sizedPath($path, 400))), 0, 2));
		self::assertSame([1000, 750], array_slice(getimagesize(self::file(Images::sizedPath($path, 1000))), 0, 2));
		self::assertSame([], glob(ROOT.'/public/uploads/products/.tmp-*'), 'no temporary files left');

		$medium = self::images()->saveFile($this->jpeg(800, 600));
		self::assertFileExists(self::file(Images::sizedPath($medium, 400)));
		self::assertFileDoesNotExist(self::file(Images::sizedPath($medium, 1000)), 'no copy wider than the original');
	}

	public function testMetadataIsRemovedAndPhotosAreTurnedUpright(): void
	{
		$source = $this->jpeg(1600, 1200, 6);
		self::assertSame(6, exif_read_data($source)['Orientation']);
		self::assertStringContainsString('GPS', exif_read_data($source)['SectionsFound']);

		$path = self::images()->saveFile($source);
		$saved = self::file($path);
		self::assertStringNotContainsString("Exif\0\0", file_get_contents($saved), 'no EXIF block left in the original');
		self::assertStringNotContainsString('GPS', (string) (@exif_read_data($saved)['SectionsFound'] ?? ''));
		// Orientation 6: turn a quarter clockwise, so the red corner moves to the top right
		self::assertSame([1200, 1600], array_slice(getimagesize($saved), 0, 2));
		self::assertTrue(self::red($saved, 1199 - 10, 10));
		self::assertFalse(self::red($saved, 10, 10));
		self::assertSame([400, 533], array_slice(getimagesize(self::file(Images::sizedPath($path, 400))), 0, 2));

		// Orientation 8: a quarter anticlockwise, red moves to the bottom left
		$saved = self::file(self::images()->saveFile($this->jpeg(1600, 1200, 8)));
		self::assertTrue(self::red($saved, 10, 1599 - 10));
		// Orientation 3: half a turn, red moves to the bottom right
		$saved = self::file(self::images()->saveFile($this->jpeg(1600, 1200, 3)));
		self::assertTrue(self::red($saved, 1599 - 10, 1199 - 10));
		// Orientation 2: mirrored, red moves to the top right
		$saved = self::file(self::images()->saveFile($this->jpeg(1600, 1200, 2)));
		self::assertSame([1600, 1200], array_slice(getimagesize($saved), 0, 2));
		self::assertTrue(self::red($saved, 1599 - 10, 10));
	}

	public function testMetadataCanBeKept(): void
	{
		$saved = self::file(self::images(['strip_metadata' => false])->saveFile($this->jpeg(1600, 1200, 6)));
		self::assertSame(6, exif_read_data($saved)['Orientation']);
		self::assertSame([1600, 1200], array_slice(getimagesize($saved), 0, 2), 'the original is kept as it is');
	}

	public function testTransparencyIsKeptAndGifsAreLeftAsTheyAre(): void
	{
		$png = imagecreatetruecolor(1200, 600);
		imagealphablending($png, false);
		imagesavealpha($png, true);
		imagefilledrectangle($png, 0, 0, 1199, 599, imagecolorallocatealpha($png, 0, 0, 0, 127));
		$source = $this->scratch.'/clear.png';
		imagepng($png, $source);
		$path = self::images()->saveFile($source);
		foreach ([$path, Images::sizedPath($path, 400)] as $each) {
			$image = imagecreatefrompng(self::file($each));
			self::assertSame(127, imagecolorsforindex($image, imagecolorat($image, 10, 10))['alpha'], $each);
		}

		// A palette PNG (as many tools save small images) works too
		$palette = imagecreate(1200, 600);
		imagecolorallocate($palette, 10, 200, 10);
		$source = $this->scratch.'/palette.png';
		imagepng($palette, $source);
		self::assertFileExists(self::file(Images::sizedPath(self::images()->saveFile($source), 400)));

		$gif = $this->scratch.'/moving.gif';
		imagegif(imagecreatetruecolor(1200, 600), $gif);
		$path = self::images()->saveFile($gif);
		self::assertStringEndsWith('.gif', $path);
		self::assertSame(md5_file($gif), md5_file(self::file($path)), 'GIFs are saved as they are, so animations keep working');
		self::assertFileDoesNotExist(self::file(Images::sizedPath($path, 400)));
	}

	public function testRefusesWhatIsntAnAllowedImage(): void
	{
		$small = imagecreatetruecolor(200, 200);
		ob_start();
		imagepng($small);
		$png = ob_get_clean();
		$cases = [
			'text named .jpg' => [[], $this->write('notes.jpg', 'just some text'), 'Upload a JPEG, PNG, WebP or GIF image.'],
			'HTML named .png' => [[], $this->write('page.png', '<html><script>alert(1)</script></html>'), 'Upload a JPEG, PNG, WebP or GIF image.'],
			'a PNG named .jpg, when only JPEG is allowed' => [['types' => ['image/jpeg']], $this->write('x.jpg', $png), 'Upload a JPEG image.'],
			'too many bytes' => [['max_bytes' => 100], $this->write('x.png', $png), 'The image is too large. The limit is 0 KB.'],
			'too many pixels' => [['max_pixels' => 10000], $this->write('x.png', $png), 'The image is too large: the limit is 0 megapixels.'],
			'a damaged JPEG' => [[], $this->write('x.jpg', substr(file_get_contents($this->jpeg(400, 400)), 0, 400)), null],
		];
		foreach ($cases as $name => [$settings, $file, $message]) {
			try {
				self::images($settings)->saveFile($file);
				self::fail('saved '.$name);
			} catch (Refused $e) {
				if ($message !== null) {
					self::assertSame($message, $e->getMessage(), $name);
				}
			}
		}
		self::assertSame([], glob(ROOT.'/public/uploads/*') ?: [], 'nothing saved');
	}

	public function testUploadsMustBeRealUploads(): void
	{
		$images = self::images();
		self::assertNull($images->save(null));
		self::assertNull($images->save(['error' => UPLOAD_ERR_NO_FILE]));
		$cases = [
			'too large for PHP' => [['error' => UPLOAD_ERR_INI_SIZE], 'The image is too large. The limit is 10 MB.'],
			'a partial upload' => [['error' => UPLOAD_ERR_PARTIAL, 'tmp_name' => ''], 'The image couldn\'t be uploaded. Please try again.'],
			// A file on the server that wasn't uploaded in this request
			'any other file' => [['error' => UPLOAD_ERR_OK, 'tmp_name' => $this->jpeg(100, 100)], 'The image couldn\'t be uploaded. Please try again.'],
		];
		foreach ($cases as $name => [$file, $message]) {
			try {
				$images->save($file);
				self::fail('saved '.$name);
			} catch (Refused $e) {
				self::assertSame($message, $e->getMessage(), $name);
			}
		}
	}

	public function testDeleteRemovesTheImageAndItsCopies(): void
	{
		$images = self::images();
		$path = $images->saveFile($this->jpeg(1600, 1200));
		$keep = $images->saveFile($this->jpeg(1600, 1200));
		self::assertCount(6, glob(ROOT.'/public/uploads/*'));
		self::assertTrue($images->delete($path));
		self::assertSame([], glob(self::file(substr($path, 0, -4)).'*'));
		self::assertCount(3, glob(ROOT.'/public/uploads/*'), 'other images untouched');

		file_put_contents(ROOT.'/public/secret.txt', 'x');
		foreach (['../secret.txt', 'uploads/../secret.txt', 'secret.txt', 'uploads/x.php', 'other/'.basename($keep), '/'.$keep, 'uploads/'.str_repeat('g', 32).'.jpg'] as $bad) {
			self::assertFalse($images->delete($bad), $bad);
		}
		self::assertFileExists(ROOT.'/public/secret.txt');
		self::assertFileExists(self::file($keep));
	}

	public function testUrlsAndSrcset(): void
	{
		$images = self::images();
		$path = $images->saveFile($this->jpeg(1600, 1200), 'products');
		$base = 'https://www.example.com/';
		self::assertSame($base.$path, $images->url($path));
		self::assertSame($base.Images::sizedPath($path, 400), $images->url($path, 'small'));
		self::assertSame($base.$path, $images->url($path, 'huge'), 'an unknown size gives the original');
		self::assertSame($base.Images::sizedPath($path, 400).' 400w, '.$base.Images::sizedPath($path, 1000).' 1000w', $images->srcset($path));
		self::assertSame(' srcset="'.$images->srcset($path).'" sizes="(min-width: 800px) 50vw, 100vw"', $images->attributes($path, '(min-width: 800px) 50vw, 100vw'));

		// Only one copy (the original is narrower than 1000): the original is listed with its width
		$medium = $images->saveFile($this->jpeg(800, 600));
		self::assertSame($base.Images::sizedPath($medium, 400).' 400w, '.$base.$medium.' 800w', $images->srcset($medium));
		self::assertSame('', $images->srcset($images->saveFile($this->jpeg(300, 200))), 'no copies, no srcset');

		// An app in a folder, and the view helpers
		$GLOBALS['config']['controller_indent'] = 'shop';
		self::assertSame('https://www.example.com/shop/'.$path, poochImageUrl($path));
		self::assertStringStartsWith('https://www.example.com/shop/'.Images::sizedPath($path, 400).' 400w', poochImageSrcset($path));
		self::assertStringStartsWith(' srcset="', poochImageAttributes($path, '100vw'));

		$this->expectException(InvalidArgumentException::class);
		$images->url('uploads/../config/config.php');
	}

	public function testRegenerateMakesMissingCopies(): void
	{
		$path = self::images()->saveFile($this->jpeg(1600, 1200), 'products');
		$wider = self::images(['sizes' => ['small' => 400, 'large' => 1000, 'huge' => 1400]]);
		self::assertFileDoesNotExist(self::file(Images::sizedPath($path, 1400)));
		self::assertSame(1, $wider->regenerate('products'), 'only the missing copy is counted');
		self::assertSame([1400, 1050], array_slice(getimagesize(self::file(Images::sizedPath($path, 1400))), 0, 2));
		self::assertSame(0, $wider->regenerate('products'), 'nothing missing now');
	}

	public function testFilesNormalizesMultipleUploads(): void
	{
		self::assertSame([], Images::files(null));
		self::assertSame([], Images::files(['name' => '', 'error' => UPLOAD_ERR_NO_FILE]));
		$single = ['name' => 'a.jpg', 'type' => 'image/jpeg', 'tmp_name' => '/tmp/a', 'error' => 0, 'size' => 1];
		self::assertSame([$single], Images::files($single));
		$multiple = [
			'name' => ['a.jpg', '', 'c.png'], 'type' => ['image/jpeg', '', 'image/png'], 'tmp_name' => ['/tmp/a', '', '/tmp/c'],
			'error' => [0, UPLOAD_ERR_NO_FILE, 0], 'size' => [1, 0, 3],
		];
		self::assertSame(['a.jpg', 'c.png'], array_column(Images::files($multiple), 'name'));
		$this->expectException(Refused::class);
		$this->expectExceptionMessage('Choose at most 1 image.');
		self::images()->saveAll($multiple, '', 1);
	}

	public function testSettings(): void
	{
		$settings = Settings::fromConfig([]);
		self::assertSame('uploads', $settings['folder']);
		self::assertSame(ROOT.'/public', $settings['public_dir']);
		self::assertSame(['small' => 400, 'large' => 1000], $settings['sizes']);
		self::assertSame(['small' => 300, 'large' => 900], Settings::fromConfig(['images' => ['sizes' => ['large' => 900, 'small' => 300]]])['sizes'], 'narrowest first');
		$bad = [['folder' => '../x'], ['folder' => ''], ['folder' => 'Up Loads'], ['types' => ['image/svg+xml']], ['sizes' => [400]],
			['sizes' => ['x' => 5]], ['max_bytes' => '10MB'], ['max_pixels' => 0]];
		foreach ($bad as $settings) {
			try {
				Settings::fromConfig(['images' => $settings]);
				self::fail('accepted '.json_encode($settings));
			} catch (InvalidArgumentException) {
				self::assertTrue(true);
			}
		}
		$this->expectException(InvalidArgumentException::class);
		self::images()->saveFile($this->jpeg(100, 100), '../escape');
	}
}
