import { createAppConfig } from '@nextcloud/vite-config'
import { resolve } from 'node:path'
import vue from '@vitejs/plugin-vue'

export default createAppConfig(
	{
		main: 'src/main.ts',
		admin: 'src/admin.ts',
	},
	{
		plugins: [vue()],
		config: {
			resolve: {
				alias: {
					'@': resolve(__dirname, 'src'),
				},
			},
		},
	},
)
