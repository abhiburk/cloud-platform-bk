import './assets/main.css'

import { createApp } from 'vue'

import { reportError } from './app/errors'
import { loadPortalConfig } from './app/portalConfig'
import App from './App.vue'
import { i18n } from './i18n'
import router from './router'
import { colorMode } from './theme/applyTheme'

colorMode() // apply the remembered light/dark choice before the first paint
const app = createApp(App)
app.config.errorHandler = (error) => reportError(error)
window.addEventListener('unhandledrejection', (event) => reportError(event.reason))
app.use(i18n)
app.use(router)
app.mount('#app')
void loadPortalConfig()
