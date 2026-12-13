<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Service;

/**
 * Extracts EXIF data and normalizes timestamps.
 *
 * Uses PHP's built-in exif extension when available. XMP is searched in
 * the raw file header for XMP packet markers; IPTC is read when the
 * iptcparse() function exists. Missing data stays null — missing is
 * never treated the same as conflicting data.
 */
final class MetadataExtractor {
	/**
	 * @param array<string, mixed> $base Base fields (fileId, ownerId, path, name, mimeType, size, mtime)
	 */
	public function extractFromFile(string $path, array $base = []): ImageMetadata {
		$exif = [];
		if (extension_loaded('exif') && is_readable($path)) {
			// @ suppresses warnings for unsupported formats (PNG/WebP RAW...).
			$read = @exif_read_data($path, null, true);
			if (is_array($read)) {
				$exif = $read;
			}
		}
		$flat = self::flatten($exif);
		[$w, $h] = self::dimensions($path, $flat);

		$rawBytes = '';
		if (is_readable($path)) {
			$handle = @fopen($path, 'rb');
			if ($handle !== false) {
				$rawBytes = (string)fread($handle, 512 * 1024);
				fclose($handle);
			}
		}

		return $this->build($flat, $base, $w, $h, $rawBytes, $path);
	}

	/**
	 * Build metadata from already parsed EXIF arrays (used by tests and
	 * by the scanner when EXIF was read from a preview).
	 *
	 * @param array<string, mixed> $flat Flat EXIF map, keys like "EXIF.DateTimeOriginal"
	 * @param array<string, mixed> $base
	 */
	public function fromFlatExif(array $flat, array $base = [], int $width = 0, int $height = 0, string $rawBytes = ''): ImageMetadata {
		return $this->build($flat, $base, $width, $height, $rawBytes, '');
	}

	private function build(array $flat, array $base, int $width, int $height, string $rawBytes, string $path): ImageMetadata {
		$get = static fn(string $k): mixed => $flat[$k] ?? null;
		$str = static fn(mixed $v): ?string => is_string($v) && trim($v) !== '' ? trim($v) : null;

		// Capture time: DateTimeOriginal wins, then CreateDate.
		$captureRaw = self::text($get('EXIF.DateTimeOriginal'));
		$createRaw = self::text($get('EXIF.CreateDate'));
		$offsetRaw = self::text($get('EXIF.OffsetTimeOriginal')) ?? self::text($get('EXIF.OffsetTimeDigitized'));
		$subSec = self::text($get('EXIF.SubSecTimeOriginal')) ?? self::text($get('EXIF.SubSecTime'));
		$hasTz = $offsetRaw !== null && preg_match('/^[+-]\d{2}:\d{2}$/', $offsetRaw) === 1;

		[$captureTime, $precision] = self::parseExifTime(
			$captureRaw ?? $createRaw,
			$hasTz ? $offsetRaw : null,
			$subSec,
		);
		[$digitized] = self::parseExifTime($createRaw, $hasTz ? $offsetRaw : null, null);
		[$modify] = self::parseExifTime(self::text($get('EXIF.DateTime')) ?? self::text($get('EXIF.ModifyDate')), null, null);
		if (($flat['XMP.CreateDate'] ?? null) !== null) {
			[$xmpCreate] = self::parseExifTime(self::text($flat['XMP.CreateDate']), null, null);
			$captureTime ??= $xmpCreate;
		}

		[$lat, $lng] = self::gps(
			$get('GPS.GPSLatitude'),
			$get('GPS.GPSLatitudeRef'),
			$get('GPS.GPSLongitude'),
			$get('GPS.GPSLongitudeRef'),
		);

		$keywords = self::keywords($flat, $rawBytes);
		$description = $str($get('IFD0.ImageDescription'))
			?? $str($get('IFD0.XPComment'))
			?? self::xmpField($rawBytes, 'dc:description');
		$title = $str($get('IFD0.XPTitle')) ?? self::xmpField($rawBytes, 'dc:title');

		$iptc = self::iptcFields($path);

		return new ImageMetadata(
			fileId: isset($base['fileId']) ? (int)$base['fileId'] : null,
			ownerId: (string)($base['ownerId'] ?? ''),
			path: (string)($base['path'] ?? $path),
			name: (string)($base['name'] ?? basename($path)),
			mimeType: (string)($base['mimeType'] ?? ''),
			size: (int)($base['size'] ?? 0),
			mtime: isset($base['mtime']) ? (int)$base['mtime'] : null,
			width: $width > 0 ? $width : null,
			height: $height > 0 ? $height : null,
			sha256: isset($base['sha256']) ? (string)$base['sha256'] : null,
			captureTime: $captureTime,
			captureTimeHasTimezone: $hasTz,
			captureTimePrecision: $precision,
			digitizedTime: $digitized,
			modifyTime: $modify,
			imageUniqueId: $str($get('EXIF.ImageUniqueID')),
			cameraMake: $str($get('IFD0.Make')) ?? $str($get('EXIF.Make')),
			cameraModel: $str($get('IFD0.Model')) ?? $str($get('EXIF.Model')),
			lensModel: $str($get('EXIF.LensModel')) ?? $str($get('EXIF.LensSpecification')),
			software: $str($get('IFD0.Software')) ?? $str($get('EXIF.Software')),
			exposureTime: self::fraction($get('EXIF.ExposureTime')),
			iso: self::intOrNull($get('EXIF.ISOSpeedRatings')) ?? self::intOrNull($get('EXIF.PhotographicSensitivity')),
			fNumber: self::fraction($get('EXIF.FNumber')),
			focalLength: self::fraction($get('EXIF.FocalLength')),
			gpsLat: $lat,
			gpsLng: $lng,
			orientation: self::intOrNull($get('IFD0.Orientation')),
			iccProfileName: $str($get('IFD0.InterColorProfile')) ?? null,
			description: $description ?? ($iptc['caption'] ?? null),
			title: $title ?? ($iptc['title'] ?? null),
			keywords: $keywords !== [] ? $keywords : $iptc['keywords'],
			raw: [
				'exif' => $flat,
				'has_xmp' => str_contains($rawBytes, '<x:xmpmeta') || str_contains($rawBytes, 'xmpmeta'),
				'software_hint' => $str($get('IFD0.Software')),
				'iptc' => $iptc,
			],
		);
	}

