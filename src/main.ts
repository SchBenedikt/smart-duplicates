import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { createApp } from 'vue'
import DuplicatesApp from './views/DuplicatesApp.vue'

const app = createApp(DuplicatesApp)
app.config.globalProperties.t = t
app.config.globalProperties.n = n
app.mount('#content')
