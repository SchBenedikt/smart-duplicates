<template>
	<article
		class="sd-tile"
		:class="{ 'sd-tile-open': group.state === 'open' }">
		<button
			type="button"
			class="sd-tile-button"
			:aria-label="openLabel"
			@click="$emit('open', group)">
			<span class="sd-tile-media">
				<img
					v-if="cover && !failed"
					:src="cover"
					alt=""
					loading="lazy"
					decoding="async"
					class="sd-tile-image"
					@error="failed = true">
				<span
					v-else
					class="sd-tile-image sd-tile-missing">
					<ImageOffOutline :size="32" />
				</span>
				<span class="sd-tile-badge">
					{{ group.member_count }}
				</span>
			</span>

			<span class="sd-tile-body">
				<span class="sd-tile-name">{{ title }}</span>
				<span class="sd-tile-meta">
					{{ categoryLabel }}
					· {{ formatBytes(group.reclaimable_bytes) }}
				</span>
			</span>
		</button>

		<div class="sd-tile-menu">
			<NcActions :forceMenu="true">
				<NcActionButton @click="$emit('open', group)">
					<template #icon>
						<EyeOutline />
					</template>
					{{ t('smart_duplicates', 'Compare') }}
				</NcActionButton>
				<NcActionButton
					v-if="group.state === 'open'"
					@click="$emit('trashGroup', group)">
					<template #icon>
						<TrashCanOutline />
					</template>
					{{ t('smart_duplicates', 'Delete duplicates') }}
				</NcActionButton>
				<NcActionButton @click="$emit('keepAll', group)">
					{{ t('smart_duplicates', 'Keep all versions') }}
				</NcActionButton>
				<NcActionButton @click="$emit('ignore', group)">
					{{ t('smart_duplicates', 'Ignore group') }}
				</NcActionButton>
				<NcActionButton @click="$emit('report', group)">
					{{ t('smart_duplicates', 'Report false match') }}
				</NcActionButton>
			</NcActions>
		</div>
	</article>
</template>

<script setup lang="ts">
import type { DuplicateGroup } from '../lib/api.ts'

import { translate as t } from '@nextcloud/l10n'
import { NcActionButton, NcActions } from '@nextcloud/vue'
import { computed, ref } from 'vue'
import EyeOutline from 'vue-material-design-icons/EyeOutline.vue'
import ImageOffOutline from 'vue-material-design-icons/ImageOffOutline.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import { api, formatBytes } from '../lib/api.ts'

const props = defineProps<{ group: DuplicateGroup }>()
defineEmits<{
	(e: 'open', group: DuplicateGroup): void
	(e: 'ignore', group: DuplicateGroup): void
	(e: 'keepAll', group: DuplicateGroup): void
	(e: 'report', group: DuplicateGroup): void
	(e: 'trashGroup', group: DuplicateGroup): void
}>()

const failed = ref(false)

const recommended = computed(() => props.group.members.find((m) => m.is_recommended) ?? props.group.members[0])
const cover = computed(() => (recommended.value ? api.previewUrl(recommended.value.image.id) : ''))
const title = computed(() => recommended.value?.image.name ?? t('smart_duplicates', 'Group'))
const openLabel = computed(() => `${t('smart_duplicates', 'Compare')}: ${title.value}`)

const categoryLabel = computed(() => {
	const map: Record<string, string> = {
		exact: t('smart_duplicates', 'Exact duplicate'),
		compressed_copy: t('smart_duplicates', 'Compressed copy'),
		metadata_variant: t('smart_duplicates', 'Metadata variant'),
		edited_version: t('smart_duplicates', 'Edited version'),
		independent: t('smart_duplicates', 'Independent'),
		uncertain: t('smart_duplicates', 'Uncertain'),
	}
	return map[props.group.category] ?? props.group.category
})
</script>

<style scoped lang="scss">
.sd-tile {
	position: relative;
	display: flex;
	flex-direction: column;
	height: 100%;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
	overflow: hidden;
	transition: border-color 160ms ease, box-shadow 160ms ease;
}

.sd-tile:hover,
.sd-tile:focus-within {
	border-color: var(--color-primary-element);
	box-shadow: 0 1px 6px var(--color-box-shadow);
}

.sd-tile-button {
	display: flex;
	flex: 1 1 auto;
	flex-direction: column;
	width: 100%;
	padding: 0;
	border: 0;
	background: transparent;
	color: inherit;
	font: inherit;
	text-align: start;
	cursor: pointer;
}

.sd-tile-button:focus-visible {
	outline: 2px solid var(--color-primary-element);
	outline-offset: -2px;
}

.sd-tile-media {
	position: relative;
	display: block;
	flex: 0 0 auto;
	aspect-ratio: 4 / 3;
	overflow: hidden;
	background: var(--color-background-hover);
}

.sd-tile-image {
	position: absolute;
	inset: 0;
	width: 100%;
	height: 100%;
	object-fit: cover;
	display: block;
}

.sd-tile-missing {
	display: flex;
	align-items: center;
	justify-content: center;
	color: var(--color-text-maxcontrast);
}

.sd-tile-badge {
	position: absolute;
	inset-block-start: 8px;
	inset-inline-end: 8px;
	min-width: 28px;
	padding: 2px 8px;
	border-radius: var(--border-radius-pill, 100px);
	background: var(--color-primary-element);
	color: var(--color-primary-element-text);
	font-size: 13px;
	font-weight: 600;
	text-align: center;
}

.sd-tile-body {
	display: flex;
	flex: 1 1 auto;
	flex-direction: column;
	gap: 2px;
	padding: 10px 48px 10px 12px;
	min-width: 0;
}

.sd-tile-name {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	font-weight: 600;
}

.sd-tile-meta {
	overflow: hidden;
	white-space: nowrap;
	text-overflow: ellipsis;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.sd-tile-menu {
	position: absolute;
	inset-block-end: 4px;
	inset-inline-end: 4px;
}
</style>
