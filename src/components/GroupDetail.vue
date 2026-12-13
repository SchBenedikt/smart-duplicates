<template>
	<div class="sd-detail">
		<header class="sd-detail-head">
			<NcButton
				:aria-label="t('smart_duplicates', 'Back to overview')"
				@click="$emit('close')">
				<template #icon>
					<ArrowLeft />
				</template>
				{{ t('smart_duplicates', 'Back to overview') }}
			</NcButton>

			<div class="sd-detail-titles">
				<h2 class="sd-detail-title">
					{{ title }}
				</h2>
				<p class="sd-detail-sub">
					{{ categoryLabel }}
					· {{ group.member_count }} {{ t('smart_duplicates', 'versions') }}
					· {{ t('smart_duplicates', 'Confidence') }} {{ percent(group.confidence) }}
					· {{ formatBytes(group.reclaimable_bytes) }} {{ t('smart_duplicates', 'Reclaimable') }}
				</p>
			</div>

			<div class="sd-detail-actions">
				<NcButton
					variant="error"
					:disabled="!canClean"
					@click="cleanupAll">
					<template #icon>
						<TrashCanOutline />
					</template>
					{{ t('smart_duplicates', 'Delete duplicates') }}
				</NcButton>
				<NcActions :forceMenu="true">
					<NcActionButton @click="dryRun">
						{{ t('smart_duplicates', 'Dry run') }}
					</NcActionButton>
					<NcActionButton @click="showMerge">
						{{ t('smart_duplicates', 'Merge metadata') }}
					</NcActionButton>
					<NcActionButton @click="$emit('keepAll')">
						{{ t('smart_duplicates', 'Keep all versions') }}
					</NcActionButton>
				</NcActions>
			</div>
		</header>

		<NcNoteCard type="info">
			{{ explanation }}
		</NcNoteCard>

		<NcNoteCard
			v-if="resultMessage"
			type="success">
			{{ resultMessage }}
		</NcNoteCard>

		<ul class="sd-versions">
			<li
				v-for="member in group.members"
				:key="member.image.id"
				class="sd-version"
				:class="{ 'sd-version-recommended': member.is_recommended }">
				<a
					:href="api.previewUrl(member.image.id)"
					target="_blank"
					rel="noopener"
					class="sd-version-media"
					:aria-label="member.image.name">
					<img
						v-if="!failed[member.image.id]"
						:src="api.previewUrl(member.image.id)"
						:alt="member.image.name"
						loading="lazy"
						decoding="async"
						class="sd-version-image"
						@error="failed[member.image.id] = true">
					<span
						v-else
						class="sd-version-image sd-version-missing">
						<ImageOffOutline :size="32" />
					</span>
				</a>

				<div class="sd-version-body">
					<p class="sd-version-name">
						{{ member.image.name }}
					</p>
					<p class="sd-version-meta">
						{{ formatBytes(member.image.size) }}
						· {{ member.image.width ?? '—' }} × {{ member.image.height ?? '—' }}
						· {{ t('smart_duplicates', 'Quality') }} {{ percent(member.image.quality ?? 0) }}
					</p>
					<p
						v-if="member.is_recommended"
						class="sd-version-badge">
						{{ t('smart_duplicates', 'Recommended original') }}
					</p>
					<p
						v-else
						class="sd-version-actions">
						<NcButton @click="setRecommended(member.image.id)">
							<template #icon>
								<StarOutline />
							</template>
							{{ t('smart_duplicates', 'Keep this one') }}
						</NcButton>
						<NcButton
							variant="error"
							@click="trashOne(member.image.id)">
							<template #icon>
								<TrashCanOutline />
							</template>
							{{ t('smart_duplicates', 'Move to trash') }}
						</NcButton>
					</p>
					<p
						v-if="member.score.reasons?.length"
						class="sd-version-reasons">
						{{ reasonText(member) }}
					</p>
				</div>
			</li>
		</ul>

		<details class="sd-more">
			<summary>{{ t('smart_duplicates', 'All details') }}</summary>
			<div
				v-for="member in group.members"
				:key="member.image.id"
				class="sd-more-row">
				<strong>{{ member.image.name }}</strong>
				<dl class="sd-meta">
					<div><dt>{{ t('smart_duplicates', 'Format') }}</dt><dd>{{ member.image.mime_type }}</dd></div>
					<div><dt>{{ t('smart_duplicates', 'Captured') }}</dt><dd>{{ formatDate(member.image.capture_time) }}</dd></div>
					<div><dt>{{ t('smart_duplicates', 'Camera') }}</dt><dd>{{ cameraLabel(member) }}</dd></div>
					<div><dt>{{ t('smart_duplicates', 'GPS') }}</dt><dd>{{ gpsLabel(member) }}</dd></div>
					<div><dt>{{ t('smart_duplicates', 'Originality') }}</dt><dd>{{ percent(member.originality_score) }}</dd></div>
					<div><dt>{{ t('smart_duplicates', 'Owner') }}</dt><dd>{{ member.image.owner_id }}</dd></div>
					<div>
						<dt>{{ t('smart_duplicates', 'Path') }}</dt>
						<dd class="sd-path">
							{{ member.image.path ?? '—' }}
						</dd>
					</div>
				</dl>
			</div>
		</details>

		<div
			v-if="mergePlan"
			class="sd-merge">
			<h4>{{ t('smart_duplicates', 'Metadata merge plan') }}</h4>
			<p v-if="Object.keys(mergePlan.additions).length === 0">
				{{ t('smart_duplicates', 'No additions needed.') }}
			</p>
			<ul v-else>
				<li
					v-for="(value, key) in mergePlan.additions"
					:key="key">
					<strong>{{ key }}</strong>: {{ String(value) }}
				</li>
			</ul>
			<p
				v-if="mergePlan.conflicts.length"
				class="sd-error">
				{{ t('smart_duplicates', 'Conflicts (never overwritten automatically):') }}
				{{ mergePlan.conflicts.map((c) => String(c.field ?? '')).join(', ') }}
			</p>
			<NcButton
				variant="primary"
				@click="applyMerge">
				{{ t('smart_duplicates', 'Apply additions') }}
			</NcButton>
		</div>
	</div>
