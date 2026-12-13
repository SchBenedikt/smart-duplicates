import { describe, expect, it } from 'vitest'
import { formatBytes } from './api.ts'

describe('formatBytes', () => {
	it('formats small values', () => {
		expect(formatBytes(512)).toBe('512 B')
	})
	it('formats megabytes', () => {
		expect(formatBytes(5 * 1024 * 1024)).toContain('MB')
	})
})
