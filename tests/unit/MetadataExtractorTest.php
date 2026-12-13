<?php

declare(strict_types=1);

namespace OCA\SmartDuplicates\Tests;

use OCA\SmartDuplicates\Service\ImageMetadata;
use OCA\SmartDuplicates\Service\MetadataExtractor;
use PHPUnit\Framework\TestCase;

final class MetadataExtractorTest extends TestCase {
	public function testParsesExifDateTime(): void {
		[$ts, $precision] = MetadataExtractor::parseExifTime('2024:06:15 12:30:45', null, null);
		self::assertNotNull($ts);
		self::assertSame(0, $precision);
		self::assertSame('2024-06-15 12:30:45', date('Y-m-d H:i:s', $ts));
	}

	public function testParsesWithTimezoneOffset(): void {
		[$withTz,] = MetadataExtractor::parseExifTime('2024:06:15 12:30:45', '+02:00', null);
		[$noTz,] = MetadataExtractor::parseExifTime('2024:06:15 12:30:45', null, null);
		self::assertNotNull($withTz);
		self::assertNotNull($noTz);
		// +02:00 instant is 2 hours earlier than the naive local reading.
		self::assertSame(7200, $noTz - $withTz);
	}

	public function testZeroDateIsMissingNotConflicting(): void {
		[$ts,] = MetadataExtractor::parseExifTime('0000:00:00 00:00:00', null, null);
		self::assertNull($ts);
	}

	public function testFromFlatExifBuildsMetadata(): void {
		$extractor = new MetadataExtractor();
		$meta = $extractor->fromFlatExif([
			'EXIF.DateTimeOriginal' => '2024:01:02 03:04:05',
			'EXIF.ImageUniqueID' => 'abc123',
			'IFD0.Make' => 'Canon',
			'IFD0.Model' => 'EOS R5',
			'EXIF.ISOSpeedRatings' => 200,
			'EXIF.FNumber' => '28/10',
			'EXIF.ExposureTime' => '1/250',
			'EXIF.FocalLength' => '50/1',
			'GPS.GPSLatitude' => '52/1 31/1 0/1',
			'GPS.GPSLatitudeRef' => 'N',
			'GPS.GPSLongitude' => '13/1 24/1 0/1',
			'GPS.GPSLongitudeRef' => 'E',
		], [
			'fileId' => 7,
			'ownerId' => 'alice',
			'path' => '/files/IMG_1.jpg',
			'name' => 'IMG_1.jpg',
			'mimeType' => 'image/jpeg',
			'size' => 12345,
			'mtime' => 1700000000,
		], 6000, 4000);
		self::assertSame(7, $meta->fileId);
		self::assertSame('Canon', $meta->cameraMake);
		self::assertSame(200, $meta->iso);
		self::assertEqualsWithDelta(2.8, (float)$meta->fNumber, 0.001);
		self::assertEqualsWithDelta(0.004, (float)$meta->exposureTime, 0.0001);
		self::assertEqualsWithDelta(52.5167, (float)$meta->gpsLat, 0.01);
		self::assertEqualsWithDelta(13.4, (float)$meta->gpsLng, 0.01);
		self::assertSame(24.0, $meta->megapixels());
		self::assertTrue($meta->hasCameraMetadata());
	}

	public function testMissingMetadataStaysNull(): void {
		$extractor = new MetadataExtractor();
		$meta = $extractor->fromFlatExif([]);
		self::assertNull($meta->captureTime);
		self::assertNull($meta->cameraModel);
		self::assertFalse($meta->hasGps());
	}

	public function testAspectRatio(): void {
		$meta = new ImageMetadata(width: 3000, height: 2000);
		self::assertEqualsWithDelta(1.5, (float)$meta->aspectRatio(), 0.001);
		$empty = new ImageMetadata();
		self::assertNull($empty->aspectRatio());
	}
}
