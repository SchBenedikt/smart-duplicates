<?php

declare(strict_types=1);

namespace OCA\SmartDuplicates\Tests;

use OCA\SmartDuplicates\Service\ImageData;
use OCA\SmartDuplicates\Service\PerceptualHash;
use PHPUnit\Framework\TestCase;

/**
 * End-to-end with real image bytes (GD): original vs. recompressed,
 * resized and renamed copy — the WhatsApp scenario.
 */
final class GdImageRoundTripTest extends TestCase {
	protected function setUp(): void {
		if (!extension_loaded('gd')) {
			self::markTestSkipped('GD not available');
		}
	}

	private function makeJpeg(int $w, int $h, int $quality, int $seed = 7): string {
		$img = imagecreatetruecolor($w, $h);
		for ($y = 0; $y < $h; $y++) {
			for ($x = 0; $x < $w; $x++) {
				$r = (int)(($x * 255) / max(1, $w));
				$g = (int)(($y * 255) / max(1, $h));
				$b = (int)((($x + $y) * 13 + $seed * 17) % 256);
				imagesetpixel($img, $x, $y, imagecolorallocate($img, $r, $g, $b));
			}
		}
		// Draw some structure so hashes differ between scenes.
		for ($i = 0; $i < 12; $i++) {
			$color = imagecolorallocate($img, ($i * 37) % 256, ($i * 91) % 256, ($i * 53) % 256);
			imagefilledrectangle($img, (int)($w * $i / 12), (int)($h * $i / 12), (int)($w * $i / 12) + 20, (int)($h * $i / 12) + 20, $color);
		}
		ob_start();
		imagejpeg($img, null, $quality);
		$bytes = (string)ob_get_clean();
		return $bytes;
	}

	public function testOriginalVsCompressedResizedCopy(): void {
		$originalBytes = $this->makeJpeg(800, 600, 95);
		$copyBytes = $this->makeJpeg(320, 240, 55);

		$original = ImageData::fromBytes($originalBytes, false, 100_000_000, 64, 64);
		$copy = ImageData::fromBytes($copyBytes, false, 100_000_000, 64, 64);
		self::assertNotNull($original);
		self::assertNotNull($copy);

		$distance = PerceptualHash::hamming(
			PerceptualHash::pHash64($original),
			PerceptualHash::pHash64($copy),
		);
		self::assertLessThanOrEqual(16, $distance);
	}

	public function testCorruptBytesReturnNull(): void {
		self::assertNull(ImageData::fromBytes('this is not an image', false));
	}

	public function testOversizedHeaderIsRejected(): void {
		// A tiny PNG claiming huge dimensions via IHDR would be caught by
		// the pixel guard; here we simply verify the guard path with a
		// small maxPixels budget.
		$bytes = $this->makeJpeg(200, 200, 90);
		self::assertNull(ImageData::fromBytes($bytes, false, 100, 64, 64));
	}
}