</template>

<script setup lang="ts">
import type { DuplicateGroup, GroupMember } from '../lib/api.ts'

import { showConfirmation, showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import {
	NcActionButton,
	NcActions,
	NcButton,
	NcNoteCard,
} from '@nextcloud/vue'
import { computed, ref } from 'vue'
import ArrowLeft from 'vue-material-design-icons/ArrowLeft.vue'
import ImageOffOutline from 'vue-material-design-icons/ImageOffOutline.vue'
import StarOutline from 'vue-material-design-icons/StarOutline.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import { api, formatBytes, formatDate } from '../lib/api.ts'

const props = defineProps<{ group: DuplicateGroup }>()
const emit = defineEmits<{
	(e: 'refresh'): void
	(e: 'close'): void
	(e: 'keepAll'): void
}>()
// showConfirmation(message, title) is supported at runtime; TS types vary by version.
const confirmDialog = showConfirmation as unknown as (msg: string, title?: string) => Promise<boolean>

const failed = ref<Record<number, boolean>>({})
const resultMessage = ref('')
const mergePlan = ref<{ additions: Record<string, unknown>, conflicts: Record<string, unknown>[] } | null>(null)

const title = computed(() => props.group.members[0]?.image.name ?? t('smart_duplicates', 'Group'))

const categoryLabel = computed(() => {
	const map: Record<string, string> = {
		exact: t('smart_duplicates', 'Exact duplicate'),
		compressed_copy: t('smart_duplicates', 'Compressed copy'),
		metadata_variant: t('smart_duplicates', 'Metadata variant'),
		edited_version: t('smart_duplicates', 'Edited version'),
		independent: t('smart_duplicates', 'Independent photo'),
		uncertain: t('smart_duplicates', 'Uncertain match'),
	}
	return map[props.group.category] ?? props.group.category
})

const recommendedMember = computed(() => props.group.members.find((m) => m.is_recommended))
const canClean = computed(() => ['exact', 'compressed_copy', 'metadata_variant'].includes(props.group.category) && props.group.confidence >= 0.9)

const explanation = computed(() => {
	const rec = recommendedMember.value
	if (!rec) {
		return t('smart_duplicates', 'No recommendation yet. Open “Keep this one” on the version you trust.')
	}
	const reasons = (rec.score?.reasons ?? []).map((r: string) => reasonLabel(r)).filter(Boolean)
	const why = reasons.length ? reasons.join(', ') : t('smart_duplicates', 'best overall balance of quality and metadata')
	return `${t('smart_duplicates', 'Recommended')}: ${rec.image.name} — ${why}.`
})

/**
 * Format a fraction as a percentage.
 *
 * @param v Value between 0 and 1.
 */
function percent(v: number): string {
	return `${Math.round(v * 100)} %`
}

/**
 * Read the camera name from the stored metadata.
 *
 * @param member Group member.
 */
function cameraLabel(member: GroupMember): string {
	const meta = member.image.metadata as Record<string, unknown>
	const make = String(meta.camera_make ?? '')
	const model = String(meta.camera_model ?? '')
	return [make, model].filter(Boolean).join(' ') || '—'
}

/**
 * Read GPS coordinates from the stored metadata.
 *
 * @param member Group member.
 */
function gpsLabel(member: GroupMember): string {
	const meta = member.image.metadata as Record<string, unknown>
	const lat = meta.gps_lat as number | null | undefined
	const lng = meta.gps_lng as number | null | undefined
	if (lat === null || lat === undefined || lng === null || lng === undefined) {
		return '—'
	}
	return `${lat.toFixed(5)}, ${lng.toFixed(5)}`
}

/**
 * Translate a reason code into readable text.
 *
 * @param code Reason code.
 */
function reasonLabel(code: string): string {
	const map: Record<string, string> = {
		complete_camera_metadata: t('smart_duplicates', 'complete camera metadata'),
		partial_camera_metadata: t('smart_duplicates', 'partial camera metadata'),
		plausible_capture_time: t('smart_duplicates', 'plausible capture time'),
		plausible_capture_time_with_timezone: t('smart_duplicates', 'plausible capture time with timezone'),
		highest_resolution: t('smart_duplicates', 'highest resolution'),
		high_image_quality: t('smart_duplicates', 'high image quality'),
		low_image_quality: t('smart_duplicates', 'low image quality'),
		has_gps: t('smart_duplicates', 'GPS coordinates'),
		raw_file: t('smart_duplicates', 'RAW file'),
		has_image_unique_id: t('smart_duplicates', 'image unique ID'),
	}
	return map[code] ?? ''
}

/**
 * Join all reason labels of one member.
 *
 * @param member Group member.
 */
function reasonText(member: GroupMember): string {
	return (member.score?.reasons ?? []).map(reasonLabel).filter(Boolean).join(' · ')
}

/**
 * Mark one image as the recommended original.
 *
 * @param imageId Image ID.
 */
async function setRecommended(imageId: number) {
	await api.setRecommended(props.group.id, imageId)
	resultMessage.value = t('smart_duplicates', 'Recommendation updated.')
	emit('refresh')
}

/**
 * Move one image to the trash bin after confirmation.
 *
 * @param imageId Image ID.
 */
async function trashOne(imageId: number) {
	const ok = await confirmDialog(t('smart_duplicates', 'Move this file to the trash bin? You can restore it from the trash.'), t('smart_duplicates', 'Move to trash'))
	if (!ok) {
		return
	}
	const result = await api.cleanup(props.group.id, [imageId], true, false)
	resultMessage.value = result.trashed.length ? t('smart_duplicates', 'File moved to trash.') : t('smart_duplicates', 'File was protected and not deleted.')
	if (result.skipped.length) {
		showError(result.skipped.map((s) => s.reasons.join(', ')).join('; '))
	} else {
		showSuccess(resultMessage.value)
	}
	emit('refresh')
}

/**
 * Move every copy except the recommended original to the trash bin.
 */
async function cleanupAll() {
	const ok = await confirmDialog(
		t('smart_duplicates', 'Move all copies except the recommended original to the trash bin? Protected files (RAW, shared, last copy) are skipped.'),
		t('smart_duplicates', 'Trash copies'),
	)
	if (!ok) {
		return
	}
	const result = await api.cleanup(props.group.id, [], true, false)
	resultMessage.value = `${result.trashed.length} ${t('smart_duplicates', 'files trashed')}${result.skipped.length ? `, ${result.skipped.length} ${t('smart_duplicates', 'skipped')}` : ''}.`
	emit('refresh')
}

/**
 * Run a cleanup without deleting and show the result.
 */
async function dryRun() {
	const result = await api.cleanup(props.group.id, [], false, true)
	resultMessage.value = `${t('smart_duplicates', 'Dry run')}: ${result.trashed.length} ${t('smart_duplicates', 'files would be trashed')}, ${result.skipped.length} ${t('smart_duplicates', 'skipped')}.`
}

/**
 * Load the metadata merge plan for this group.
 */
async function showMerge() {
	const result = await api.mergePlan(props.group.id, false)
	mergePlan.value = result.plan as { additions: Record<string, unknown>, conflicts: Record<string, unknown>[] }
}

/**
 * Apply the shown metadata additions.
 */
async function applyMerge() {
	const result = await api.mergePlan(props.group.id, true)
	mergePlan.value = result.plan as { additions: Record<string, unknown>, conflicts: Record<string, unknown>[] }
	resultMessage.value = t('smart_duplicates', 'Metadata additions saved.')
	showSuccess(resultMessage.value)
	emit('refresh')
}
</script>

<style scoped lang="scss">
.sd-detail {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
	padding: calc(var(--default-grid-baseline) * 3);
}

.sd-detail-head {
	display: flex;
	gap: calc(var(--default-grid-baseline) * 2);
	align-items: flex-start;
	flex-wrap: wrap;
}

/* On small screens the navigation toggle sits above the back button. */
@media only screen and (width < 1024px) {
	.sd-detail-head {
		padding-inline-start: calc(var(--default-clickable-area) + var(--default-grid-baseline));
	}
}

.sd-detail-titles {
	flex: 1;
	min-width: 220px;
}

.sd-detail-title {
	margin: 0;
	font-size: 20px;
	font-weight: 600;
	overflow-wrap: anywhere;
}

.sd-detail-sub {
	margin: 2px 0 0;
	color: var(--color-text-maxcontrast);
}

.sd-detail-actions {
	display: flex;
	gap: var(--default-grid-baseline);
	align-items: center;
}

.sd-versions {
	list-style: none;
	margin: 0;
	padding: 0;
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
	gap: calc(var(--default-grid-baseline) * 2);
}

.sd-version {
	display: flex;
	flex-direction: column;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
	overflow: hidden;
}

.sd-version-recommended {
	border-color: var(--color-primary-element);
}

.sd-version-media {
	position: relative;
	display: block;
	flex: 0 0 auto;
	aspect-ratio: 4 / 3;
	overflow: hidden;
	background: var(--color-background-hover);
}

.sd-version-image {
	position: absolute;
	inset: 0;
	width: 100%;
	height: 100%;
	object-fit: contain;
	display: block;
}

.sd-version-missing {
	display: flex;
	align-items: center;
	justify-content: center;
	color: var(--color-text-maxcontrast);
}

.sd-version-body {
	display: flex;
	flex-direction: column;
	gap: 4px;
	padding: 10px 12px 12px;
}

.sd-version-name {
	margin: 0;
	font-weight: 600;
	overflow-wrap: anywhere;
}

.sd-version-meta,
.sd-version-reasons {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.sd-version-badge {
	margin: 0;
	font-size: 13px;
	font-weight: 600;
	color: var(--color-primary-element);
}

.sd-version-actions {
	display: flex;
	gap: var(--default-grid-baseline);
	flex-wrap: wrap;
	margin: 4px 0 0;
}

.sd-more summary {
	cursor: pointer;
	font-weight: 600;
}

.sd-more-row {
	margin-top: calc(var(--default-grid-baseline) * 2);
}

.sd-meta {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
	gap: calc(var(--default-grid-baseline) * 2) 24px;
	font-size: 13px;
	margin: calc(var(--default-grid-baseline) * 2) 0 0;
}

/* Core styles dt/dd as inline blocks with padding; overrule that here. */
.sd-meta dt {
	display: block;
	width: auto;
	padding: 0;
	white-space: normal;
	text-align: start;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
}

.sd-meta dd {
	display: block;
	padding: 0;
	margin: 0;
}

.sd-path {
	overflow-wrap: anywhere;
}

.sd-merge h4 {
	margin-top: 0;
}

.sd-error {
	color: var(--color-error);
}
</style>
