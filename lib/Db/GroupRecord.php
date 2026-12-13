<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Db;

use OCP\AppFramework\Db\Entity;

/**
 * One duplicate group (one original shot, several file versions).
 *
 * @method int getId()
 * @method void setId(int $id)
 * @method string getOwnerId()
 * @method void setOwnerId(string $ownerId)
 * @method string getCategory()
 * @method void setCategory(string $category)
 * @method float getConfidence()
 * @method void setConfidence(float $v)
 * @method ?int getRecommendedImageId()
 * @method void setRecommendedImageId(?int $v)
 * @method string getState()
 * @method void setState(string $v)
 * @method ?string getReasonJson()
 * @method void setReasonJson(?string $v)
 * @method int getCreatedAt()
 * @method void setCreatedAt(int $v)
 * @method int getUpdatedAt()
 * @method void setUpdatedAt(int $v)
 */
class GroupRecord extends Entity {
	public string $ownerId = '';
	public string $category = 'uncertain';
	public float $confidence = 0.0;
	public ?int $recommendedImageId = null;
	public string $state = 'open'; // open | ignored | keep_all | cleaned | false_positive
	public ?string $reasonJson = null;
	public int $createdAt = 0;
	public int $updatedAt = 0;
}
