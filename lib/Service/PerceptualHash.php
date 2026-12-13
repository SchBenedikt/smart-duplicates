<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Service;

/**
 * Perceptual image hashes: pHash, dHash, aHash and a color hash.
 *
 * All hashes are stored as compact binary strings (8 bytes for 64 bit,
 * 32 bytes for 256 bit) so a million-image index stays small.
 *
 * - pHash (64 bit): DCT-based. Robust against compression, resizing and
 *   format conversion. This is the primary hash, also used in a 256 bit
 *   variant for verification of close candidates.
 * - dHash (64 bit): gradient based, no DCT needed, very fast.
 * - aHash (64 bit): simple average comparison, cheap and fast.
 * - Color hash: dominant hue per 4x4 grid cell, used only as a weak
 *   supporting signal (never alone).
 *
 * A hash alone is never proof of a duplicate. The classifier must always
 * combine several signals (see GroupClassifier).
 */
final class PerceptualHash {
	/** DCT-II basis values for the 32x32 -> 8x8 pHash. */
	private static array $dctCos = [];

	private static function cosTable(int $n): array {
		if (!isset(self::$dctCos[$n])) {
			if ($n === 32) {
				// Precompute cos((2x+1) * u * PI / 64) for u,x in 0..31
				$table = [];
				for ($u = 0; $u < 32; $u++) {
					$row = [];
					for ($x = 0; $x < 32; $x++) {
						$row[] = cos((2 * $x + 1) * $u * M_PI / 64.0);
					}
					$table[] = $row;
				}
				self::$dctCos[32] = $table;
			} elseif ($n === 64) {
				$table = [];
				for ($u = 0; $u < 64; $u++) {
					$row = [];
					for ($x = 0; $x < 64; $x++) {
						$row[] = cos((2 * $x + 1) * $u * M_PI / 128.0);
					}
					$table[] = $row;
				}
				self::$dctCos[64] = $table;
			}
		}
		return self::$dctCos[$n];
	}

	/**
	 * 64 bit pHash: 32x32 DCT, take 8x8 low frequencies, bit = coeff > median
	 * (DC term excluded from the median, bit 0 always 0 for DC as in the
	 * classic Zauner implementation).
	 *
	 * @return string 8 raw bytes
	 */
	public static function pHash64(ImageData $img): string {
		$g = $img->resizedGray(32, 32);
		$coeffs = self::dct2d($g, 32, 8);
		return self::coeffsToBits($coeffs, 8);
	}

	/**
	 * 256 bit pHash: 64x64 DCT, 16x16 low frequencies.
	 * More discriminating, used to re-check close pHash-64 candidates.
	 *
	 * @return string 32 raw bytes
	 */
	public static function pHash256(ImageData $img): string {
		$g = $img->resizedGray(64, 64);
		$coeffs = self::dct2d($g, 64, 16);
		return self::coeffsToBits($coeffs, 16);
	}

