<?php

declare(strict_types=1);

namespace OCA\SmartDuplicates\Tests;

use OCA\SmartDuplicates\Service\CleanupPolicy;
use OCA\SmartDuplicates\Service\DetectionConfig;
use OCA\SmartDuplicates\Service\DuplicateClassifier;
use PHPUnit\Framework\TestCase;

final class CleanupPolicyTest extends TestCase {
	private CleanupPolicy $policy;
	private DetectionConfig $config;

	protected function setUp(): void {
		$this->policy = new CleanupPolicy();
		$this->config = new DetectionConfig();
	}

	private function ctx(array $overrides = []): array {
		return array_merge([
			'category' => DuplicateClassifier::COMPRESSED_COPY,
			'confidence' => 0.97,
			'is_recommended' => false,
			'is_last_copy' => false,
			'is_raw' => false,
			'is_live_photo_partner' => false,
			'is_protected' => false,
			'automation_level' => 1,
			'dry_run' => false,
			'user_confirmed' => true,
			're_verified' => true,
		], $overrides);
	}

	public function testHappyPathAllowed(): void {
		$result = $this->policy->evaluate($this->ctx(), $this->config);
		self::assertTrue($result['allowed']);
	}

	public function testRecommendedNeverDeleted(): void {
		$result = $this->policy->evaluate($this->ctx(['is_recommended' => true]), $this->config);
		self::assertFalse($result['allowed']);
		self::assertContains('is_recommended_original', $result['reasons']);
	}

	public function testLastCopyProtected(): void {
		$result = $this->policy->evaluate($this->ctx(['is_last_copy' => true]), $this->config);
		self::assertFalse($result['allowed']);
	}

	public function testRawProtected(): void {
		$result = $this->policy->evaluate($this->ctx(['is_raw' => true]), $this->config);
		self::assertFalse($result['allowed']);
		self::assertContains('raw_file_protected', $result['reasons']);
	}

	public function testUncertainCategoryNeverCleanable(): void {
		$result = $this->policy->evaluate($this->ctx(['category' => DuplicateClassifier::UNCERTAIN]), $this->config);
		self::assertFalse($result['allowed']);
	}

	public function testHashAloneNeverTriggersDeletion(): void {
		// Even with automation level 3, an uncertain/low-confidence pair
		// is blocked.
		$config = new DetectionConfig(automationLevel: 3, dryRun: false);
		$result = $this->policy->evaluate($this->ctx([
			'category' => DuplicateClassifier::UNCERTAIN,
			'confidence' => 0.4,
			'user_confirmed' => false,
			'automation_level' => 3,
		]), $config);
		self::assertFalse($result['allowed']);
	}

	public function testWithoutReverificationBlocked(): void {
		$result = $this->policy->evaluate($this->ctx(['re_verified' => false]), $this->config);
		self::assertFalse($result['allowed']);
		self::assertContains('not_reverified', $result['reasons']);
	}

	public function testWithoutConfirmationBlockedAtDefaultLevel(): void {
		$result = $this->policy->evaluate($this->ctx(['user_confirmed' => false]), $this->config);
		self::assertFalse($result['allowed']);
		self::assertContains('needs_user_confirmation', $result['reasons']);
	}

	public function testLivePhotoPartnerDetected(): void {
		self::assertTrue(CleanupPolicy::isLivePhotoPartner('IMG_1.mov', ['IMG_1.mov', 'IMG_1.jpg']));
		self::assertTrue(CleanupPolicy::isLivePhotoPartner('IMG_1.heic', ['IMG_1.mov', 'IMG_1.heic']));
		self::assertFalse(CleanupPolicy::isLivePhotoPartner('IMG_2.jpg', ['IMG_1.jpg']));
	}
}
