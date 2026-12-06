<script setup lang="ts">
import { toast } from '@/composables/useToast'
import { computed, onMounted, ref, watch } from 'vue'
import { Bot, Cpu, Gauge, Loader2, PlugZap, RefreshCw, Save, Sparkles } from '@/lib/icons'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import DecimalInput from '@/components/shared/DecimalInput.vue'
import { Label } from '@/components/ui/label'
import AppSelect from '@/components/shared/AppSelect.vue'
import { getAdminSettings, saveAdminSettings, testAiModel, type AdminSettings, type AiProviderInfo } from '@/lib/api'

const settings = ref<AdminSettings | null>(null)
const provider = ref<AiProviderInfo['id']>('ollama')
const model = ref<string | null>(null)
const chatModel = ref<string | null>(null)
const freeDailyAi = ref<number | undefined>(20)
const proDailyAi = ref<number | undefined>(300)
const loading = ref(true)
const detecting = ref(false)
const saving = ref(false)
const testing = ref<'model' | 'chat' | null>(null)

const current = computed(() => settings.value?.providers.find(p => p.id === provider.value))
const options = computed(() => {
  const list = (current.value?.models ?? []).map(m => ({ value: m.id as string | null, label: m.label || m.id }))
  for (const saved of [model.value, chatModel.value]) if (saved && !list.some(o => o.value === saved)) list.push({ value: saved, label: `${saved} (not detected)` })
  return list
})
const chatOptions = computed(() => [{ value: null as string | null, label: 'Same as document model' }, ...options.value])
const icons = { ollama: Cpu, antigravity: Sparkles }

function apply(data: AdminSettings) {
  settings.value = data
  provider.value = data.provider
  freeDailyAi.value = data.plans.freeDailyAi
  proDailyAi.value = data.plans.proDailyAi
  selectProviderModels()
}

function selectProviderModels() {
  const info = current.value
  model.value = info?.model ?? info?.models[0]?.id ?? null
  chatModel.value = info?.chatModel && info.chatModel !== info.model ? info.chatModel : null
}

async function load(refresh = false) {
  refresh ? (detecting.value = true) : (loading.value = true)
  try {
    const data = await getAdminSettings(refresh)
    if (settings.value && refresh) { settings.value = { ...data, provider: provider.value }; if (!model.value) selectProviderModels() }
    else apply(data)
  } catch (cause) { toast.error(cause instanceof Error ? cause.message : 'Settings could not be loaded.')}
  finally { loading.value = false; detecting.value = false }
}

async function test(target: 'model' | 'chat') {
  const chosen = target === 'chat' ? (chatModel.value ?? model.value) : model.value
  if (!chosen) return
  testing.value = target
  try {
    const result = await testAiModel(provider.value, chosen)
    if (result.ok) toast.success(`Answered in ${result.seconds}s: ${result.message}`, `${chosen} is working`)
    else toast.error(result.message, `${chosen} test failed`)
  } catch (cause) { toast.fail(cause, 'The test failed.') }
  finally { testing.value = null }
}

async function save() {
  if (!model.value) { toast.error('Choose a document model first.'); return }
  if (freeDailyAi.value === undefined || proDailyAi.value === undefined || freeDailyAi.value > 100000 || proDailyAi.value > 100000) { toast.error('Enter a daily AI limit from 0 to 100000 for both plans (0 = unlimited).'); return }
  saving.value = true
  try {
    apply(await saveAdminSettings({ provider: provider.value, model: model.value, chatModel: chatModel.value, freeDailyAi: freeDailyAi.value, proDailyAi: proDailyAi.value }))
    toast.success('Settings saved. New AI requests use this configuration immediately.')
  } catch (cause) { toast.error(cause instanceof Error ? cause.message : 'Settings could not be saved.')}
  finally { saving.value = false }
}

watch(provider, (value, previous) => { if (previous && value !== previous) selectProviderModels() })
onMounted(() => load())
</script>

