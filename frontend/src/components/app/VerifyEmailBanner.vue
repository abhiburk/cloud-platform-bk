<script setup lang="ts">
import { MailWarning } from '@lucide/vue'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { reportError } from '@/app/errors'
import { currentUser } from '@/app/session'
import { Button } from '@/components/ui/button'

/** Shown until the user confirms their email address (enforced in Phase 14A, encouraged now). */
const { t } = useI18n()
const sent = ref(false)

async function resend(): Promise<void> {
  try {
    await ensureCsrfCookie()
    await unwrap(api.POST('/me/verification'))
    sent.value = true
  } catch (error) {
    reportError(error)
  }
}
</script>

<template>
  <div v-if="currentUser && !currentUser.email_verified" class="flex flex-wrap items-center gap-3 border-b bg-warning/10 px-6 py-2.5 text-sm" role="status">
    <MailWarning class="size-4 text-warning-foreground dark:text-warning" aria-hidden="true" />
    <span>{{ t('auth.verifyBanner', { email: currentUser.email }) }}</span>
    <span v-if="sent" class="text-muted-foreground">{{ t('auth.resent') }}</span>
    <Button v-else variant="link" size="sm" class="h-auto p-0" @click="resend">{{ t('auth.resend') }}</Button>
  </div>
</template>
