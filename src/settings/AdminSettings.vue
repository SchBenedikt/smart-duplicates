<template>
	<div class="sd-admin">
		<h2>{{ t('smart_duplicates', 'Smart Duplicates') }}</h2>
		<p class="sd-admin-sub">
			{{ t('smart_duplicates', 'Nothing is deleted automatically. Automation only ever moves files to the trash bin after re-verification.') }}
		</p>

		<section>
			<h3>{{ t('smart_duplicates', 'Processing') }}</h3>
			<NcCheckboxRadioSwitch v-model="form.background_enabled" type="checkbox">
				{{ t('smart_duplicates', 'Enable background processing') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch v-model="form.use_previews" type="checkbox">
				{{ t('smart_duplicates', 'Use Nextcloud previews (e.g. from Preview Generator) when available') }}
			</NcCheckboxRadioSwitch>
			<div class="sd-field">
				<label for="sd-batch">{{ t('smart_duplicates', 'Batch size') }}</label>
				<input
					id="sd-batch"
					v-model.number="form.batch_size"
					type="number"
					min="1"
					max="5000">
			</div>
			<div class="sd-field">
				<label for="sd-parallel">{{ t('smart_duplicates', 'Parallelism') }}</label>
				<input
					id="sd-parallel"
					v-model.number="form.parallelism"
					type="number"
					min="1"
					max="16">
			</div>
			<div class="sd-field">
				<label for="sd-maxsec">{{ t('smart_duplicates', 'Max seconds per job') }}</label>
				<input
					id="sd-maxsec"
					v-model.number="form.max_job_seconds"
					type="number"
					min="10"
					max="3600">
			</div>
		</section>

		<section>
			<h3>{{ t('smart_duplicates', 'Thresholds') }}</h3>
			<div class="sd-field">
				<label for="sd-phash">{{ t('smart_duplicates', 'pHash max distance (same image)') }}</label>
				<input
					id="sd-phash"
					v-model.number="form.phash_max_distance"
					type="number"
					min="0"
					max="64">
			</div>
			<div class="sd-field">
				<label for="sd-phash-likely">{{ t('smart_duplicates', 'pHash likely distance') }}</label>
				<input
					id="sd-phash-likely"
					v-model.number="form.phash_likely_max_distance"
					type="number"
					min="0"
					max="64">
			</div>
			<div class="sd-field">
				<label for="sd-ssim">{{ t('smart_duplicates', 'SSIM minimum for duplicates') }}</label>
				<input
					id="sd-ssim"
					v-model.number="form.ssim_min_for_duplicate"
					type="number"
					step="0.01"
					min="0"
					max="1">
			</div>
			<div class="sd-field">
				<label for="sd-clean-conf">{{ t('smart_duplicates', 'Minimum confidence for cleanup') }}</label>
				<input
					id="sd-clean-conf"
					v-model.number="form.min_confidence_for_cleanup"
					type="number"
					step="0.01"
					min="0"
					max="1">
			</div>
		</section>

		<section>
			<h3>{{ t('smart_duplicates', 'Automation') }}</h3>
			<NcSelect
				v-model="automationLevel"
				:inputLabel="t('smart_duplicates', 'Automation level')"
				:options="automationOptions" />
			<NcCheckboxRadioSwitch v-model="form.dry_run" type="checkbox">
				{{ t('smart_duplicates', 'Dry run (never delete, only report)') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch v-model="form.merge_metadata_enabled" type="checkbox">
				{{ t('smart_duplicates', 'Allow metadata merging') }}
			</NcCheckboxRadioSwitch>
		</section>

		<section>
			<h3>{{ t('smart_duplicates', 'Cross-user detection') }}</h3>
			<NcSelect
				v-model="crossUserMode"
				:inputLabel="t('smart_duplicates', 'Mode')"
				:options="crossUserOptions" />
			<p class="sd-admin-sub">
				{{ t('smart_duplicates', 'Private files of other users are never shown without consent or an explicit share.') }}
			</p>
		</section>

		<section>
			<h3>{{ t('smart_duplicates', 'Originality weights') }}</h3>
			<p class="sd-admin-sub">
				{{ t('smart_duplicates', 'Weights are normalised automatically.') }}
			</p>
			<div v-for="field in weightFields" :key="field.key" class="sd-field">
				<label :for="'sd-' + field.key">{{ field.label }}</label>
				<input
					:id="'sd-' + field.key"
					v-model.number="form[field.key]"
					type="number"
					step="0.01"
					min="0"
					max="1">
			</div>
		</section>

		<div class="sd-admin-actions">
			<NcButton variant="primary" @click="save">
				{{ t('smart_duplicates', 'Save') }}
			</NcButton>
			<span v-if="saved" role="status">{{ t('smart_duplicates', 'Saved') }}</span>
		</div>

		<section class="sd-danger">
			<h3>{{ t('smart_duplicates', 'Index') }}</h3>
			<p>{{ t('smart_duplicates', 'Resetting the index deletes only index rows, never your files.') }}</p>
			<div class="sd-field">
				<label for="sd-reset-user">{{ t('smart_duplicates', 'User ID') }}</label>
				<input id="sd-reset-user" v-model="resetUser" type="text">
			</div>
			<NcButton variant="error" @click="resetIndex">
				{{ t('smart_duplicates', 'Reset index') }}
			</NcButton>
		</section>
	</div>
</template>

<script setup lang="ts">
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { NcButton, NcCheckboxRadioSwitch, NcSelect } from '@nextcloud/vue'
import { onMounted, ref } from 'vue'

interface AdminConfig {
	background_enabled: boolean
	use_previews: boolean
	batch_size: number
	parallelism: number
	max_job_seconds: number
	phash_max_distance: number
	phash_likely_max_distance: number
	dhash_max_distance: number
	ahash_max_distance: number
	ssim_min_for_duplicate: number
	ssim_min_for_high_confidence: number
	aspect_ratio_tolerance: number
	min_confidence_for_cleanup: number
	automation_level: number
	dry_run: boolean
	merge_metadata_enabled: boolean
	cross_user_mode: string
	weight_camera_metadata: number
	weight_capture_time: number
	weight_resolution_detail: number
	weight_image_quality: number
	weight_gps: number
	weight_original_format: number
	weight_filename_origin: number
}

const form = ref<AdminConfig>({
	background_enabled: true,
	use_previews: true,
	batch_size: 200,
	parallelism: 1,
	max_job_seconds: 240,
	phash_max_distance: 5,
	phash_likely_max_distance: 10,
	dhash_max_distance: 5,
	ahash_max_distance: 6,
	ssim_min_for_duplicate: 0.85,
	ssim_min_for_high_confidence: 0.95,
	aspect_ratio_tolerance: 0.02,
	min_confidence_for_cleanup: 0.9,
	automation_level: 1,
	dry_run: true,
	merge_metadata_enabled: true,
	cross_user_mode: 'own_only',
	weight_camera_metadata: 0.25,
	weight_capture_time: 0.2,
	weight_resolution_detail: 0.2,
	weight_image_quality: 0.15,
	weight_gps: 0.1,
	weight_original_format: 0.05,
	weight_filename_origin: 0.05,
})
const saved = ref(false)
const resetUser = ref('')

const automationLevel = ref<{ value: number, label: string } | null>(null)
const automationOptions = [
	{ value: 0, label: t('smart_duplicates', 'Analyse only') },
	{ value: 1, label: t('smart_duplicates', 'Detect and recommend (default)') },
	{ value: 2, label: t('smart_duplicates', 'Clean exact duplicates by rule') },
	{ value: 3, label: t('smart_duplicates', 'Clean visual duplicates by rule') },
]
const crossUserMode = ref<{ value: string, label: string } | null>(null)
const crossUserOptions = [
	{ value: 'own_only', label: t('smart_duplicates', 'Own files only (default)') },
	{ value: 'own_and_shared', label: t('smart_duplicates', 'Own files and shares') },
	{ value: 'group_optin', label: t('smart_duplicates', 'Opt-in within a user group') },
	{ value: 'admin_analysis', label: t('smart_duplicates', 'Admin analysis mode') },
]

const weightFields: { key: keyof AdminConfig, label: string }[] = [
	{ key: 'weight_camera_metadata', label: t('smart_duplicates', 'Camera metadata') },
	{ key: 'weight_capture_time', label: t('smart_duplicates', 'Capture time') },
	{ key: 'weight_resolution_detail', label: t('smart_duplicates', 'Resolution and detail') },
	{ key: 'weight_image_quality', label: t('smart_duplicates', 'Image quality') },
	{ key: 'weight_gps', label: t('smart_duplicates', 'GPS') },
	{ key: 'weight_original_format', label: t('smart_duplicates', 'Original format') },
	{ key: 'weight_filename_origin', label: t('smart_duplicates', 'Filename and origin') },
]

onMounted(() => {
	try {
		const initial = loadState<Partial<AdminConfig>>('smart_duplicates', 'admin_config', {})
		form.value = { ...form.value, ...initial }
	} catch {
		// fall back to defaults
	}
	automationLevel.value = automationOptions.find((o) => o.value === form.value.automation_level) ?? automationOptions[1]
	crossUserMode.value = crossUserOptions.find((o) => o.value === form.value.cross_user_mode) ?? crossUserOptions[0]
})

/**
 *
 */
async function save() {
	form.value.automation_level = automationLevel.value?.value ?? 1
	form.value.cross_user_mode = crossUserMode.value?.value ?? 'own_only'
	await axios.post(generateUrl('/apps/smart_duplicates/api/admin/config'), { config: form.value })
	saved.value = true
	showSuccess(t('smart_duplicates', 'Settings saved'))
	setTimeout(() => {
		saved.value = false
	}, 3000)
}

/**
 *
 */
async function resetIndex() {
	if (!resetUser.value) {
		showError(t('smart_duplicates', 'Enter a user ID first'))
		return
	}
	await axios.post(generateUrl('/apps/smart_duplicates/api/admin/reset-index'), { userId: resetUser.value, confirm: true })
	showSuccess(t('smart_duplicates', 'Index reset'))
}
</script>

<style scoped lang="scss">
.sd-admin {
	max-width: 760px;
	padding: 16px;
}

.sd-admin section {
	margin-bottom: 24px;
}

.sd-admin-sub {
	color: var(--color-text-maxcontrast);
}

.sd-field {
	display: flex;
	justify-content: space-between;
	align-items: center;
	gap: 16px;
	margin: 8px 0;
	max-width: 520px;
}

.sd-field input {
	width: 140px;
}

.sd-admin :deep(.v-select) {
	width: 100%;
	max-width: 520px;
	margin: 8px 0;
}

.sd-admin-actions {
	display: flex;
	gap: 12px;
	align-items: center;
	margin-bottom: 24px;
}

.sd-danger {
	border: 1px solid var(--color-error);
	border-radius: 8px;
	padding: 12px 16px;
}
</style>