	/** @return array{0:int,1:int} */
	private static function dimensions(string $path, array $flat): array {
		$w = self::intOrNull($flat['EXIF.PixelXDimension'] ?? $flat['IFD0.ImageWidth'] ?? null) ?? 0;
		$h = self::intOrNull($flat['EXIF.PixelYDimension'] ?? $flat['IFD0.ImageLength'] ?? null) ?? 0;
		if (($w === 0 || $h === 0) && $path !== '' && is_readable($path)) {
			$info = @getimagesize($path);
			if ($info !== false) {
				$w = $w > 0 ? $w : (int)$info[0];
				$h = $h > 0 ? $h : (int)$info[1];
			}
		}
		return [$w, $h];
	}

	/**
	 * Parse an EXIF date string "YYYY:MM:DD HH:MM:SS" (also ISO from XMP).
	 *
	 * @return array{0:?int,1:?int} [unix timestamp, precision 0=second..3=day]
	 */
	public static function parseExifTime(?string $value, ?string $offset = null, ?string $subSec = null): array {
		if ($value === null || trim($value) === '') {
			return [null, null];
		}
		$value = trim($value);
		if (str_contains($value, 'T')) {
			// XMP ISO 8601.
			$ts = strtotime($value);
			if ($ts === false) {
				return [null, null];
			}
			$fmt = preg_match('/T\d{2}:\d{2}:\d{2}/', $value) === 1 ? 0 : 2;
			return [$ts, $fmt];
		}
		$normalized = str_replace(':', '-', substr($value, 0, 10)) . substr($value, 10);
		$precision = 0;
		if (preg_match('/^\d{4}-\d{2}-\d{2} 00:00:00$/', $normalized) === 1) {
			$precision = 3;
		} elseif (preg_match('/:\d{2}:00$/', $normalized) === 1 && substr($normalized, -5) === ':00:00') {
			$precision = 1;
		}
		try {
			if ($offset !== null && preg_match('/^([+-])(\d{2}):(\d{2})$/', $offset, $m) === 1) {
				$sign = $m[1] === '-' ? -1 : 1;
				$offsetSeconds = $sign * ((int)$m[2] * 3600 + (int)$m[3] * 60);
				$dt = new \DateTimeImmutable($normalized, new \DateTimeZone('UTC'));
				$ts = $dt->getTimestamp() - $offsetSeconds;
			} else {
				$dt = new \DateTimeImmutable($normalized);
				$ts = $dt->getTimestamp();
			}
		} catch (\Throwable) {
			$fallback = strtotime($normalized);
			return [$fallback === false ? null : $fallback, $precision];
		}
		if ($subSec !== null && $subSec !== '' && ctype_digit($subSec)) {
			// Sub-second precision does not change the second timestamp
			// used for grouping, but it is recorded via precision 0.
			$precision = 0;
		}
		if ($ts <= 0) {
			return [null, null];
		}
		return [$ts, $precision];
	}

