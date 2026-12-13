<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Db;

use OCA\SmartDuplicates\Service\DetectionConfig;
use OCP\AppFramework\Db\QBMapper;
use OCP\IAppConfig;
use OCP\IDBConnection;

class SettingsMapper extends QBMapper {
	public const APP_ID = 'smart_duplicates';

	public function __construct(
		IDBConnection $db,
		private readonly IAppConfig $appConfig,
	) {
		parent::__construct($db, 'smartdup_user_settings', UserSettingsRecord::class);
	}

	public function getAdminConfig(): DetectionConfig {
		$raw = $this->appConfig->getValueString(self::APP_ID, 'admin_config', '');
		if ($raw === '') {
			return new DetectionConfig();
		}
		$data = json_decode($raw, true);
		return DetectionConfig::fromArray(is_array($data) ? $data : []);
	}

	/** @param array<string, mixed> $data */
	public function saveAdminConfig(array $data): DetectionConfig {
		$config = DetectionConfig::fromArray($data);
		$this->appConfig->setValueString(self::APP_ID, 'admin_config', json_encode($config->toArray()));
		return $config;
	}

	public function getState(string $key): string {
		return $this->appConfig->getValueString(self::APP_ID, $key, '');
	}

	public function setState(string $key, string $value): void {
		$this->appConfig->setValueString(self::APP_ID, $key, $value);
	}

	/** @return array<string, mixed> */
	public function getUserSettings(string $userId): array {
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from($this->getTableName())
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
			$record = $this->findEntity($qb);
			$data = json_decode($record->settingsJson, true);
			return is_array($data) ? $data : [];
		} catch (\Exception) {
			return [];
		}
	}

	/** @param array<string, mixed> $data */
	public function saveUserSettings(string $userId, array $data): void {
		$existing = null;
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('*')->from($this->getTableName())
				->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));
			$existing = $this->findEntity($qb);
		} catch (\Exception) {
			$existing = null;
		}
		$json = json_encode($data);
		if ($existing === null) {
			$record = new UserSettingsRecord();
			$record->setUserId($userId);
			$record->setSettingsJson($json);
			$this->insert($record);
		} else {
			$existing->setSettingsJson($json);
			$this->update($existing);
		}
	}
}
