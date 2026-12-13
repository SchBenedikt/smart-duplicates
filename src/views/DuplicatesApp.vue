<template>
	<NcContent appName="smart_duplicates">
		<NcAppNavigation>
			<template #search>
				<NcAppNavigationSearch
					v-model="search"
					:label="t('smart_duplicates', 'Search')"
					:placeholder="t('smart_duplicates', 'File name…')"
					@update:modelValue="onSearch" />
			</template>

			<template #default>
				<!-- The list adds the same inset as the Files and Photos navigation. -->
				<ul class="sd-nav-list">
					<NcAppNavigationItem
						:key="`overview-${dashboard.groups_total}`"
						:name="t('smart_duplicates', 'All duplicates')"
						:active="category === '' && !selectedGroup"
						@click="selectCategory('')">
						<template #icon>
							<ViewGridOutline />
						</template>
						<template #counter>
							<span
								v-if="dashboard.groups_total > 0"
								class="sd-nav-count">{{ dashboard.groups_total }}</span>
						</template>
					</NcAppNavigationItem>

					<NcAppNavigationCaption
						:name="t('smart_duplicates', 'Categories')" />

					<NcAppNavigationItem
						v-for="item in categoryItems"
						:key="`${item.value}-${item.count}`"
						:name="item.label"
						:active="category === item.value && !selectedGroup"
						@click="selectCategory(item.value)">
						<template #icon>
							<component :is="item.icon" />
						</template>
						<template #counter>
							<span
								v-if="item.count > 0"
								class="sd-nav-count">{{ item.count }}</span>
						</template>
					</NcAppNavigationItem>
				</ul>
			</template>

			<template #footer>
				<div class="sd-nav-footer">
					<p class="sd-nav-status">
						{{ navStatus }}
					</p>
				</div>
			</template>
		</NcAppNavigation>

		<NcAppContent>
			<GroupDetail
				v-if="selectedGroup"
				:group="selectedGroup"
				@close="closeGroup"
				@refresh="refreshGroup"
				@keepAll="keepAllSelected" />

			<div
				v-else
				class="sd-page">
				<header class="sd-header">
					<div class="sd-header-text">
						<h1 class="sd-header-title">
							{{ activeLabel }}
						</h1>
						<p class="sd-header-sub">
							{{ t('smart_duplicates', 'Find copies of the same photo — even when name, format or compression differ. Your original is always kept.') }}
						</p>
					</div>
					<div class="sd-header-actions">
						<NcButton
							variant="primary"
							:disabled="isRunning || busyAction !== ''"
							@click="startScan">
							<template #icon>
								<Magnify />
							</template>
							{{ scanButtonLabel }}
						</NcButton>
						<NcButton
							variant="error"
							:disabled="!hasOpenGroups || isRunning || busyAction !== ''"
							@click="deleteAll">
							<template #icon>
								<TrashCanOutline />
							</template>
							{{ t('smart_duplicates', 'Delete all duplicates') }}
						</NcButton>
						<NcButton
							v-if="isRunning"
							@click="pauseScan">
							{{ t('smart_duplicates', 'Pause') }}
						</NcButton>
						<NcButton
							v-if="isPaused"
							@click="resumeScan">
							{{ t('smart_duplicates', 'Resume') }}
						</NcButton>
					</div>
				</header>

				<div class="sd-stats">
					<span>
						<strong>{{ dashboard.groups_by_category ? totalShown : dashboard.groups_total }}</strong>
						{{ t('smart_duplicates', 'Duplicate groups') }}
					</span>
					<span>
						<strong>{{ formatBytes(dashboard.reclaimable_bytes) }}</strong>
						{{ t('smart_duplicates', 'Reclaimable space') }}
					</span>
					<span>
						<strong>{{ dashboard.images_indexed + dashboard.images_pending }}</strong>
						{{ t('smart_duplicates', 'Images analysed') }}
					</span>
				</div>

				<NcProgressBar
					v-if="isRunning || isPaused"
					:value="scanPercent"
					:showValue="true"
					class="sd-progress" />

				<NcNoteCard
					v-if="dashboard.last_scan.error_message"
					type="error">
					{{ dashboard.last_scan.error_message }}
				</NcNoteCard>

				<NcNoteCard
					v-if="resultMessage"
					type="success">
					{{ resultMessage }}
				</NcNoteCard>

				<NcLoadingIcon
					v-if="loading"
					:size="44"
					class="sd-loading" />

				<NcEmptyContent
					v-else-if="groups.length === 0"
					:name="emptyTitle">
					<template #icon>
						<ImageMultipleOutline />
					</template>
					<template #desc>
						<p>{{ emptyText }}</p>
					</template>
					<template #action>
						<NcButton
							v-if="category !== ''"
							variant="primary"
							@click="selectCategory('')">
							{{ t('smart_duplicates', 'Show all groups') }}
						</NcButton>
						<NcButton
							v-else
							variant="primary"
							:disabled="isRunning"
							@click="startScan">
							<template #icon>
								<Magnify />
							</template>
							{{ t('smart_duplicates', 'Check all images for duplicates') }}
						</NcButton>
					</template>
				</NcEmptyContent>

				<template v-else>
					<div class="sd-grid">
						<GroupTile
							v-for="group in groups"
							:key="group.id"
							:group="group"
							@open="openGroup"
							@ignore="ignoreGroup"
							@keepAll="keepAll"
							@report="reportFalsePositive"
							@trashGroup="trashGroup" />
					</div>

					<div
						v-if="groups.length < total"
						class="sd-more-row">
						<NcButton
							:disabled="loadingMore"
							@click="loadMore">
							{{ loadingMore ? t('smart_duplicates', 'Loading…') : t('smart_duplicates', 'Show more') }}
						</NcButton>
					</div>
				</template>
			</div>
		</NcAppContent>
	</NcContent>