	/** @return array{0:?float,1:?float} */
	private static function gps(mixed $lat, mixed $latRef, mixed $lng, mixed $lngRef): array {
		$convert = static function (mixed $v): ?float {
			if (is_string($v) && str_contains($v, '/')) {
				$parts = array_map('floatval', explode('/', $v));
				return count($parts) === 2 && $parts[1] !== 0.0 ? $parts[0] / $parts[1] : null;
			}
			return is_numeric($v) ? (float)$v : null;
		};
		// exif_read_data with sections returns latitude as array of
		// rationals "deg/1 min/1 sec/1" joined by spaces after conversion
		// in some PHP versions; handle the common space-separated form too.
		$parse = static function (mixed $v) use ($convert): ?float {
			if (is_array($v)) {
				$vals = array_map($convert, $v);
				if (count($vals) === 3 && !in_array(null, $vals, true)) {
					return $vals[0] + $vals[1] / 60.0 + $vals[2] / 3600.0;
				}
				return $vals[0] ?? null;
			}
			if (is_string($v) && str_contains($v, ' ')) {
				$vals = array_map($convert, preg_split('/\s+/', trim($v)) ?: []);
				if (count($vals) === 3 && !in_array(null, $vals, true)) {
					return $vals[0] + $vals[1] / 60.0 + $vals[2] / 3600.0;
				}
			}
			return $convert($v);
		};
		$la = $parse($lat);
		$lo = $parse($lng);
		if (is_string($latRef) && strtoupper($latRef) === 'S') {
			$la = $la === null ? null : -$la;
		}
		if (is_string($lngRef) && strtoupper($lngRef) === 'W') {
			$lo = $lo === null ? null : -$lo;
		}
		if ($la !== null && ($la < -90.0 || $la > 90.0)) {
			$la = null;
		}
		if ($lo !== null && ($lo < -180.0 || $lo > 180.0)) {
			$lo = null;
		}
		return [$la, $lo];
	}

	private static function fraction(mixed $v): ?float {
		if (is_numeric($v)) {
			return (float)$v;
		}
		if (is_string($v) && str_contains($v, '/')) {
			[$num, $den] = explode('/', $v, 2);
			$denF = (float)$den;
			return $denF !== 0.0 ? (float)$num / $denF : null;
		}
		return null;
	}

	private static function intOrNull(mixed $v): ?int {
		return is_numeric($v) ? (int)$v : null;
	}

	private static function text(mixed $v): ?string {
		if (is_string($v) && trim($v) !== '' && $v !== '0000:00:00 00:00:00') {
			return trim($v);
		}
		return null;
	}

	private static function xmpField(string $raw, string $tag): ?string {
		if ($raw === '') {
			return null;
		}
		// Simple, dependency-free extraction of rdf:Alt text for dc:title/dc:description.
		$pattern = '/' . preg_quote($tag, '/') . '[^>]*>.*?<rdf:li[^>]*>([^<]+)<\/rdf:li>/s';
		if (preg_match($pattern, $raw, $m) === 1) {
			return html_entity_decode(trim($m[1]), ENT_QUOTES);
		}
		$pattern2 = '/' . preg_quote($tag, '/') . '="([^"]+)"/';
		if (preg_match($pattern2, $raw, $m) === 1) {
			return html_entity_decode(trim($m[1]), ENT_QUOTES);
		}
		return null;
	}

	/** @return string[] */
	private static function keywords(array $flat, string $raw): array {
		$out = [];
		$xp = $flat['IFD0.XPKeywords'] ?? null;
		if (is_string($xp) && $xp !== '') {
			// XPKeywords is UTF-16LE in some files; strip NUL bytes is a
			// pragmatic fallback, precise decoding needs mbstring UTF-16.
			$clean = str_replace("\0", '', $xp);
			if ($clean !== '') {
				$out[] = $clean;
			}
		}
		if (preg_match_all('/<dc:subject>.*?<rdf:li[^>]*>([^<]+)<\/rdf:li>/s', $raw, $m) > 0) {
			foreach ($m[1] as $kw) {
				$out[] = html_entity_decode(trim($kw), ENT_QUOTES);
			}
		}
		return array_values(array_unique(array_filter($out)));
	}

	/** @return array{caption:?string,title:?string,keywords:string[]} */
	private static function iptcFields(string $path): array {
		$empty = ['caption' => null, 'title' => null, 'keywords' => []];
		if ($path === '' || !function_exists('iptcparse') || !is_readable($path)) {
			return $empty;
		}
		$data = @getimagesize($path, $iptc);
		if ($data === false || !isset($iptc) || !is_string($iptc) || $iptc === '') {
			return $empty;
		}
		$parsed = @iptcparse($iptc);
		if (!is_array($parsed)) {
			return $empty;
		}
		$first = static fn(string $k): ?string => isset($parsed[$k][0]) && $parsed[$k][0] !== ''
			? $parsed[$k][0] : null;
		return [
			'caption' => $first('2:120'),
			'title' => $first('2:105'),
			'keywords' => array_values(array_filter($parsed['2:025'] ?? [])),
		];
	}

	/**
	 * Flatten nested exif_read_data sections into "SECTION.Key" pairs.
	 *
	 * @param array<string, mixed> $exif
	 * @return array<string, mixed>
	 */
	public static function flatten(array $exif): array {
		$flat = [];
		foreach ($exif as $section => $values) {
			if (is_array($values)) {
				foreach ($values as $key => $value) {
					$flat[$section . '.' . $key] = $value;
				}
			} else {
				$flat[(string)$section] = $values;
			}
		}
		// exif_read_data may also return top-level strings (FileName etc.).
		foreach (['FileName', 'FileDateTime', 'MimeType'] as $k) {
			if (isset($exif[$k])) {
				$flat[$k] = $exif[$k];
			}
		}
		return $flat;
	}
}