	/**
	 * @param list<list<float>> $g
	 * @return list<list<float>> $size x $size low frequency coefficients
	 */
	private static function dct2d(array $g, int $n, int $size): array {
		$cos = self::cosTable($n);
		$alpha = [];
		for ($u = 0; $u < $size; $u++) {
			$alpha[$u] = $u === 0 ? sqrt(1.0 / $n) : sqrt(2.0 / $n);
		}
		// Row transform then column transform (separable DCT-II).
		$tmp = [];
		for ($y = 0; $y < $n; $y++) {
			$row = [];
			for ($u = 0; $u < $size; $u++) {
				$sum = 0.0;
				for ($x = 0; $x < $n; $x++) {
					$sum += $g[$y][$x] * $cos[$u][$x];
				}
				$row[] = $alpha[$u] * $sum;
			}
			$tmp[] = $row;
		}
		$out = [];
		for ($v = 0; $v < $size; $v++) {
			$row = [];
			for ($u = 0; $u < $size; $u++) {
				$sum = 0.0;
				for ($y = 0; $y < $n; $y++) {
					$sum += $tmp[$y][$u] * $cos[$v][$y];
				}
				$row[] = $alpha[$v] * $alpha[$u] * $sum;
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * @param list<list<float>> $coeffs
	 */
	private static function coeffsToBits(array $coeffs, int $size): string {
		$flat = [];
		foreach ($coeffs as $row) {
			foreach ($row as $v) {
				$flat[] = $v;
			}
		}
		// Median over all coefficients except DC (index 0).
		$withoutDc = array_slice($flat, 1);
		$sorted = $withoutDc;
		sort($sorted);
		$count = count($sorted);
		$median = $count === 0 ? 0.0 : ($count % 2 === 1
			? $sorted[intdiv($count, 2)]
			: 0.5 * ($sorted[intdiv($count, 2) - 1] + $sorted[intdiv($count, 2)]));

		$bytes = '';
		$byte = 0;
		$bitPos = 0;
		foreach ($flat as $i => $v) {
			$bit = ($i === 0) ? 0 : ($v > $median ? 1 : 0);
			$byte = ($byte << 1) | $bit;
			$bitPos++;
			if ($bitPos === 8) {
				$bytes .= chr($byte);
				$byte = 0;
				$bitPos = 0;
			}
		}
		return $bytes;
	}

	/**
	 * dHash 64 bit: resize to 9x8, bit set when a pixel is brighter than
	 * its right neighbour.
	 *
	 * @return string 8 raw bytes
	 */
	public static function dHash64(ImageData $img): string {
		$g = $img->resizedGray(9, 8);
		$bytes = '';
		$byte = 0;
		$bitPos = 0;
		for ($y = 0; $y < 8; $y++) {
			for ($x = 0; $x < 8; $x++) {
				$bit = $g[$y][$x] > $g[$y][$x + 1] ? 1 : 0;
				$byte = ($byte << 1) | $bit;
				$bitPos++;
				if ($bitPos === 8) {
					$bytes .= chr($byte);
					$byte = 0;
					$bitPos = 0;
				}
			}
		}
		return $bytes;
	}

	/**
	 * aHash 64 bit: resize to 8x8, bit set when pixel is above the mean.
	 *
	 * @return string 8 raw bytes
	 */
	public static function aHash64(ImageData $img): string {
		$g = $img->resizedGray(8, 8);
		$sum = 0.0;
		foreach ($g as $row) {
			$sum += array_sum($row);
		}
		$mean = $sum / 64.0;
		$bytes = '';
		$byte = 0;
		$bitPos = 0;
		foreach ($g as $row) {
			foreach ($row as $v) {
				$byte = ($byte << 1) | ($v > $mean ? 1 : 0);
				$bitPos++;
				if ($bitPos === 8) {
					$bytes .= chr($byte);
					$byte = 0;
					$bitPos = 0;
				}
			}
		}
		return $bytes;
	}

	/**
	 * Coarse color hash: average hue bucket (0..11) per cell of a 4x4 grid,
	 * packed as 16 nibbles = 8 bytes. Supporting signal only.
	 *
	 * @return string 8 raw bytes
	 */
	public static function colorHash(ImageData $img): string {
		$rgb = $img->resizedRgb(16, 16);
		$bytes = '';
		$nibble = 0;
		$pos = 0;
		for ($gy = 0; $gy < 4; $gy++) {
			for ($gx = 0; $gx < 4; $gx++) {
				$sr = 0.0; $sg = 0.0; $sb = 0.0; $n = 0;
				for ($y = $gy * 4; $y < $gy * 4 + 4; $y++) {
					for ($x = $gx * 4; $x < $gx * 4 + 4; $x++) {
						[$r, $g, $b] = $rgb[$y][$x];
						$sr += $r; $sg += $g; $sb += $b; $n++;
					}
				}
				$bucket = self::hueBucket($sr / $n, $sg / $n, $sb / $n);
				if ($pos === 0) {
					$nibble = $bucket << 4;
					$pos = 1;
				} else {
					$bytes .= chr($nibble | $bucket);
					$pos = 0;
				}
			}
		}
		return $bytes;
	}

	private static function hueBucket(float $r, float $g, float $b): int {
		$max = max($r, $g, $b);
		$min = min($r, $g, $b);
		$delta = $max - $min;
		if ($delta < 0.02) {
			// Near gray: bucket 12 = achromatic.
			return 12;
		}
		if ($max === $r) {
			$h = fmod(($g - $b) / $delta, 6.0);
		} elseif ($max === $g) {
			$h = ($b - $r) / $delta + 2.0;
		} else {
			$h = ($r - $g) / $delta + 4.0;
		}
		if ($h < 0) {
			$h += 6.0;
		}
		return (int)floor($h * 2.0) % 12;
	}

	/**
	 * Hamming distance between two equal-length binary hashes.
	 * Returns PHP_INT_MAX for different lengths (never matches).
	 */
	public static function hamming(string $a, string $b): int {
		if ($a === $b) {
			return 0;
		}
		if (strlen($a) !== strlen($b)) {
			return PHP_INT_MAX;
		}
		$distance = 0;
		$len = strlen($a);
		for ($i = 0; $i < $len; $i++) {
			$byte = ord($a[$i]) ^ ord($b[$i]);
			// population count of one byte
			$byte -= (($byte >> 1) & 0x55);
			$byte = ($byte & 0x33) + (($byte >> 2) & 0x33);
			$distance += ($byte + ($byte >> 4)) & 0x0F;
		}
		return $distance;
	}

	/**
	 * Normalized similarity 0..1 (1 = identical hash bits).
	 */
	public static function similarity(string $a, string $b): float {
		if ($a === '' || strlen($a) !== strlen($b)) {
			return 0.0;
		}
		$bits = strlen($a) * 8;
		return 1.0 - (self::hamming($a, $b) / $bits);
	}

	/**
	 * All hashes for one image in a single pass.
	 *
	 * @return array{phash64:string, phash256:string, dhash64:string, ahash64:string, color_hash:string}
	 */
	public static function all(ImageData $img): array {
		return [
			'phash64' => self::pHash64($img),
			'phash256' => self::pHash256($img),
			'dhash64' => self::dHash64($img),
			'ahash64' => self::aHash64($img),
			'color_hash' => self::colorHash($img),
		];
	}
}
