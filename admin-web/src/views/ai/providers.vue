<template>
  <div class="page">
    <div class="page-header">
      <h2>AI 供应商配置</h2>
      <el-button type="primary" @click="openCreate">新增供应商</el-button>
    </div>

    <el-table :data="providers" v-loading="loading" size="small">
      <el-table-column prop="id" label="ID" width="60" />
      <el-table-column prop="name" label="名称" />
      <el-table-column prop="code" label="编码" />
      <el-table-column prop="endpoint" label="Endpoint" show-overflow-tooltip />
      <el-table-column prop="auth_type" label="鉴权" width="90" />
      <el-table-column prop="priority" label="优先级" width="80" />
      <el-table-column prop="rate_limit_per_minute" label="QPS/分" width="90" />
      <el-table-column prop="concurrency_limit" label="并发" width="70" />
      <el-table-column prop="health_status" label="健康" width="100">
        <template #default="{ row }">
          <el-tag :type="row.health_status === 'healthy' ? 'success' : row.health_status === 'unhealthy' ? 'danger' : 'info'">
            {{ row.health_status || '未检测' }}
          </el-tag>
        </template>
      </el-table-column>
      <el-table-column label="凭证（脱敏）">
        <template #default="{ row }">
          <code>{{ JSON.stringify(row.credentials) }}</code>
        </template>
      </el-table-column>
      <el-table-column label="操作" width="220">
        <template #default="{ row }">
          <el-button link type="primary" @click="testHealth(row)">探活</el-button>
          <el-button link @click="openEdit(row)">编辑</el-button>
          <el-button link type="danger" @click="remove(row)">删除</el-button>
        </template>
      </el-table-column>
    </el-table>

    <el-dialog v-model="dialog" :title="editing ? '编辑供应商' : '新增供应商'" width="600px">
      <el-form :model="form" label-width="120px">
        <el-form-item label="名称" required><el-input v-model="form.name" /></el-form-item>
        <el-form-item label="编码" required><el-input v-model="form.code" :disabled="!!editing" placeholder="需与适配器注册 key 一致" /></el-form-item>
        <el-form-item label="Endpoint" required><el-input v-model="form.endpoint" placeholder="https://api.vendor.com/v1" /></el-form-item>
        <el-form-item label="鉴权方式">
          <el-select v-model="form.auth_type">
            <el-option label="API Key" value="api_key" />
            <el-option label="Bearer" value="bearer" />
            <el-option label="OAuth2" value="oauth2" />
          </el-select>
        </el-form-item>
        <el-form-item label="凭证 JSON">
          <el-input v-model="form.credentialsJson" type="textarea" :rows="3" placeholder='{"api_key":"sk-xxxx"}' />
          <div class="tip">留空表示不修改已有凭证；密钥加密入库，永不回显明文。</div>
        </el-form-item>
        <el-form-item label="环境">
          <el-select v-model="form.env">
            <el-option label="生产" value="production" />
            <el-option label="测试" value="sandbox" />
          </el-select>
        </el-form-item>
        <el-form-item label="状态">
          <el-select v-model="form.status">
            <el-option label="启用" value="active" />
            <el-option label="停用" value="inactive" />
          </el-select>
        </el-form-item>
        <el-row :gutter="10">
          <el-col :span="6"><el-form-item label="优先级"><el-input-number v-model="form.priority" :min="0" /></el-form-item></el-col>
          <el-col :span="6"><el-form-item label="超时(s)"><el-input-number v-model="form.timeout_seconds" :min="1" /></el-form-item></el-col>
          <el-col :span="6"><el-form-item label="重试"><el-input-number v-model="form.retry_times" :min="0" /></el-form-item></el-col>
          <el-col :span="6"><el-form-item label="限流/分"><el-input-number v-model="form.rate_limit_per_minute" :min="1" /></el-form-item></el-col>
        </el-row>
        <el-row :gutter="10">
          <el-col :span="12"><el-form-item label="并发上限"><el-input-number v-model="form.concurrency_limit" :min="0" /></el-form-item></el-col>
          <el-col :span="12"><el-form-item label="熔断阈值"><el-input-number v-model="form.circuit_breaker_threshold" :min="1" /></el-form-item></el-col>
        </el-row>
      </el-form>
      <template #footer>
        <el-button @click="dialog = false">取消</el-button>
        <el-button type="primary" :loading="saving" @click="save">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { aiApi } from '../../api'

const providers = ref<any[]>([])
const loading = ref(false)
const dialog = ref(false)
const editing = ref<any>(null)
const saving = ref(false)
const form = reactive<any>({})

const defaults = () => ({
  name: '', code: '', endpoint: '', auth_type: 'api_key', credentialsJson: '',
  env: 'production', status: 'active', priority: 10, timeout_seconds: 30,
  retry_times: 2, rate_limit_per_minute: 60, concurrency_limit: 0, circuit_breaker_threshold: 5,
})

async function load() {
  loading.value = true
  try {
    const res: any = await aiApi.providers()
    providers.value = res.data || []
  } finally {
    loading.value = false
  }
}

function openCreate() {
  editing.value = null
  Object.assign(form, defaults())
  dialog.value = true
}

function openEdit(row: any) {
  editing.value = row
  Object.assign(form, { ...defaults(), ...row, credentialsJson: '' })
  dialog.value = true
}

async function save() {
  saving.value = true
  try {
    const payload: any = { ...form }
    delete payload.credentialsJson
    if (form.credentialsJson.trim()) {
      payload.credentials = JSON.parse(form.credentialsJson)
    }
    if (editing.value) {
      delete payload.code
      await aiApi.updateProvider(editing.value.id, payload)
    } else {
      await aiApi.createProvider(payload)
    }
    ElMessage.success('已保存')
    dialog.value = false
    load()
  } catch (e: any) {
    ElMessage.error(e?.message || '保存失败，请检查凭证 JSON 格式')
  } finally {
    saving.value = false
  }
}

async function testHealth(row: any) {
  const res: any = await aiApi.healthCheck(row.id)
  res.healthy ? ElMessage.success('连通正常') : ElMessage.error(res.message || '连通失败')
  load()
}

async function remove(row: any) {
  await ElMessageBox.confirm(`确认删除供应商 ${row.name}？`, '提示', { type: 'warning' })
  await aiApi.deleteProvider(row.id)
  ElMessage.success('已删除')
  load()
}

onMounted(load)
</script>

<style scoped>
.tip { color: #9ca3af; font-size: 12px; }
code { font-size: 12px; color: #4b5563; }
</style>
