<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Initial schema for Smart Duplicates.
 *
 * Tables:
 *  smartdup_images             one row per indexed image (hash index)
 *  smartdup_groups             one row per duplicate group
 *  smartdup_group_members      membership + originality score
 *  smartdup_user_settings      per-user settings (JSON)
 *  smartdup_protected_folders  user defined protected folders
 *  smartdup_audit_log          append-only audit trail
 *
 * Portable types only (string/integer/boolean/bigint/text/json) so the
 * same migration runs on SQLite, MariaDB/MySQL and PostgreSQL.
 */
class Version1000Date20261212000000 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('smartdup_images')) {
			$table = $schema->createTable('smartdup_images');
			$table->addColumn('id', 'integer', ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('file_id', 'bigint', ['notnull' => true, 'length' => 20]);
			$table->addColumn('owner_id', 'string', ['notnull' => true, 'length' => 64]);
			$table->addColumn('path', 'string', ['notnull' => true, 'length' => 4000]);
			$table->addColumn('name', 'string', ['notnull' => true, 'length' => 1024]);
			$table->addColumn('mime_type', 'string', ['notnull' => true, 'length' => 128]);
			$table->addColumn('size', 'bigint', ['notnull' => true, 'length' => 20, 'default' => 0]);
			$table->addColumn('mtime', 'bigint', ['notnull' => true, 'length' => 20, 'default' => 0]);
			$table->addColumn('sha256', 'string', ['notnull' => false, 'length' => 64]);
			$table->addColumn('phash64', 'binary', ['notnull' => false, 'length' => 8]);
			$table->addColumn('phash256', 'binary', ['notnull' => false, 'length' => 32]);
			$table->addColumn('dhash64', 'binary', ['notnull' => false, 'length' => 8]);
			$table->addColumn('ahash64', 'binary', ['notnull' => false, 'length' => 8]);
			$table->addColumn('color_hash', 'binary', ['notnull' => false, 'length' => 8]);
			$table->addColumn('phash_part0', 'integer', ['notnull' => false]);
			$table->addColumn('phash_part1', 'integer', ['notnull' => false]);
			$table->addColumn('phash_part2', 'integer', ['notnull' => false]);
			$table->addColumn('phash_part3', 'integer', ['notnull' => false]);
			$table->addColumn('width', 'integer', ['notnull' => false]);
			$table->addColumn('height', 'integer', ['notnull' => false]);
			$table->addColumn('capture_time', 'bigint', ['notnull' => false, 'length' => 20]);
			$table->addColumn('metadata_json', 'text', ['notnull' => false]);
			$table->addColumn('quality', 'decimal', ['notnull' => false, 'precision' => 10, 'scale' => 6]);
			$table->addColumn('indexed_at', 'bigint', ['notnull' => true, 'length' => 20, 'default' => 0]);
			$table->addColumn('status', 'string', ['notnull' => true, 'length' => 32, 'default' => 'pending']);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['file_id'], 'smartdup_img_file_id');
			$table->addIndex(['owner_id', 'status', 'mtime'], 'smartdup_img_owner_status');
			$table->addIndex(['owner_id', 'sha256'], 'smartdup_img_owner_sha');
			$table->addIndex(['phash_part0'], 'smartdup_img_p0');
			$table->addIndex(['phash_part1'], 'smartdup_img_p1');
			$table->addIndex(['phash_part2'], 'smartdup_img_p2');
			$table->addIndex(['phash_part3'], 'smartdup_img_p3');
		}

		if (!$schema->hasTable('smartdup_groups')) {
			$table = $schema->createTable('smartdup_groups');
			$table->addColumn('id', 'integer', ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('owner_id', 'string', ['notnull' => true, 'length' => 64]);
			$table->addColumn('category', 'string', ['notnull' => true, 'length' => 32, 'default' => 'uncertain']);
			$table->addColumn('confidence', 'decimal', ['notnull' => true, 'precision' => 10, 'scale' => 6, 'default' => 0]);
			$table->addColumn('recommended_image_id', 'integer', ['notnull' => false]);
			$table->addColumn('state', 'string', ['notnull' => true, 'length' => 32, 'default' => 'open']);
			$table->addColumn('reason_json', 'text', ['notnull' => false]);
			$table->addColumn('created_at', 'bigint', ['notnull' => true, 'length' => 20, 'default' => 0]);
			$table->addColumn('updated_at', 'bigint', ['notnull' => true, 'length' => 20, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['owner_id', 'state', 'category'], 'smartdup_grp_owner_state');
			$table->addIndex(['owner_id', 'confidence'], 'smartdup_grp_owner_conf');
		}

		if (!$schema->hasTable('smartdup_group_members')) {
			$table = $schema->createTable('smartdup_group_members');
			$table->addColumn('id', 'integer', ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('group_id', 'integer', ['notnull' => true]);
			$table->addColumn('image_id', 'integer', ['notnull' => true]);
			$table->addColumn('originality_score', 'decimal', ['notnull' => true, 'precision' => 10, 'scale' => 6, 'default' => 0]);
			$table->addColumn('score_json', 'text', ['notnull' => false]);
			$table->addColumn('pair_confidence', 'decimal', ['notnull' => true, 'precision' => 10, 'scale' => 6, 'default' => 0]);
			$table->addColumn('is_recommended', 'boolean', ['notnull' => true, 'default' => false]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['group_id', 'image_id'], 'smartdup_gm_group_image');
			$table->addIndex(['image_id'], 'smartdup_gm_image');
		}

		if (!$schema->hasTable('smartdup_user_settings')) {
			$table = $schema->createTable('smartdup_user_settings');
			$table->addColumn('id', 'integer', ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('user_id', 'string', ['notnull' => true, 'length' => 64]);
			$table->addColumn('settings_json', 'text', ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['user_id'], 'smartdup_us_user');
		}

		if (!$schema->hasTable('smartdup_protected_folders')) {
			$table = $schema->createTable('smartdup_protected_folders');
			$table->addColumn('id', 'integer', ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('user_id', 'string', ['notnull' => true, 'length' => 64]);
			$table->addColumn('path', 'string', ['notnull' => true, 'length' => 4000]);
			$table->addColumn('created_at', 'bigint', ['notnull' => true, 'length' => 20, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['user_id'], 'smartdup_pf_user');
		}

		if (!$schema->hasTable('smartdup_audit_log')) {
			$table = $schema->createTable('smartdup_audit_log');
			$table->addColumn('id', 'integer', ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('user_id', 'string', ['notnull' => true, 'length' => 64]);
			$table->addColumn('action', 'string', ['notnull' => true, 'length' => 128]);
			$table->addColumn('subject', 'string', ['notnull' => false, 'length' => 1024]);
			$table->addColumn('details_json', 'text', ['notnull' => false]);
			$table->addColumn('created_at', 'bigint', ['notnull' => true, 'length' => 20, 'default' => 0]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['user_id', 'created_at'], 'smartdup_audit_user_time');
		}

		return $schema;
	}
}
