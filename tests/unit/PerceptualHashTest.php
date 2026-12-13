<?php

declare(strict_types=1);

namespace OCA\SmartDuplicates\Tests;

use OCA\SmartDuplicates\Service\PerceptualHash;
use OCA\SmartDuplicates\Tests\Helper\ImageFactory;
use PHPUnit\Framework\TestCase;

final class PerceptualHashTest extends TestCase {
	public function testIdenticalImagesHaveZeroDistance(): void {
		$img = ImageFactory::pattern();
		$a = PerceptualHash::all($img);
		$b = PerceptualHash::all(ImageFactory::pattern());
		foreach (['phash64', 'phash256', 'dhash64', 'ahash64', 'color_hash'] as $key) {
			self::assertSame(0, PerceptualHash::hamming($a[$key], $b[$key]), $key);
		}
		self::assertSame(8, strlen($a['phash64']));
		self::assertSame(32, strlen($a['phash256']));
	}

	public function testNoisyCopyStaysClose(): void {
		$img = ImageFactory::pattern();
		$copy = ImageFactory::noisyCopy($img);
		$d = PerceptualHash::hamming(PerceptualHash::pHash64($img), PerceptualHash::pHash64($copy));
		self::assertLessThanOrEqual(5, $d);
	}

	public function testBlurredCopyStaysClose(): void {
		$img = ImageFactory::pattern();
		$copy = ImageFactory::blurred($img);
		$d = PerceptualHash::hamming(PerceptualHash::pHash64($img), PerceptualHash::pHash64($copy));
		// A 2x2 block blur is a strong degradation; pHash distance stays
		// far below the distance between unrelated photos (~32).
		self::assertLessThanOrEqual(16, $d);
	}

	public function testDifferentImagesAreFar(): void {
		$a = ImageFactory::pattern(seed: 1);
		$b = ImageFactory::pattern(seed: 99);
		$d = PerceptualHash::hamming(PerceptualHash::pHash64($a), PerceptualHash::pHash64($b));
		self::assertGreaterThan(10, $d);
		self::assertGreaterThan(16, $d);
	}

	public function testHammingLengths(): void {
		self::assertSame(PHP_INT_MAX, PerceptualHash::hamming('a', 'ab'));
		self::assertSame(0.0, PerceptualHash::similarity('', ''));
		self::assertSame(1.0, PerceptualHash::similarity("\xFF", "\xFF"));
		self::assertSame(0.0, PerceptualHash::similarity("\xFF", "\x00"));
	}

	public function testSolidImagesDoNotCrash(): void {
		$img = ImageFactory::solid();
		$hashes = PerceptualHash::all($img);
		foreach ($hashes as $value) {
			self::assertNotSame('', $value);
		}
	}
}
