<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { Check, Circle, Eye, EyeOff, KeyRound, Loader2, ShieldCheck } from '@/lib/icons'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { ApiError, changePassword } from '@/lib/api'
import { toast } from '@/composables/useToast'
import { useAuth } from '@/composables/useAuth'

const { user } = useAuth()
const form = reactive({ current: '', next: '', confirm: '' })
const show = reactive({ current: false, next: false, confirm: false })
const fieldError = reactive({ current: '', next: '' })
const submitting = ref(false)

const rules = computed(() => [
  { label: 'At least 8 characters', ok: form.next.length >= 8 },
  { label: 'Different from your current password', ok: form.next.length > 0 && form.next !== form.current },
  { label: 'Both new password fields match', ok: form.next.length > 0 && form.next === form.confirm },
])
const ready = computed(() => form.current.length > 0 && rules.value.every(rule => rule.ok))
const fields = [
  { key: 'current', label: 'Current password', autocomplete: 'current-password' },
  { key: 'next', label: 'New password', autocomplete: 'new-password' },
  { key: 'confirm', label: 'Confirm new password', autocomplete: 'new-password' },
] as const

async function submit() {
  if (!ready.value || submitting.value) return
  submitting.value = true
  fieldError.current = ''
  fieldError.next = ''
  try {
    const response = await changePassword(form.current, form.next, form.confirm)
    Object.assign(form, { current: '', next: '', confirm: '' })
    toast.success(response.message)
  } catch (cause) {
    if (cause instanceof ApiError) {
      fieldError.current = cause.fields.current_password?.[0] ?? ''
      fieldError.next = cause.fields.password?.[0] ?? ''
    }
    toast.fail(cause, 'The password could not be changed.')
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div class="space-y-7">
    <div><p class="eyebrow mb-2">Account</p><h1 class="page-heading">Password and security</h1><p class="page-intro">Change the password you use to sign in. Choose one you do not use anywhere else.</p></div>

    <div class="grid items-start gap-6 xl:grid-cols-[1.4fr_1fr]">
      <form class="rounded-2xl border bg-card p-6 sm:p-7" novalidate @submit.prevent="submit">
        <div class="flex items-center gap-3"><span class="metric-icon"><KeyRound class="size-5" /></span><div><h2 class="font-heading text-lg font-semibold leading-tight">Change password</h2><p class="text-sm text-muted-foreground">Signed in as {{ user?.email }}</p></div></div>

        <div class="mt-6 space-y-5">
          <div v-for="field in fields" :key="field.key" class="space-y-2">
            <Label :for="'password-' + field.key">{{ field.label }}</Label>
            <div class="relative">
              <Input :id="'password-' + field.key" v-model="form[field.key]" :type="show[field.key] ? 'text' : 'password'" :autocomplete="field.autocomplete" class="pr-11" required :aria-invalid="field.key !== 'confirm' && !!fieldError[field.key]" :aria-describedby="field.key !== 'confirm' && fieldError[field.key] ? 'password-' + field.key + '-error' : undefined" />
              <button type="button" class="absolute right-1 top-1/2 flex size-9 -translate-y-1/2 cursor-pointer items-center justify-center rounded-md text-muted-foreground hover:text-foreground" :aria-label="(show[field.key] ? 'Hide ' : 'Show ') + field.label.toLowerCase()" :aria-pressed="show[field.key]" @click="show[field.key] = !show[field.key]"><EyeOff v-if="show[field.key]" class="size-4" /><Eye v-else class="size-4" /></button>
            </div>
            <p v-if="field.key !== 'confirm' && fieldError[field.key]" :id="'password-' + field.key + '-error'" role="alert" class="text-sm text-destructive">{{ fieldError[field.key] }}</p>
          </div>
        </div>

        <ul class="mt-6 space-y-2 rounded-xl bg-background p-4 text-sm" aria-label="Password requirements">
          <li v-for="rule in rules" :key="rule.label" class="flex items-center gap-2.5" :class="rule.ok ? 'text-success' : 'text-muted-foreground'"><Check v-if="rule.ok" class="size-4 shrink-0" /><Circle v-else class="size-4 shrink-0" />{{ rule.label }}</li>
        </ul>

        <div class="mt-6 flex justify-end border-t pt-5"><Button type="submit" variant="success" :disabled="!ready || submitting"><Loader2 v-if="submitting" class="size-4 animate-spin" /><ShieldCheck v-else class="size-4" /> {{ submitting ? 'Updating…' : 'Update password' }}</Button></div>
      </form>

      <aside class="rounded-2xl border bg-card p-6 sm:p-7">
        <div class="flex items-center gap-3"><span class="metric-icon"><ShieldCheck class="size-5" /></span><h2 class="font-heading text-lg font-semibold">What happens next</h2></div>
        <ul class="mt-5 space-y-4 text-sm leading-6 text-muted-foreground">
          <li class="flex gap-3"><span class="mt-2 size-1.5 shrink-0 rounded-full bg-teal" />You stay signed in on this browser.</li>
          <li class="flex gap-3"><span class="mt-2 size-1.5 shrink-0 rounded-full bg-teal" />Every other device or browser is signed out and needs the new password.</li>
          <li class="flex gap-3"><span class="mt-2 size-1.5 shrink-0 rounded-full bg-teal" />A notification and an e-mail confirm the change.</li>
        </ul>
      </aside>
    </div>
  </div>
</template>
