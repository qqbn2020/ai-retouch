<template>
  <div class="page">
    <div class="page-header">
      <h2>真实供应商协议配置</h2>
      <el-button @click="loadTemplate">载入协议模板</el-button>
    </div>

    <el-alert type="info" :closable="false" show-icon style="margin-bottom: 16px"
      title="配置驱动接入"
      description="未编写专用适配器的供应商，由通用 HTTP 适配器按此协议配置调用第三方 API。密钥在「AI 供应商」页加密录入，此处不存放明文。详见 docs/M6-真实供应商接入指南.md。" />

    <el-row :gutter="16">
      <el-col :span="7">
        <el-card shadow="never">
          <template #header>供应商</template>
          <el-radio-group v-model="selected" style="width: 100%" @change="onSelect">
            <div v-for="p in providers" :key="p.id" class="provider-item">
              <el-radio :value="p.id">
                {{ p.name }}
                <el-tag size="small" :type="p.protocol_config ? 'success' : 'info'">
                  {{ p.protocol_config ? '已配置' : '未配置' }}
                </el-tag>
              </el-radio>
              <div class="code">{{ p.code }} · {{ p.endpoint }}</div>
            </div>
          </el-radio-group>
        </el-card>
      </el-col>
      <el-col :span="17">
        <el-card shadow="never" v-loading="loading">
          <template #header>
            <span>protocol_config（JSON）</span>
            <el-button style="float: right" type="primary" size="small" :loading="saving" :disabled="!selected" @click="save">保存配置</el-button>
          </template>
          <el-input v-model="configJson" type="textarea" :rows="20" spellcheck="false" placeholder="{}" />
          <div class="tip">
            支持 mode(sync/async)、auth、headers、submit/query/health 的 method/path/body 与响应取值路径、status_map。
            <code v-pre>占位符：{{ image_url }}、{{ capability }}、{{ model_id }}、{{ params }}、{{ idempotency_key }}、{{ task_id }}</code>
          </div>
          <div v-if="jsonError" class="err">{{ jsonError }}</div>
          <el-button v-if="selected" style="margin-top: 12px" @click="testHealth">连通性测试</el-button>
        </el-card>
      </el-col>
    </el-row>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { ElMessage } from 'element-plus'
import { aiApi } from '../../api'

const providers = ref<any[]>([])
const selected = ref<number | null>(null)
const configJson = ref('{}')
const jsonError = ref('')
const loading = ref(false)
const saving = ref(false)

async function load() {
  const res: any = await aiApi.providers()
  providers.value = res.data || []
  if (selected.value) await onSelect()
}

async function onSelect() {
  if (!selected.value) return
  loading.value = true
  try {
    const res: any = await aiApi.showProvider(selected.value)
    configJson.value = JSON.stringify(res.data?.protocol_config || {}, null, 2)
    jsonError.value = ''
  } finally {
    loading.value = false
  }
}

async function loadTemplate() {
  const res: any = await aiApi.protocolTemplate()
  configJson.value = JSON.stringify(res.data || {}, null, 2)
  jsonError.value = ''
  ElMessage.success('已载入协议模板，请按厂商文档修改后保存到指定供应商')
}

function parse(): any | null {
  try {
    const v = JSON.parse(configJson.value)
    jsonError.value = ''
    return v
  } catch (e: any) {
    jsonError.value = 'JSON 格式错误：' + e.message
    return null
  }
}

async function save() {
  if (!selected.value) return
  const config = parse()
  if (!config) return
  saving.value = true
  try {
    await aiApi.updateProvider(selected.value, { protocol_config: config })
    ElMessage.success('协议配置已保存')
    await load()
  } finally {
    saving.value = false
  }
}

async function testHealth() {
  if (!selected.value) return
  try {
    const res: any = await aiApi.healthCheck(selected.value)
    ElMessage[res.healthy ? 'success' : 'error'](res.message || '探活完成')
    await load()
  } catch { /* 拦截器已提示 */ }
}

onMounted(load)
</script>

<style scoped>
.page { background: #fff; padding: 20px; min-height: 100%; }
.page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; }
.page-header h2 { margin: 0; font-size: 18px; }
.provider-item { padding: 8px 0; border-bottom: 1px solid #f3f4f6; }
.code { font-size: 12px; color: #9ca3af; padding-left: 24px; word-break: break-all; }
.tip { margin-top: 10px; color: #6b7280; font-size: 12px; line-height: 1.6; }
.err { margin-top: 8px; color: #dc2626; font-size: 13px; }
</style>
