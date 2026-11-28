import { createI18n } from 'vue-i18n'

import en from './en.json'

/** Portal texts (English first, Q-37). Every user-facing string goes through t(). */
export const i18n = createI18n({ legacy: false, locale: 'en', fallbackLocale: 'en', messages: { en } })
