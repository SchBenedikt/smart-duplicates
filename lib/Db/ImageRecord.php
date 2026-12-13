<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Smart Duplicates contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SmartDuplicates\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Index row for one analysed image file.
 *
 * phash/dhash/ahash/color hashes are stored as binary (8 bytes each,
 * 32 bytes for pHash-256) in "binary" columns. pHash is additionally
 * split into 4 x 16-bit buckets for Multi-Index Hashing lookups in SQL.
 *
 * @method int getId()
 * @method void setId(int $id)
 * @method int getFileId()
 * @method void setFileId(int $fileId)
 * @method string getOwnerId()
 * @method void setOwnerId(string $ownerId)
 * @method string getPath()
 * @method void setPath(string $path)
 * @method string getName()
 * @method void setName(string $name)
 * @method string getMimeType()
 * @method void setMimeType(string $mimeType)
 * @method int getSize()
 * @method void setSize(int $size)
 * @method int getMtime()
 * @method void setMtime(int $mtime)
 * @method ?string getSha256()
 * @method void setSha256(?string $sha256)
 * @method ?string getPhash64()
 * @method void setPhash64(?string $phash64)
 * @method ?string getPhash256()
 * @method void setPhash256(?string $phash256)
 * @method ?string getDhash64()
 * @method void setDhash64(?string $dhash64)
 * @method ?string getAhash64()
 * @method void setAhash64(?string $ahash64)
 * @method ?string getColorHash()
 * @method void setColorHash(?string $colorHash)
 * @method ?int getPhashPart0()
 * @method void setPhashPart0(?int $v)
 * @method ?int getPhashPart1()
 * @method void setPhashPart1(?int $v)
 * @method ?int getPhashPart2()
 * @method void setPhashPart2(?int $v)
 * @method ?int getPhashPart3()
 * @method void setPhashPart3(?int $v)
 * @method ?int getWidth()
 * @method void setWidth(?int $v)
 * @method ?int getHeight()
 * @method void setHeight(?int $v)
 * @method ?int getCaptureTime()
 * @method void setCaptureTime(?int $v)
 * @method ?string getMetadataJson()
 * @method void setMetadataJson(?string $v)
 * @method ?float getQuality()
 * @method void setQuality(?float $v)
 * @method int getIndexedAt()
 * @method void setIndexedAt(int $v)
 * @method string getStatus()
 * @method void setStatus(string $v)
 */
class ImageRecord extends Entity {
	public int $fileId = 0;
	public string $ownerId = '';
	public string $path = '';
	public string $name = '';
	public string $mimeType = '';
	public int $size = 0;
	public int $mtime = 0;
	public ?string $sha256 = null;
	public ?string $phash64 = null;
	public ?string $phash256 = null;
	public ?string $dhash64 = null;
	public ?string $ahash64 = null;
	public ?string $colorHash = null;
	public ?int $phashPart0 = null;
	public ?int $phashPart1 = null;
	public ?int $phashPart2 = null;
	public ?int $phashPart3 = null;
	public ?int $width = null;
	public ?int $height = null;
	public ?int $captureTime = null;
	public ?string $metadataJson = null;
	public ?float $quality = null;
	public int $indexedAt = 0;
	public string $status = 'indexed';

	/** @return array<string, mixed> */
	public function toApiArray(bool $withPath = true): array {
		return [
			'id' => $this->id,
			'file_id' => $this->fileId,
			'owner_id' => $this->ownerId,
			'path' => $withPath ? $this->path : null,
			'name' => $this->name,
			'mime_type' => $this->mimeType,
			'size' => $this->size,
			'mtime' => $this->mtime,
			'sha256' => $this->sha256,
			'width' => $this->width,
			'height' => $this->height,
			'capture_time' => $this->captureTime,
			'quality' => $this->quality,
			'metadata' => $this->metadataJson !== null ? (json_decode($this->metadataJson, true) ?: []) : [],
			'status' => $this->status,
		];
	}
}
