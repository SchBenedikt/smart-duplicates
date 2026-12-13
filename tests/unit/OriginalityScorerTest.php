<?php

declare(strict_types=1);

namespace OCA\SmartDuplicates\Tests;

use OCA\SmartDuplicates\Service\DetectionConfig;
use OCA\SmartDuplicates\Service\ImageMetadata;
use OCA\SmartDuplicates\Service\OriginalityScorer;
use PHPUnit\Framework\TestCase;

final class OriginalityScorerTest extends TestCase {
	private OriginalityScorer $scorer;
	private DetectionConfig $config;

	protected function setUp(): void {
		$this->scorer = new OriginalityScorer();
		$this->config = new DetectionConfig();
	}

	private function original(): ImageMetadata {
		return new ImageMetadata(
			fileId: 1,
			name: 'IMG_20240615_123045.jpg',
			mimeType: 'image/jpeg',
			size: 5200000,
			mtime: 1718445400,
			width: 6000,
			height: 4000,
			captureTime: 1718445045,
			captureTimeHasTimezone: true,
			captureTimePrecision: 0,
			cameraMake: 'Canon',
			cameraModel: 'EOS R5',
			lensModel: 'RF24-105mm',
			exposureTime: 0.004,
			iso: 200,
			fNumber: 2.8,
			focalLength: 50.0,
			gpsLat: 52.52,
			gpsLng: 13.40,
			imageUniqueId: 'uid-1',
		);
	}

	private function whatsappCopy(): ImageMetadata {
		return new ImageMetadata(
			fileId: 2,
			name: 'WhatsApp Image 2024-06-15 at 12.31.10.jpeg',
			mimeType: 'image/jpeg',
			size: 180000,
			mtime: 1718445100,
			width: 1600,
			height: 1067,
		);
	}

	public function testOriginalBeatsWhatsAppCopy(): void {
		$group = [$this->original(), $this->whatsappCopy()];
		$results = $this->scorer->scoreGroup($group, $this->config);
		self::assertTrue($results[1]['is_recommended']);
		self::assertGreaterThan($results[2]['score'], $results[1]['score']);
		self::assertContains('complete_camera_metadata', $results[1]['reasons']);
		self::assertContains('has_gps', $results[1]['reasons']);
	}

	public function testUpscaledCopyDoesNotAutomaticallyWin(): void {
		$original = $this->original();
		$upscaled = new ImageMetadata(
			fileId: 3,
			name: 'IMG_20240615_123045_copy.jpg',
			mimeType: 'image/jpeg',
			size: 9000000,
			width: 12000,
			height: 8000,
			software: 'SomeUpscaler 1.0',
		);
		$group = [$original, $upscaled];
		$results = $this->scorer->scoreGroup($group, $this->config, [1 => 0.9, 3 => 0.2]);
		self::assertTrue($results[1]['is_recommended']);
	}

	public function testRawWinsOverJpeg(): void {
		$jpeg = $this->original();
		$raw = new ImageMetadata(
			fileId: 4,
			name: 'IMG_20240615_123045.cr2',
			mimeType: 'image/x-canon-cr2',
			size: 25000000,
			width: 6000,
			height: 4000,
			captureTime: 1718445045,
			cameraMake: 'Canon',
			cameraModel: 'EOS R5',
		);
		$results = $this->scorer->scoreGroup([$jpeg, $raw], $this->config);
		self::assertTrue($results[4]['is_recommended']);
	}

	public function testEmptyGroupIsSafe(): void {
		self::assertSame([], $this->scorer->scoreGroup([], $this->config));
	}

	public function testConfigWeightsNormalise(): void {
		$config = DetectionConfig::fromArray([
			'weight_camera_metadata' => 2.0,
			'weight_capture_time' => 2.0,
		]);
		$sum = $config->weightCameraMetadata + $config->weightCaptureTime
			+ $config->weightResolutionDetail + $config->weightImageQuality
			+ $config->weightGps + $config->weightOriginalFormat + $config->weightFilenameOrigin;
		self::assertEqualsWithDelta(1.0, $sum, 0.001);
	}
}
