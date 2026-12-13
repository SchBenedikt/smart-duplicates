import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

export interface Dashboard {
	images_indexed: number
	images_pending: number
	images_skipped: number
	groups_total: number
	groups_exact: number
	groups_visual: number
	groups_by_category: Record<string, number>
	reclaimable_bytes: number
	last_scan: ScanState
	errors: number
	cross_user_mode: string
}

export interface ScanState {
	status: string
	started_at: number | null
	finished_at: number | null
	processed: number
	total: number
	errors: number
	error_message: string | null
	rate_per_second: number
	eta_seconds: number
}

export interface ImageRecord {
	id: number
	file_id: number
	owner_id: string
	path: string | null
	name: string
	mime_type: string
	size: number
	mtime: number
	sha256: string | null
	width: number | null
	height: number | null
	capture_time: number | null
	quality: number | null
	metadata: Record<string, unknown>
	status: string
}

export interface GroupMember {
	image: ImageRecord
	originality_score: number
	is_recommended: boolean
	pair_confidence: number
	score: {
		score?: number
		reasons?: string[]
		breakdown?: Record<string, number>
	}
}

export interface DuplicateGroup {
	id: number
	owner_id: string
	category: string
	confidence: number
	state: string
	recommended_image_id: number | null
	reclaimable_bytes: number
	member_count: number
	members: GroupMember[]
	reasons: Record<string, unknown>
	updated_at: number
}

export interface CleanupResult {
	trashed: number[]
	skipped: { image_id: number, reasons: string[] }[]
	dry_run: boolean
}

export interface CleanupAllResult {
	trashed: number[]
	skipped: { image_id: number, reasons: string[] }[]
	dry_run: boolean
	groups: { group_id: number, category: string, trashed: number, skipped: number }[]
	groups_total: number
}

const url = (path: string) => generateUrl(`/apps/smart_duplicates${path}`)

export const api = {
	async dashboard(): Promise<Dashboard> {
		const { data } = await axios.get(url('/api/dashboard'))
		return data
	},
	async scanStatus(): Promise<ScanState> {
		const { data } = await axios.get(url('/api/scan/status'))
		return data
	},
	async startScan(): Promise<unknown> {
		const { data } = await axios.post(url('/api/scan/start'))
		return data
	},
	async pauseScan(): Promise<unknown> {
		const { data } = await axios.post(url('/api/scan/pause'))
		return data
	},
	async resumeScan(): Promise<unknown> {
		const { data } = await axios.post(url('/api/scan/resume'))
		return data
	},
	async groups(params: { category?: string, state?: string, search?: string, limit?: number, offset?: number }): Promise<{ groups: DuplicateGroup[], total: number }> {
		const { data } = await axios.get(url('/api/groups'), { params })
		return data
	},
	async group(id: number): Promise<DuplicateGroup> {
		const { data } = await axios.get(url(`/api/groups/${id}`))
		return data
	},
	async ignoreGroup(id: number): Promise<DuplicateGroup> {
		const { data } = await axios.post(url(`/api/groups/${id}/ignore`))
		return data
	},
	async keepAll(id: number): Promise<DuplicateGroup> {
		const { data } = await axios.post(url(`/api/groups/${id}/keep-all`))
		return data
	},
	async reportFalsePositive(id: number): Promise<DuplicateGroup> {
		const { data } = await axios.post(url(`/api/groups/${id}/report`))
		return data
	},
	async setRecommended(id: number, imageId: number): Promise<DuplicateGroup> {
		const { data } = await axios.post(url(`/api/groups/${id}/recommended`), { imageId })
		return data
	},
	async cleanup(groupId: number, imageIds: number[], confirm: boolean, dryRun = false): Promise<CleanupResult> {
		const path = dryRun ? '/api/cleanup/dry-run' : '/api/cleanup'
		const { data } = await axios.post(url(path), { groupId, imageIds, confirm, dryRun })
		return data
	},
	async cleanupAll(confirm: boolean, dryRun = false): Promise<CleanupAllResult> {
		const { data } = await axios.post(url('/api/cleanup-all'), { confirm, dryRun })
		return data
	},
	async mergePlan(id: number, apply = false): Promise<{ plan: { target_file_id: number | null, additions: Record<string, unknown>, conflicts: Record<string, unknown>[] }, applied: boolean }> {
		const { data } = await axios.post(url(`/api/groups/${id}/merge-metadata`), { apply })
		return data
	},
	previewUrl(imageId: number): string {
		return url(`/api/images/${imageId}/preview`)
	},
	async userSettings(): Promise<Record<string, unknown>> {
		const { data } = await axios.get(url('/api/settings/user'))
		return data
	},
	async saveUserSettings(settings: Record<string, unknown>): Promise<Record<string, unknown>> {
		const { data } = await axios.post(url('/api/settings/user'), { settings })
		return data
	},
	async protectedFolders(): Promise<{ id: number, path: string }[]> {
		const { data } = await axios.get(url('/api/protected-folders'))
		return data
	},
	async addProtectedFolder(path: string): Promise<unknown> {
		const { data } = await axios.post(url('/api/protected-folders'), { path })
		return data
	},
	async deleteProtectedFolder(id: number): Promise<unknown> {
		const { data } = await axios.delete(url(`/api/protected-folders/${id}`))
		return data
	},
	async undoDecision(id: number): Promise<DuplicateGroup> {
		const { data } = await axios.post(url(`/api/decisions/${id}/undo`))
		return data
	},
}

/**
 *
 * @param bytes Byte count.
 */
export function formatBytes(bytes: number): string {
	if (bytes < 1024) {
		return `${bytes} B`
	}
	const units = ['KB', 'MB', 'GB', 'TB']
	let value = bytes
	let unit = 'B'
	for (const u of units) {
		value /= 1024
		unit = u
		if (value < 1024) {
			break
		}
	}
	return `${value.toFixed(1)} ${unit}`
}

/**
 *
 * @param ts Unix timestamp or null.
 */
export function formatDate(ts: number | null): string {
	if (!ts) {
		return '—'
	}
	return new Date(ts * 1000).toLocaleString()
}
