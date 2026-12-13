<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Service;

/**
 * SSIM (Structural Similarity Index) on small grayscale thumbnails.
 *
 * Verification runs only on candidates that already passed the cheap
 * perceptual-hash stage, so the extra CPU cost stays bounded.
 */
final class StructuralSimilarity {
	/**
	 * Global SSIM over two equally sized gray images.
	 *
	 * @param list<list<float>> $a
	 * @param list<list<float>> $b
	 */
	public static function ssim(array $a, array $b): float {
		$h = count($a);
		$w = $h > 0 ? count($a[0]) : 0;
		$bw = count($b) > 0 ? count($b[0]) : 0;
		if ($h === 0 || $w === 0 || count($b) !== $h || $bw !== $w) {
			return 0.0;
		}
		$n = $h * $w;
		$sumA = 0.0; $sumB = 0.0;
		for ($y = 0; $y < $h; $y++) {
			for ($x = 0; $x < $w; $x++) {
				$sumA += $a[$y][$x];
				$sumB += $b[$y][$x];
			}
		}
		$meanA = $sumA / $n;
		$meanB = $sumB / $n;
		$varA = 0.0; $varB = 0.0; $cov = 0.0;
		for ($y = 0; $y < $h; $y++) {
			for ($x = 0; $x < $w; $x++) {
				$da = $a[$y][$x] - $meanA;
				$db = $b[$y][$x] - $meanB;
				$varA += $da * $da;
				$varB += $db * $db;
				$cov += $da * $db;
			}
		}
		$varA /= $n; $varB /= $n; $cov /= $n;
		$c1 = 0.0001; // (0.01 * L)^2 with L=1
		$c2 = 0.0009; // (0.03 * L)^2
		$num = (2 * $meanA * $meanB + $c1) * (2 * $cov + $c2);
		$den = ($meanA * $meanA + $meanB * $meanB + $c1) * ($varA + $varB + $c2);
		if ($den === 0.0) {
			return 1.0;
		}
		$value = $num / $den;
		return max(-1.0, min(1.0, $value));
	}

	/**
	 * Mean squared error normalized to 0..1 (0 = identical).
	 *
	 * @param list<list<float>> $a
	 * @param list<list<float>> $b
	 */
	public static function normalizedMse(array $a, array $b): float {
		$h = count($a);
		$w = $h > 0 ? count($a[0]) : 0;
		$bw = count($b) > 0 ? count($b[0]) : 0;
		if ($h === 0 || $w === 0 || count($b) !== $h || $bw !== $w) {
			return 1.0;
		}
		$sum = 0.0;
		for ($y = 0; $y < $h; $y++) {
			for ($x = 0; $x < $w; $x++) {
				$d = $a[$y][$x] - $b[$y][$x];
				$sum += $d * $d;
			}
		}
		$mse = $sum / ($h * $w);
		// Map to 0..1 with a soft scale; identical images stay 0.
		return max(0.0, min(1.0, $mse * 4.0));
	}

	/** Compare two images at a common small size. */
	public static function compare(ImageData $a, ImageData $b, int $size = 64): float {
		return self::ssim($a->resizedGray($size, $size), $b->resizedGray($size, $size));
	}
}
