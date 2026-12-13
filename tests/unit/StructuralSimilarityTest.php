<?php

declare(strict_types=1);

namespace OCA\SmartDuplicates\Tests;

use OCA\SmartDuplicates\Service\StructuralSimilarity;
use OCA\SmartDuplicates\Tests\Helper\ImageFactory;
use PHPUnit\Framework\TestCase;

final class StructuralSimilarityTest extends TestCase {
	public function testIdenticalIsOne(): void {
		$img = ImageFactory::pattern();
		self::assertSame(1.0, StructuralSimilarity::compare($img, $img));
	}

	public function testNoisyCopyIsHigh(): void {
		$img = ImageFactory::pattern();
		$copy = ImageFactory::noisyCopy($img);
		self::assertGreaterThan(0.9, StructuralSimilarity::compare($img, $copy));
	}

	public function testDifferentIsLow(): void {
		$a = ImageFactory::pattern(seed: 1);
		$b = ImageFactory::pattern(seed: 42);
		self::assertLessThan(0.5, StructuralSimilarity::compare($a, $b));
	}

	public function testMismatchedSizeIsZero(): void {
		self::assertSame(0.0, StructuralSimilarity::ssim([[0.5]], [[0.5, 0.5], [0.5, 0.5]]));
	}
}
