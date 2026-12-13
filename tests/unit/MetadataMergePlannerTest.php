<?php

declare(strict_types=1);

namespace OCA\SmartDuplicates\Tests;

use OCA\SmartDuplicates\Service\ImageMetadata;
use OCA\SmartDuplicates\Service\MetadataMergePlanner;
use PHPUnit\Framework\TestCase;

final class MetadataMergePlannerTest extends TestCase {
	public function testAddsMissingGpsAndCamera(): void {
		$planner = new MetadataMergePlanner();
		$best = new ImageMetadata(fileId: 1, width: 6000, height: 4000);
		$copy = new ImageMetadata(fileId: 2, gpsLat: 52.52, gpsLng: 13.40, cameraModel: 'EOS R5', description: 'Birthday', keywords: ['family', 'party']);
		$plan = $planner->plan([$best, $copy], $best);
		self::assertArrayHasKey('gps_lat', $plan['additions']);
		self::assertArrayHasKey('camera_model', $plan['additions']);
		self::assertArrayHasKey('description', $plan['additions']);
		self::assertArrayHasKey('keywords', $plan['additions']);
		self::assertSame([], $plan['conflicts']);
	}

	public function testConflictingCaptureTimesAreReportedNotOverwritten(): void {
		$planner = new MetadataMergePlanner();
		$best = new ImageMetadata(fileId: 1, captureTime: 1718445045);
		$copy = new ImageMetadata(fileId: 2, captureTime: 1718446000);
		$plan = $planner->plan([$best, $copy], $best);
		self::assertSame('capture_time', ($plan['conflicts'][0]['field'] ?? null));
		self::assertArrayNotHasKey('capture_time', $plan['additions']);
	}

	public function testFileSpecificFieldsNeverCopied(): void {
		$planner = new MetadataMergePlanner();
		$best = new ImageMetadata(fileId: 1, width: 6000, height: 4000, orientation: 1);
		$copy = new ImageMetadata(fileId: 2, width: 1600, height: 1067, orientation: 6);
		$plan = $planner->plan([$best, $copy], $best);
		self::assertArrayNotHasKey('width', $plan['additions']);
		self::assertArrayNotHasKey('orientation', $plan['additions']);
	}
}
