<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Service;

/**
 * Decoded, down-scaled image used for hashing and verification.
 *
 * Images are always decoded at a small size (default 64x64 for hashing and
 * 128x128 for SSIM). Decoding a full 50-megapixel original just to compute
 * a hash would waste CPU and RAM, and a downsized copy carries the same
 * structural information for perceptual hashing.
 *
 * Decompression-bomb guard: images with more than $maxPixels pixels are
 * rejected before decoding when the size is known (GD needs the header
 * check via getimagesize()).
 */
final class ImageData {
	/** @param list<list<float>> $gray Gray values 0..1 as rows of pixels. */
	private function __construct(
		public readonly int $width,
		public readonly int $height,
		public readonly array $gray,
		/** @var list<list<array{0:float,1:float,2:float}>> RGB 0..1 rows */
		public readonly array $rgb,
		public readonly int $sourceWidth = 0,
		public readonly int $sourceHeight = 0,
	) {
	}

	public static function fromGray(int $width, int $height, array $gray, ?array $rgb = null, int $sourceWidth = 0, int $sourceHeight = 0): self {
		$rgb ??= array_map(
			fn(array $row): array => array_map(
				fn(float $v): array => [$v, $v, $v],
				$row,
			),
			$gray,
		);
		return new self($width, $height, $gray, $rgb, $sourceWidth, $sourceHeight);
	}

	/**
	 * Load an image file (path or data string) with GD / Imagick if available.
	 *
	 * Returns null for unsupported, corrupt or oversized images. Callers
	 * must treat null as "skip this file", never as an error rows must fix.
	 *
	 * @param string $data Raw image bytes, or a local file path if $isPath.
	 */
	public static function fromBytes(string $data, bool $isPath = false, int $maxPixels = 100_000_000, int $targetWidth = 64, int $targetHeight = 64): ?self {
		$source = $isPath ? $data : null;

		if ($source !== null) {
			[$w, $h] = self::sizeOfFile($source);
		} else {
			[$w, $h] = self::sizeOfBytes($data);
		}
		if ($w <= 0 || $h <= 0) {
			return null;
		}
		if ($w * $h > $maxPixels) {
			// Possible decompression bomb, or simply huge: refuse to decode.
			return null;
		}

		$img = null;
		if (extension_loaded('imagick')) {
			try {
				$im = new \Imagick();
				if ($source !== null) {
					$im->readImage($source);
				} else {
					$im->readImageBlob($data);
				}
				// Respect EXIF orientation so rotated copies hash alike.
				$im->autoOrient();
				$im->setImageFormat('png');
				$w2 = $im->getImageWidth();
				$h2 = $im->getImageHeight();
				[$w, $h] = [$w2, $h2];
				$im->thumbnailImage(max(1, $targetWidth), max(1, $targetHeight), true);
				$blob = $im->getImageBlob();
				$gd = $blob !== '' ? @imagecreatefromstring($blob) : false;
				$img = $gd !== false ? $gd : null;
				$im->clear();
			} catch (\Throwable) {
				$img = null;
			}
		}
		if ($img === null && extension_loaded('gd')) {
			$img = $source !== null
				? @imagecreatefromstring((string)file_get_contents($source))
				: @imagecreatefromstring($data);
			if ($img === false) {
				return null;
			}
			// GD has no auto-orient; EXIF orientation is handled by the
			// caller for JPEG previews (they are usually already oriented).
			$srcW = imagesx($img);
			$srcH = imagesy($img);
			[$w, $h] = [$srcW, $srcH];
			$thumb = imagecreatetruecolor(max(1, $targetWidth), max(1, $targetHeight));
			imagecopyresampled($thumb, $img, 0, 0, 0, 0, $targetWidth, $targetHeight, $srcW, $srcH);
			$img = $thumb;
		}
		if ($img === null) {
			return null;
		}

		$tw = imagesx($img);
		$th = imagesy($img);
		$gray = [];
		$rgb = [];
		for ($y = 0; $y < $th; $y++) {
			$grow = [];
			$rrow = [];
			for ($x = 0; $x < $tw; $x++) {
				$c = imagecolorat($img, $x, $y);
				$r = ($c >> 16) & 0xFF;
				$g = ($c >> 8) & 0xFF;
				$b = $c & 0xFF;
				$rrow[] = [$r / 255.0, $g / 255.0, $b / 255.0];
				$grow[] = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255.0;
			}
			$gray[] = $grow;
			$rgb[] = $rrow;
		}

		return new self($tw, $th, $gray, $rgb, $w, $h);
	}

	/** @return array{0:int,1:int} */
	private static function sizeOfFile(string $path): array {
		$info = @getimagesize($path);
		if ($info === false) {
			return [0, 0];
		}
		return [(int)$info[0], (int)$info[1]];
	}

	/** @return array{0:int,1:int} */
	private static function sizeOfBytes(string $data): array {
		$tmp = @tempnam(sys_get_temp_dir(), 'sdimg');
		if ($tmp === false) {
			return [0, 0];
		}
		try {
			file_put_contents($tmp, $data);
			return self::sizeOfFile($tmp);
		} finally {
			@unlink($tmp);
		}
	}

	/**
	 * Resize gray matrix to $w x $h with nearest-neighbour sampling.
	 * Deterministic and cheap; good enough for hashes and SSIM.
	 *
	 * @return list<list<float>>
	 */
	public function resizedGray(int $w, int $h): array {
		if ($this->width === $w && $this->height === $h) {
			return $this->gray;
		}
		$out = [];
		for ($y = 0; $y < $h; $y++) {
			$sy = min($this->height - 1, (int)floor($y * $this->height / $h));
			$row = [];
			for ($x = 0; $x < $w; $x++) {
				$sx = min($this->width - 1, (int)floor($x * $this->width / $w));
				$row[] = $this->gray[$sy][$sx];
			}
			$out[] = $row;
		}
		return $out;
	}

	/** @return list<list<array{0:float,1:float,2:float}>> */
	public function resizedRgb(int $w, int $h): array {
		if ($this->width === $w && $this->height === $h) {
			return $this->rgb;
		}
		$out = [];
		for ($y = 0; $y < $h; $y++) {
			$sy = min($this->height - 1, (int)floor($y * $this->height / $h));
			$row = [];
			for ($x = 0; $x < $w; $x++) {
				$sx = min($this->width - 1, (int)floor($x * $this->width / $w));
				$row[] = $this->rgb[$sy][$sx];
			}
			$out[] = $row;
		}
		return $out;
	}
}
