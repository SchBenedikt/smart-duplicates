<?php

declare(strict_types=1);

namespace OCA\SmartDuplicates\Tests;

use OCA\SmartDuplicates\Service\DetectionConfig;
use OCA\SmartDuplicates\Service\DuplicateClassifier;
use OCA\SmartDuplicates\Service\ImageMetadata;
use OCA\SmartDuplicates\Service\PerceptualHash;
use OCA\SmartDuplicates\Service\StructuralSimilarity;
use OCA\SmartDuplicates\Tests\Helper\ImageFactory;
use PHPUnit\Framework\TestCase;

final class DuplicateClassifierTest extends TestCase {
	private DuplicateClassifier $classifier;
	private DetectionConfig $config;

	protected function setUp(): void {
		$this->classifier = new DuplicateClassifier();
		$this->config = new DetectionConfig();
	}

	private function meta(int $fileId, array $overrides = []): ImageMetadata {
		return new ImageMetadata(
			fileId: $fileId,
			ownerId: 'alice',
			path: '/files/a' . $fileId . '.jpg',
			name: 'IMG_' . $fileId . '.jpg',
			mimeType: 'image/jpeg',
			size: $overrides['size'] ?? 4000000,
			mtime: 1700000000,
			width: $overrides['width'] ?? 6000,
			height: $overrides['height'] ?? 4000,
			sha256: $overrides['sha256'] ?? null,
			captureTime: $overrides['captureTime'] ?? 1718445045,
			captureTimeHasTimezone: true,
			cameraMake: $overrides['cameraMake'] ?? 'Canon',
			cameraModel: $overrides['cameraModel'] ?? 'EOS R5',
			imageUniqueId: $overrides['imageUniqueId'] ?? null,
			gpsLat: $overrides['gpsLat'] ?? 52.52,
			gpsLng: $overrides['gpsLng'] ?? 13.40,
		);
	}

	public function testExactShaIsExactDuplicate(): void {
		$img = ImageFactory::pattern();
		$hashes = PerceptualHash::all($img);
		$a = $this->meta(1, ['sha256' => str_repeat('a', 64)]);
		$b = $this->meta(2, ['sha256' => str_repeat('a', 64), 'size' => 4000000]);
		$result = $this->classifier->classify($a, $b, $hashes, $hashes, 1.0, $this->config);
		self::assertSame(DuplicateClassifier::EXACT, $result['category']);
		self::assertSame(1.0, $result['confidence']);
	}

	public function testCompressedCopy(): void {
		$original = ImageFactory::pattern();
		$copy = ImageFactory::noisyCopy($original);
		$a = $this->meta(1);
		$b = $this->meta(2, ['size' => 300000, 'width' => 1600, 'height' => 1067]);
		// Same aspect ratio, same capture time, strong hash + SSIM.
		$ssim = StructuralSimilarity::compare($original, $copy);
		$result = $this->classifier->classify($a, $b, PerceptualHash::all($original), PerceptualHash::all($copy), $ssim, $this->config);
		self::assertSame(DuplicateClassifier::COMPRESSED_COPY, $result['category']);
		self::assertGreaterThanOrEqual(0.85, $result['confidence']);
	}

	public function testDifferentImagesAreIndependent(): void {
		$aImg = ImageFactory::pattern(seed: 1);
		$bImg = ImageFactory::pattern(seed: 77);
		$a = $this->meta(1);
		$b = $this->meta(2, ['captureTime' => 1718445045 + 7200]);
		$result = $this->classifier->classify($a, $b, PerceptualHash::all($aImg), PerceptualHash::all($bImg), 0.2, $this->config);
		self::assertSame(DuplicateClassifier::INDEPENDENT, $result['category']);
	}

	public function testHashAloneWithoutSsimIsUncertain(): void {
		$img = ImageFactory::pattern();
		$hashes = PerceptualHash::all($img);
		$a = $this->meta(1);
		$b = $this->meta(2);
		$result = $this->classifier->classify($a, $b, $hashes, $hashes, null, $this->config);
		self::assertSame(DuplicateClassifier::UNCERTAIN, $result['category']);
	}

	public function testBurstShotIsNotCleanable(): void {
		$original = ImageFactory::pattern();
		$copy = ImageFactory::noisyCopy($original);
		$a = $this->meta(1);
		$b = $this->meta(2, ['captureTime' => 1718445045 + 3]);
		// 3 seconds later + similar pixels: still not a confident copy
		// when SSIM is mediocre.
		$result = $this->classifier->classify($a, $b, PerceptualHash::all($original), PerceptualHash::all($copy), 0.5, $this->config);
		self::assertSame(DuplicateClassifier::INDEPENDENT, $result['category']);
	}

	public function testCropIsEditedVersion(): void {
		$original = ImageFactory::pattern();
		$copy = ImageFactory::noisyCopy($original);
		$a = $this->meta(1);
		$b = $this->meta(2, ['width' => 3000, 'height' => 3000]);
		$result = $this->classifier->classify($a, $b, PerceptualHash::all($original), PerceptualHash::all($copy), 0.9, $this->config);
		self::assertSame(DuplicateClassifier::EDITED_VERSION, $result['category']);
	}
}
