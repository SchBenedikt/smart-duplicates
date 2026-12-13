<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Membership of an image in a duplicate group, with its pairwise
 * verification result and originality score.
 *
 * @method int getId()
 * @method void setId(int $id)
 * @method int getGroupId()
 * @method void setGroupId(int $v)
 * @method int getImageId()
 * @method void setImageId(int $v)
 * @method float getOriginalityScore()
 * @method void setOriginalityScore(float $v)
 * @method ?string getScoreJson()
 * @method void setScoreJson(?string $v)
 * @method float getPairConfidence()
 * @method void setPairConfidence(float $v)
 * @method bool getIsRecommended()
 * @method void setIsRecommended(bool $v)
 */
class GroupMember extends Entity {
	public function __construct() {
		// Without a declared type the mapper binds the bool as text. False then
		// becomes an empty string and the database rejects the update.
		$this->addType('isRecommended', Types::BOOLEAN);
	}

	public int $groupId = 0;
	public int $imageId = 0;
	public float $originalityScore = 0.0;
	public ?string $scoreJson = null;
	public float $pairConfidence = 0.0;
	public bool $isRecommended = false;
}
