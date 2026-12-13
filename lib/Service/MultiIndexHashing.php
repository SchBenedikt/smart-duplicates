<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Service;

/**
 * Multi-Index Hashing (MIH) for fast Hamming-distance candidate lookup.
 *
 * Idea: split a 64-bit hash into k substrings. If two hashes differ in at
 * most r bits, at least one substring is identical when k > r. We index
 * each substring in a bucket table and only compare hashes that share a
 * bucket. This avoids the O(n²) all-pairs comparison on large libraries.
 *
 *_parts = 4 substrings of 16 bits each → finds all pairs with distance ≤ 3
 *exactly, and with several buckets also most pairs with distance ≤ 5 when
 * queried with the configured radius by also enumerating 1-bit variants
 *per substring (still far cheaper than a full scan).
 *
 * The class works on plain arrays so tests can simulate a million entries.
 */
final class MultiIndexHashing {
	public const PARTS = 4;
	public const PART_BITS = 16;

	/** Split a 64-bit hash (8 bytes) into PARTS integers. */
	public static function split(string $hash64): array {
		if (strlen($hash64) !== 8) {
			return [];
		}
		$parts = [];
		for ($i = 0; $i < self::PARTS; $i++) {
			$parts[] = (ord($hash64[$i * 2]) << 8) | ord($hash64[$i * 2 + 1]);
		}
		return $parts;
	}

	/**
	 * Build bucket tables: part index => substring value => list of ids.
	 *
	 * @param array<int|string, string> $hashes id => 64-bit hash
	 * @return array<int, array<int, list<int|string>>>
	 */
	public static function buildIndex(array $hashes): array {
		$index = [];
		for ($p = 0; $p < self::PARTS; $p++) {
			$index[$p] = [];
		}
		foreach ($hashes as $id => $hash) {
			$parts = self::split($hash);
			foreach ($parts as $p => $value) {
				$index[$p][$value][] = $id;
			}
		}
		return $index;
	}

	/**
	 * Find candidate ids that may be within $radius Hamming distance.
	 *
	 * Enumerates every substring within (radius) bit flips limited per
	 * part: for radius r and k parts, a pair within r must share at least
	 * one part exactly only if r < k. For larger radii we enumerate
	 * 1-bit variants per part (k * partBits lookups) which finds all pairs
	 * with distance <= 3 exactly and most pairs up to the configured
	 * pHash threshold; final Hamming check is done by the caller.
	 *
	 * @param array<int, array<int, list<int|string>>> $index
	 * @return list<int|string>
	 */
	public static function candidates(array $index, string $hash64, int $radius = 5): array {
		$parts = self::split($hash64);
		if ($parts === []) {
			return [];
		}
		$found = [];
		// Exact part matches.
		foreach ($parts as $p => $value) {
			foreach ($index[$p][$value] ?? [] as $id) {
				$found[$id] = true;
			}
		}
		// One-bit variants per part (radius >= 1).
		if ($radius >= 1) {
			for ($p = 0; $p < self::PARTS; $p++) {
				for ($b = 0; $b < self::PART_BITS; $b++) {
					$variant = $parts[$p] ^ (1 << $b);
					foreach ($index[$p][$variant] ?? [] as $id) {
						$found[$id] = true;
					}
				}
			}
		}
		return array_keys($found);
	}

	/**
	 * Convenience: all pairs within $radius from a hash map.
	 * Uses MIH buckets, then verifies with exact Hamming distance.
	 *
	 * @param array<int|string, string> $hashes
	 * @return list<array{0:int|string,1:int|string,2:int}>
	 */
	public static function pairsWithin(array $hashes, int $radius = 5): array {
		$index = self::buildIndex($hashes);
		$pairs = [];
		$seen = [];
		foreach ($hashes as $id => $hash) {
			foreach (self::candidates($index, $hash, $radius) as $other) {
				if ((string)$other === (string)$id) {
					continue;
				}
				$key = (string)min((string)$id, (string)$other) . ':' . (string)max((string)$id, (string)$other);
				if (isset($seen[$key])) {
					continue;
				}
				$seen[$key] = true;
				$d = PerceptualHash::hamming($hash, $hashes[$other]);
				if ($d <= $radius) {
					$pairs[] = [$id, $other, $d];
				}
			}
		}
		return $pairs;
	}
}
