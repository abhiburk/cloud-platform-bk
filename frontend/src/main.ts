import './assets/main.css'

import { createApp } from 'vue'

import { reportError } from './app/errors'
import { loadPortalConfig } from './app/portalConfig'
import App from './App.vue'
import router from './router'

const app = createApp(App)

app.config.errorHandler = (error) => reportError(error)
window.addEventListener('unhandledrejection', (event) => reportError(event.reason))

app.use(router)
app.mount('#app')
void loadPortalConfig()
