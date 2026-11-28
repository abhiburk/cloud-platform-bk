<script setup lang="ts">
import { Monitor, Moon, Sun } from '@lucide/vue'
import { useI18n } from 'vue-i18n'

import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Button } from '@/components/ui/button'
import { colorMode } from '@/theme/applyTheme'

const { t } = useI18n()
const mode = colorMode()
</script>

<template>
  <DropdownMenu>
    <DropdownMenuTrigger as-child>
      <Button variant="ghost" size="icon" :aria-label="t('common.theme')">
        <Sun class="size-4 dark:hidden" /><Moon class="hidden size-4 dark:block" />
      </Button>
    </DropdownMenuTrigger>
    <DropdownMenuContent align="end">
      <DropdownMenuItem @select="mode = 'light'"><Sun class="size-4" />{{ t('common.light') }}</DropdownMenuItem>
      <DropdownMenuItem @select="mode = 'dark'"><Moon class="size-4" />{{ t('common.dark') }}</DropdownMenuItem>
      <DropdownMenuItem @select="mode = 'auto'"><Monitor class="size-4" />{{ t('common.system') }}</DropdownMenuItem>
    </DropdownMenuContent>
  </DropdownMenu>
</template>