</template>

<script setup lang="ts">
import type { Component } from 'vue'
import type { Dashboard, DuplicateGroup } from '../lib/api.ts'

import { showConfirmation, showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import {
	NcAppContent,
	NcAppNavigation,
	NcAppNavigationCaption,
	NcAppNavigationItem,
	NcAppNavigationSearch,
	NcButton,
	NcContent,
	NcEmptyContent,
	NcLoadingIcon,
	NcNoteCard,
	NcProgressBar,
} from '@nextcloud/vue'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import ChevronRight from 'vue-material-design-icons/ChevronRight.vue'
import ContentDuplicate from 'vue-material-design-icons/ContentDuplicate.vue'
import ImageMultipleOutline from 'vue-material-design-icons/ImageMultipleOutline.vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import StarOutline from 'vue-material-design-icons/StarOutline.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import ViewGridOutline from 'vue-material-design-icons/ViewGridOutline.vue'
import GroupDetail from '../components/GroupDetail.vue'
import GroupTile from '../components/GroupTile.vue'
import { api, formatBytes } from '../lib/api.ts'

const confirmDialog = showConfirmation as unknown as (msg: string, title?: string) => Promise<boolean>

const emptyDashboard: Dashboard = {
	images_indexed: 0,
	images_pending: 0,
	images_skipped: 0,
	groups_total: 0,
	groups_exact: 0,
	groups_visual: 0,
	groups_by_category: {},
	reclaimable_bytes: 0,
	last_scan: { status: 'idle', started_at: null, finished_at: null, processed: 0, total: 0, errors: 0, error_message: null, rate_per_second: 0, eta_seconds: 0 },
	errors: 0,
	cross_user_mode: 'own_only',
}

const dashboard = ref<Dashboard>(emptyDashboard)
const loading = ref(true)
const loadingMore = ref(false)
const groups = ref<DuplicateGroup[]>([])
const total = ref(0)
const offset = ref(0)
const limit = 40
const search = ref('')
const category = ref('')
const selectedGroup = ref<DuplicateGroup | null>(null)
const busyAction = ref('')
const resultMessage = ref('')
let pollTimer: ReturnType<typeof setInterval> | undefined
let searchTimer: ReturnType<typeof setTimeout> | undefined
let lastStatus = ''

interface CategoryItem {
	value: string
	label: string
	count: number
	icon: Component
}

const categoryItems = computed<CategoryItem[]>(() => [
	{ value: 'exact', label: t('smart_duplicates', 'Exact duplicates'), count: dashboard.value.groups_by_category?.exact ?? 0, icon: ContentDuplicate },
	{ value: 'compressed_copy', label: t('smart_duplicates', 'Compressed copies'), count: dashboard.value.groups_by_category?.compressed_copy ?? 0, icon: ImageMultipleOutline },
	{ value: 'metadata_variant', label: t('smart_duplicates', 'Metadata variants'), count: dashboard.value.groups_by_category?.metadata_variant ?? 0, icon: StarOutline },
	{ value: 'edited_version', label: t('smart_duplicates', 'Edited versions'), count: dashboard.value.groups_by_category?.edited_version ?? 0, icon: ViewGridOutline },
	{ value: 'uncertain', label: t('smart_duplicates', 'Uncertain'), count: dashboard.value.groups_by_category?.uncertain ?? 0, icon: ChevronRight },
])

const activeLabel = computed(() => categoryItems.value.find((i) => i.value === category.value)?.label
	?? t('smart_duplicates', 'Smart Duplicates'))

const isRunning = computed(() => dashboard.value.last_scan.status === 'running')
const isPaused = computed(() => dashboard.value.last_scan.status === 'paused')
const isDone = computed(() => dashboard.value.last_scan.status === 'done')
const totalShown = computed(() => (category.value === ''
	? dashboard.value.groups_total
	: (dashboard.value.groups_by_category?.[category.value] ?? 0)))
const scanPercent = computed(() => {
	const { processed, total: scanTotal } = dashboard.value.last_scan
	if (scanTotal <= 0) {
		return 0
	}
	return Math.min(100, Math.round((processed / scanTotal) * 100))
})
const scanButtonLabel = computed(() => (isRunning.value
	? t('smart_duplicates', 'Checking…')
	: t('smart_duplicates', 'Check all images for duplicates')))
const navStatus = computed(() => {
	const s = dashboard.value.last_scan
	if (s.status === 'running') {
		return `${t('smart_duplicates', 'Running')} · ${s.processed} / ${s.total}`
	}
	if (s.status === 'paused') {
		return `${t('smart_duplicates', 'Paused')} · ${s.processed} / ${s.total}`
	}
	if (s.status === 'done') {
		return t('smart_duplicates', 'Finished')
	}
	if (s.status === 'error') {
		return t('smart_duplicates', 'Error')
	}
	return t('smart_duplicates', 'Not started')
})
const hasOpenGroups = computed(() => groups.value.some((g) => g.state === 'open') || dashboard.value.groups_total > 0)
const emptyTitle = computed(() => {
	if (category.value !== '') {
		return t('smart_duplicates', 'Nothing in this category')
	}
	return isDone.value || dashboard.value.images_indexed > 0
		? t('smart_duplicates', 'No duplicate groups found')
		: t('smart_duplicates', 'No check yet')
})
const emptyText = computed(() => {
	if (category.value !== '') {
		return t('smart_duplicates', 'No duplicate groups match this category.')
	}
	return dashboard.value.images_indexed > 0
		? t('smart_duplicates', 'No copies were found. Nothing is deleted automatically.')
		: t('smart_duplicates', 'Press the button to check all your images. You will see the duplicates here. Nothing is deleted yet.')
})

/**
 * Debounce the search input and reload the list.
 *
 * @param value Input value.
 */
function onSearch(value: string | number) {
	search.value = String(value)
	clearTimeout(searchTimer)
	searchTimer = setTimeout(() => {
		void reload()
	}, 300)
}

/**
 * Switch the category filter and reload.
 *
 * @param value Category key.
 */
async function selectCategory(value: string) {
	category.value = value
	selectedGroup.value = null
	await reload()
}

/**
 * Load the dashboard data.
 */
async function loadDashboard() {
	dashboard.value = await api.dashboard()
}

/**
 * Reload the groups from the first page.
 */
async function reload() {
	offset.value = 0
	await loadGroups(false)
}

/**
 * Load one page of groups. Appends when append is true.
 *
 * @param append Add the result to the current list.
 */
async function loadGroups(append: boolean) {
	const result = await api.groups({
		category: category.value,
		state: '',
		search: search.value,
		limit,
		offset: offset.value,
	})
	groups.value = append ? [...groups.value, ...result.groups] : result.groups
	total.value = result.total
}

/**
 * Load the next page and append it.
 */
async function loadMore() {
	loadingMore.value = true
	try {
		offset.value += limit
		await loadGroups(true)
	} finally {
		loadingMore.value = false
	}
}

/**
 * Start polling while a scan runs; refresh the list when it finishes.
 */
async function syncPolling() {
	const status = dashboard.value.last_scan.status
	const wasRunning = lastStatus === 'running'
	lastStatus = status
	if (status === 'running' && !pollTimer) {
		pollTimer = setInterval(async () => {
			await loadDashboard()
			if (!isRunning.value) {
				await reload()
				await syncPolling()
			}
		}, 3000)
	} else if (status !== 'running' && pollTimer) {
		clearInterval(pollTimer)
		pollTimer = undefined
		if (wasRunning && status === 'done') {
			await reload()
		}
	}
}

/**
 * Start a new scan of all images.
 */
async function startScan() {
	if (busyAction.value || isRunning.value) {
		return
	}
	busyAction.value = 'scan'
	resultMessage.value = ''
	try {
		await api.startScan()
		await loadDashboard()
		await syncPolling()
	} catch {
		showError(t('smart_duplicates', 'Could not start the check. Please try again.'))
	} finally {
		busyAction.value = ''
	}
}

/**
 * Pause the running scan.
 */
async function pauseScan() {
	await api.pauseScan()
	await loadDashboard()
	await syncPolling()
}

/**
 * Resume a paused scan.
 */
async function resumeScan() {
	await api.resumeScan()
	await loadDashboard()
	await syncPolling()
}

/**
 * Delete all duplicates of all open groups with one confirmed click.
 * Copies go to the trash bin; the recommended original always stays.
 */
async function deleteAll() {
	if (busyAction.value) {
		return
	}
	const ok = await confirmDialog(
		t('smart_duplicates', 'Delete all duplicates now? All copies except the recommended original go to the trash bin. Protected files are skipped. You can restore files from the trash bin.'),
		t('smart_duplicates', 'Delete all duplicates'),
	)
	if (!ok) {
		return
	}
	busyAction.value = 'cleanupAll'
	try {
		const result = await api.cleanupAll(true, false)
		resultMessage.value = `${result.trashed.length} ${t('smart_duplicates', 'files trashed')}${result.skipped.length ? ` · ${result.skipped.length} ${t('smart_duplicates', 'skipped')}` : ''}`
		if (result.skipped.length) {
			showError(`${result.skipped.length} ${t('smart_duplicates', 'files were protected and not deleted.')}`)
		} else {
			showSuccess(resultMessage.value)
		}
		selectedGroup.value = null
		await loadDashboard()
		await reload()
	} catch {
		showError(t('smart_duplicates', 'Could not delete the duplicates. Please try again.'))
	} finally {
		busyAction.value = ''
	}
}

/**
 * Delete the duplicates of one group.
 *
 * @param group Duplicate group.
 */
async function trashGroup(group: DuplicateGroup) {
	const ok = await confirmDialog(
		t('smart_duplicates', 'Delete the duplicates of this group? All copies except the recommended original go to the trash bin.'),
		t('smart_duplicates', 'Delete duplicates'),
	)
	if (!ok) {
		return
	}
	const result = await api.cleanup(group.id, [], true, false)
	resultMessage.value = `${result.trashed.length} ${t('smart_duplicates', 'files trashed')}${result.skipped.length ? ` · ${result.skipped.length} ${t('smart_duplicates', 'skipped')}` : ''}`
	showSuccess(resultMessage.value)
	await loadDashboard()
	await reload()
}

/**
 * Load one group and show its detail page.
 *
 * @param group Duplicate group.
 */
async function openGroup(group: DuplicateGroup) {
	selectedGroup.value = await api.group(group.id)
}

/**
 * Reload the open group and the list after a change.
 */
async function refreshGroup() {
	if (selectedGroup.value) {
		selectedGroup.value = await api.group(selectedGroup.value.id)
	}
	await loadDashboard()
	await reload()
}

/**
 * Return from the detail page to the list.
 */
function closeGroup() {
	selectedGroup.value = null
}

/**
 * Keep every version of the open group.
 */
async function keepAllSelected() {
	if (!selectedGroup.value) {
		return
	}
	await api.keepAll(selectedGroup.value.id)
	selectedGroup.value = null
	await reload()
	await loadDashboard()
}

/**
 * Ignore a group.
 *
 * @param group Duplicate group.
 */
async function ignoreGroup(group: DuplicateGroup) {
	await api.ignoreGroup(group.id)
	await reload()
	await loadDashboard()
}

/**
 * Keep every version of a group.
 *
 * @param group Duplicate group.
 */
async function keepAll(group: DuplicateGroup) {
	await api.keepAll(group.id)
	await reload()
	await loadDashboard()
}

/**
 * Report a group as a false match.
 *
 * @param group Duplicate group.
 */
async function reportFalsePositive(group: DuplicateGroup) {
	await api.reportFalsePositive(group.id)
	await reload()
	await loadDashboard()
}

onMounted(async () => {
	try {
		await loadDashboard()
		await loadGroups(false)
		await syncPolling()
	} catch {
		showError(t('smart_duplicates', 'Could not load the duplicates. Please reload the page.'))
	} finally {
		loading.value = false
	}
})

onBeforeUnmount(() => {
	if (pollTimer) {
		clearInterval(pollTimer)
	}
})
</script>

<style scoped lang="scss">
.sd-page {
	padding: calc(var(--default-grid-baseline) * 3);
}

.sd-header {
	display: flex;
	gap: calc(var(--default-grid-baseline) * 2);
	align-items: flex-start;
	justify-content: space-between;
	flex-wrap: wrap;
	margin-bottom: calc(var(--default-grid-baseline) * 2);
}

/* On small screens the navigation toggle sits above the title. */
@media only screen and (width < 1024px) {
	.sd-header {
		padding-inline-start: calc(var(--default-clickable-area) + var(--default-grid-baseline));
	}
}

/* The navigation is always open on desktop, so the toggle only adds clutter. */
@media only screen and (min-width: 1024px) {
	:deep(.app-navigation-toggle-wrapper) {
		display: none;
	}
}

.sd-header-text {
	flex: 1 1 320px;
	min-width: 0;
	max-width: 720px;
}

.sd-header-title {
	margin: 0;
	font-size: 24px;
	font-weight: 700;
}

.sd-header-sub {
	margin: 4px 0 0;
	color: var(--color-text-maxcontrast);
}

.sd-header-actions {
	display: flex;
	gap: var(--default-grid-baseline);
	flex-wrap: wrap;
	margin-inline-start: auto;
}

.sd-stats {
	display: flex;
	gap: calc(var(--default-grid-baseline) * 4);
	flex-wrap: wrap;
	padding: calc(var(--default-grid-baseline) * 2) 0;
	border-bottom: 1px solid var(--color-border);
	margin-bottom: calc(var(--default-grid-baseline) * 3);
	color: var(--color-text-maxcontrast);
}

.sd-stats strong {
	display: block;
	font-size: 20px;
	color: var(--color-main-text);
}

.sd-progress {
	margin: calc(var(--default-grid-baseline) * 2) 0;
}

.sd-grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
	gap: calc(var(--default-grid-baseline) * 2);
	align-items: stretch;
}

.sd-more-row {
	display: flex;
	justify-content: center;
	margin-top: calc(var(--default-grid-baseline) * 3);
}

.sd-loading {
	display: block;
	margin: 48px auto;
}

.sd-nav-list {
	list-style: none;
	margin: 0;
	padding: calc(var(--default-grid-baseline) * 2);
	display: flex;
	flex-direction: column;
	gap: 2px;
}

.sd-nav-count {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	min-width: 20px;
	height: 20px;
	padding: 0 6px;
	border-radius: var(--border-radius-pill, 100px);
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
	font-size: 12px;
	font-weight: 600;
}

.sd-nav-footer {
	padding: calc(var(--default-grid-baseline) * 2);
}

.sd-nav-status {
	margin: 0;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}
</style>