<template>
  <div v-if="loading" role="status" class="flex items-center justify-center gap-3 py-20 text-muted-foreground"><Loader2 class="size-5 animate-spin text-primary" /> Loading settings…</div>
  <div v-else class="space-y-7">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div><p class="eyebrow mb-2">Management</p><h1 class="page-heading">AI and plan settings</h1><p class="page-intro">Choose which AI powers Navi, CV tools and job matching, and set the daily AI limit for each plan.</p></div>
      <Button variant="outline" :disabled="detecting" @click="load(true)"><RefreshCw :class="['size-4', detecting ? 'animate-spin' : '']" /> Detect models</Button>
    </div>
    
    

    <Card>
      <CardHeader><CardTitle class="flex items-center gap-2"><Bot class="size-4 text-primary" /> AI provider</CardTitle><CardDescription class="mt-2">Detection runs live. A provider shows no models when its service is stopped or not signed in.</CardDescription></CardHeader>
      <CardContent class="space-y-6">
        <div class="grid gap-3 md:grid-cols-2" role="radiogroup" aria-label="AI provider">
          <button v-for="item in settings?.providers" :key="item.id" type="button" role="radio" :aria-checked="provider === item.id" :class="['flex cursor-pointer gap-3 rounded-xl border p-4 text-left transition-colors', provider === item.id ? 'border-primary bg-accent' : 'hover:bg-accent/50']" @click="provider = item.id">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-card text-primary"><component :is="icons[item.id]" class="size-4" /></span>
            <span class="min-w-0">
              <span class="block font-semibold">{{ item.label }}<span v-if="settings?.provider === item.id" class="ml-2 rounded-full bg-primary px-2 py-0.5 text-[11px] font-medium text-primary-foreground">Active</span></span>
              <span :class="['mt-1 block text-xs font-medium', item.available ? 'text-teal' : 'text-warning']">{{ item.available ? `${item.models.length} models detected` : 'Not detected' }}</span>
              <span v-if="!item.available" class="mt-1 block text-xs leading-5 text-muted-foreground">{{ item.hint }}</span>
            </span>
          </button>
        </div>

        <div class="grid gap-5 md:grid-cols-2">
          <div class="space-y-2">
            <Label>Document model</Label>
            <AppSelect v-model="model" :options="options" :disabled="!options.length" placeholder="No models detected" aria-label="Document model" />
            <p class="text-xs text-muted-foreground">CV writing, CV review and job shortlists.</p>
            <Button size="sm" variant="ghost" :disabled="!model || !!testing" @click="test('model')"><Loader2 v-if="testing === 'model'" class="size-4 animate-spin" /><PlugZap v-else class="size-4" /> Test</Button>
          </div>
          <div class="space-y-2">
            <Label>Chat model (Navi)</Label>
            <AppSelect v-model="chatModel" :options="chatOptions" :disabled="!options.length" aria-label="Chat model" />
            <p class="text-xs text-muted-foreground">Conversations and interview practice.</p>
            <Button size="sm" variant="ghost" :disabled="!model || !!testing" @click="test('chat')"><Loader2 v-if="testing === 'chat'" class="size-4 animate-spin" /><PlugZap v-else class="size-4" /> Test</Button>
          </div>
        </div>
        <p v-if="testing" role="status" class="text-sm text-muted-foreground">Sending a test prompt… {{ provider === 'antigravity' ? 'Antigravity usually answers within 5–15 seconds.' : 'A cold local model can take up to a minute.' }}</p>
        <p v-if="provider === 'antigravity'" class="rounded-xl border bg-background p-4 text-xs leading-6 text-muted-foreground">Requests run through the Antigravity CLI headless mode on this computer and count against the Google AI plan that is signed in. Thinking level is part of the model name (Low, Medium, High). Higher levels answer more slowly.</p>
      </CardContent>
    </Card>

    <Card>
      <CardHeader><CardTitle class="flex items-center gap-2"><Gauge class="size-4 text-primary" /> Daily AI limits</CardTitle><CardDescription class="mt-2">One request is one Navi message, CV creation, CV organisation, CV review or job search. Use 0 for unlimited. Administrators are never limited.</CardDescription></CardHeader>
      <CardContent class="grid gap-5 sm:grid-cols-2">
        <div class="space-y-2"><Label for="free-limit">Free plan</Label><DecimalInput id="free-limit" v-model="freeDailyAi" :decimals="0" min="0" max="100000" required /></div>
        <div class="space-y-2"><Label for="pro-limit">Pro plan</Label><DecimalInput id="pro-limit" v-model="proDailyAi" :decimals="0" min="0" max="100000" required /></div>
      </CardContent>
    </Card>

    <div class="flex justify-end"><Button variant="success" :disabled="saving || !model" @click="save"><Loader2 v-if="saving" class="size-4 animate-spin" /><Save v-else class="size-4" /> Save settings</Button></div>
  </div>
</template>
