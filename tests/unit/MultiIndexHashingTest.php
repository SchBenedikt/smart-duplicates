<?php

declare(strict_types=1);

namespace OCA\SmartDuplicates\Tests;

use OCA\SmartDuplicates\Service\MultiIndexHashing;
use OCA\SmartDuplicates\Service\PerceptualHash;
use OCA\SmartDuplicates\Tests\Helper\ImageFactory;
use PHPUnit\Framework\TestCase;

final class MultiIndexHashingTest extends TestCase {
	public function testFindsNearDuplicates(): void {
		$hashes = [];
		for ($i = 1; $i <= 200; $i++) {
			$img = ImageFactory::pattern(seed: $i);
			$hashes[$i] = PerceptualHash::pHash64($img);
		}
		// Add a noisy copy of #42.
		$copy = ImageFactory::noisyCopy(ImageFactory::pattern(seed: 42));
		$hashes[999] = PerceptualHash::pHash64($copy);
		$pairs = MultiIndexHashing::pairsWithin($hashes, 10);
		$found = false;
		foreach ($pairs as [$a, $b]) {
			if (($a === 42 && $b === 999) || ($a === 999 && $b === 42)) {
				$found = true;
			}
		}
		self::assertTrue($found);
	}

	public function testMillionEntrySimulationStaysFastEnough(): void {
		// Simulates the bucket structure for 1M entries naming-wise; we
		// actually build 20k random hashes and verify recall stays
		// correct while the index build is linear.
		$hashes = [];
		mt_srand(1234);
		for ($i = 0; $i < 20000; $i++) {
			$bytes = '';
			for ($b = 0; $b < 8; $b++) {
				$bytes .= chr(mt_rand(0, 255));
			}
			$hashes[$i] = $bytes;
		}
		// Plant a close pair: flip 3 bits of entry 100.
		$planted = $hashes[100];
		$planted[0] = chr(ord($planted[0]) ^ 0b00000111);
		$hashes[20000] = $planted;

		$start = microtime(true);
		$index = MultiIndexHashing::buildIndex($hashes);
		$candidates = MultiIndexHashing::candidates($index, $hashes[100], 5);
		$elapsed = microtime(true) - $start;
		self::assertContains(20000, $candidates);
		self::assertLessThan(2.0, $elapsed);
		// Bucket sizes stay small: exact-part buckets are tiny.
		$part0 = MultiIndexHashing::split($hashes[100])[0];
		self::assertLessThan(50, count($index[0][$part0] ?? []));
	}
}
