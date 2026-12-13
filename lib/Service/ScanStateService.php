<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Service;

use OCA\SmartDuplicates\Db\SettingsMapper;

/**
 * Scan progress persisted in app config so a background job can be
 * paused, resumed and inspected by the dashboard / OCC commands.
 *
 * Keys: scan_status (idle|running|paused|done|error),
 *       scan_started_at, scan_finished_at, scan_processed,
 *       scan_total, scan_errors, scan_last_owner, scan_cursor_mtime,
 *       scan_cursor_file_id, scan_owner_queue
 */
final class ScanStateService {
	public function __construct(private readonly SettingsMapper $settings) {
	}

	public function status(): string {
		$v = $this->settings->getState('scan_status');
		return $v !== '' ? $v : 'idle';
	}

	public function start(): void {
		$this->settings->setState('scan_status', 'running');
		$this->settings->setState('scan_started_at', (string)time());
		$this->settings->setState('scan_finished_at', '');
		$this->settings->setState('scan_processed', '0');
		$this->settings->setState('scan_errors', '0');
		$this->settings->setState('scan_error_message', '');
		$this->settings->setState('scan_cursor_mtime', '');
		$this->settings->setState('scan_cursor_file_id', '');
		$this->settings->setState('scan_cursor_owner', '');
	}

	public function pause(): void {
		$this->settings->setState('scan_status', 'paused');
	}

	public function resume(): void {
		$this->settings->setState('scan_status', 'running');
	}

	public function finish(): void {
		$this->settings->setState('scan_status', 'done');
		$this->settings->setState('scan_finished_at', (string)time());
		$this->settings->setState('scan_error_message', '');
	}

	public function fail(string $message): void {
		$this->settings->setState('scan_status', 'error');
		$this->settings->setState('scan_error_message', $message);
	}

	public function isPaused(): bool {
		return $this->status() === 'paused';
	}

	public function isRunning(): bool {
		return $this->status() === 'running';
	}

	public function addProcessed(int $n): void {
		$current = (int)$this->settings->getState('scan_processed');
		$this->settings->setState('scan_processed', (string)($current + $n));
	}

	public function addError(): void {
		$current = (int)$this->settings->getState('scan_errors');
		$this->settings->setState('scan_errors', (string)($current + 1));
	}

	public function setTotal(int $n): void {
		$this->settings->setState('scan_total', (string)$n);
	}

	public function setCursor(?int $mtime, ?int $fileId): void {
		$this->settings->setState('scan_cursor_mtime', $mtime === null ? '' : (string)$mtime);
		$this->settings->setState('scan_cursor_file_id', $fileId === null ? '' : (string)$fileId);
	}

	/** @return array{0:?int,1:?int} */
	public function cursor(): array {
		$m = $this->settings->getState('scan_cursor_mtime');
		$f = $this->settings->getState('scan_cursor_file_id');
		if ($m === '' || $f === '') {
			return [null, null];
		}
		return [(int)$m, (int)$f];
	}

	public function setCursorOwner(string $ownerId): void {
		$this->settings->setState('scan_cursor_owner', $ownerId);
	}

	public function getStateOwner(): string {
		return $this->settings->getState('scan_cursor_owner');
	}

	/** @return array<string, mixed> */
	public function snapshot(): array {
		$processed = (int)$this->settings->getState('scan_processed');
		$total = (int)$this->settings->getState('scan_total');
		$started = (int)$this->settings->getState('scan_started_at');
		$finished = (int)$this->settings->getState('scan_finished_at');
		$elapsed = 0;
		if ($started > 0) {
			$elapsed = ($finished > 0 ? $finished : time()) - $started;
		}
		$rate = ($elapsed > 0 && $processed > 0) ? $processed / $elapsed : 0.0;
		$remaining = $total > $processed && $rate > 0 ? (int)(($total - $processed) / $rate) : 0;
		return [
			'status' => $this->status(),
			'started_at' => $started > 0 ? $started : null,
			'finished_at' => $finished > 0 ? $finished : null,
			'processed' => $processed,
			'total' => $total,
			'errors' => (int)$this->settings->getState('scan_errors'),
			'error_message' => $this->settings->getState('scan_error_message') ?: null,
			'rate_per_second' => round($rate, 2),
			'eta_seconds' => $remaining,
		];
	}
}
