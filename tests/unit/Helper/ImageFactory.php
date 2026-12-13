<?php

declare(strict_types=1);

namespace OCA\SmartDuplicates\Tests\Helper;

use OCA\SmartDuplicates\Service\ImageData;

/** Builds synthetic test images without external fixture files. */
final class ImageFactory {
	/** Gradient + blocks pattern, deterministic. */
	public static function pattern(int $w = 64, int $h = 64, int $seed = 1): ImageData {
		$gray = [];
		$rgb = [];
		for ($y = 0; $y < $h; $y++) {
			$grow = [];
			$rrow = [];
			for ($x = 0; $x < $w; $x++) {
				// Smooth low-frequency scene (like a real photo) plus
				// seed-dependent structure, so compression/blur changes
				// the hash only slightly.
				$v = 0.5 + 0.3 * sin($x / 9.0 + $seed * 1.7) * cos($y / 11.0 - $seed)
					+ 0.08 * sin(($x + $seed * 13) / 3.0);
				if (($x % 32) < 16 && ($y % 32) < 16) {
					$v += 0.15;
				}
				$v = max(0.0, min(1.0, $v));
				$grow[] = $v;
				$rrow[] = [$v, $v * 0.8, 1.0 - $v * 0.5];
			}
			$gray[] = $grow;
			$rgb[] = $rrow;
		}
		return ImageData::fromGray($w, $h, $gray, $rgb, $w * 40, $h * 40);
	}

	/** Same pattern photographed again: tiny brightness noise. */
	public static function noisyCopy(ImageData $img, float $amount = 0.03): ImageData {
		$gray = [];
		foreach ($img->gray as $y => $row) {
			$out = [];
			foreach ($row as $x => $v) {
				$noise = (($x * 3 + $y * 5) % 7 - 3) / 3.0 * $amount;
				$out[] = max(0.0, min(1.0, $v + $noise));
			}
			$gray[] = $out;
		}
		return ImageData::fromGray($img->width, $img->height, $gray, null, $img->sourceWidth, $img->sourceHeight);
	}

	/** JPEG-ish blurred copy: 2x2 block averaging. */
	public static function blurred(ImageData $img): ImageData {
		$gray = [];
		$h = $img->height;
		$w = $img->width;
		for ($y = 0; $y < $h; $y += 2) {
			$row = [];
			for ($x = 0; $x < $w; $x += 2) {
				$sum = 0.0;
				$n = 0;
				for ($dy = 0; $dy < 2 && $y + $dy < $h; $dy++) {
					for ($dx = 0; $dx < 2 && $x + $dx < $w; $dx++) {
						$sum += $img->gray[$y + $dy][$x + $dx];
						$n++;
					}
				}
				$row[] = $sum / max(1, $n);
				$row[] = $sum / max(1, $n);
			}
			$gray[] = $row;
			$gray[] = $row;
		}
		return ImageData::fromGray($w, $h, $gray, null, $img->sourceWidth, $img->sourceHeight);
	}

	/** Uniform color image. */
	public static function solid(float $v = 0.5, int $w = 32, int $h = 32): ImageData {
		$gray = array_fill(0, $h, array_fill(0, $w, $v));
		return ImageData::fromGray($w, $h, $gray, null, $w * 10, $h * 10);
	}
}
