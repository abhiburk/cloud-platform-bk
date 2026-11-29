<script setup lang="ts">
import { Check, ChevronsUpDown } from '@lucide/vue'
import { computed, ref } from 'vue'

import { Button } from '@/components/ui/button'
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from '@/components/ui/command'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { cn } from '@/lib/utils'

/** shadcn-vue Combobox (Popover + Command): a searchable single choice, for countries, states and time zones. */
const props = defineProps<{
  id: string
  options: { value: string; label: string }[]
  placeholder: string
  searchPlaceholder: string
  empty: string
  invalid?: boolean
}>()
const model = defineModel<string>({ default: '' })
const open = ref(false)
const selected = computed(() => props.options.find((o) => o.value === model.value)?.label)
</script>

<template>
  <Popover v-model:open="open">
    <PopoverTrigger as-child>
      <Button
        :id="id"
        variant="outline"
        role="combobox"
        :aria-expanded="open"
        :aria-invalid="invalid || undefined"
        class="w-full justify-between font-normal"
      >
        <span :class="cn('truncate', !selected && 'text-muted-foreground')">{{
          selected ?? placeholder
        }}</span>
        <ChevronsUpDown class="opacity-50" />
      </Button>
    </PopoverTrigger>
    <PopoverContent class="w-(--reka-popper-anchor-width) p-0">
      <Command>
        <CommandInput :placeholder="searchPlaceholder" />
        <CommandList>
          <CommandEmpty>{{ empty }}</CommandEmpty>
          <CommandGroup>
            <CommandItem
              v-for="option in options"
              :key="option.value"
              :value="option.label"
              @select="
                () => {
                  model = option.value
                  open = false
                }
              "
            >
              {{ option.label }}
              <Check :class="cn('ml-auto', model === option.value ? 'opacity-100' : 'opacity-0')" />
            </CommandItem>
          </CommandGroup>
        </CommandList>
      </Command>
    </PopoverContent>
  </Popover>
</template>
