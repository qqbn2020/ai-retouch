<template>
  <div class="page">
    <div class="page-header"><h2>内容审核</h2></div>
    <el-row :gutter="12" class="stats">
      <el-col :span="4" v-for="s in statCards" :key="s.label">
        <el-card shadow="never"><div class="label">{{ s.label }}</div><div class="value">{{ stats[s.key] ?? 0 }}</div></el-card>
      </el-col>
    </el-row>

    <el-tabs v-model="tab">
      <el-tab-pane label="审核记录" name="records">
        <div class="toolbar">
          <el-select v-model="decisionFilter" clearable placeholder="决策" style="width: 140px" @change="loadRecords">
            <el-option label="放行" value="pass" /><el-option label="待复核" value="review" /><el-option label="拦截" value="reject" />
          </el-select>
          <el-button size="small" @click="loadRecords">刷新</el-button>
          <el-button size="small" @click="checkDialog = true">手动审核</el-button>
        </div>
        <el-table :data="records" size="small">
          <el-table-column prop="id" label="ID" width="60" />
          <el-table-column prop="source" label="来源" width="130" />
          <el-table-column prop="subject" label="对象" show-overflow-tooltip />
          <el-table-column prop="decision" label="决策" width="90">
            <template #default="{ row }"><el-tag :type="tagType(row.decision)">{{ row.decision }}</el-tag></template>
          </el-table-column>
          <el-table-column label="命中标签"><template #default="{ row }"><span class="labels">{{ (row.labels || []).join(', ') }}</span></template></el-table-column>
          <el-table-column prop="mode" label="模式" width="110" />
          <el-table-column prop="status" label="处理状态" width="110" />
          <el-table-column label="操作" width="150">
            <template #default="{ row }">
              <template v-if="row.status === 'pending_handled'">
                <el-button link type="primary" @click="handle(row, 'approve')">放行</el-button>
                <el-button link type="danger" @click="handle(row, 'reject')">维持拦截</el-button>
              </template>
            </template>
          </el-table-column>
        </el-table>
      </el-tab-pane>

      <el-tab-pane label="审核配置" name="configs">
        <el-table :data="configs" size="small">
          <el-table-column prop="id" label="ID" width="60" />
          <el-table-column prop="tenant_id" label="租户" width="90"><template #default="{ row }">{{ row.tenant_id ?? '全局默认' }}</template></el-table-column>
          <el-table-column prop="enabled" label="启用" width="80" />
          <el-table-column prop="mode" label="模式" width="120" />
          <el-table-column prop="provider" label="服务商" />
          <el-table-column prop="endpoint" label="Endpoint" show-overflow-tooltip />
          <el-table-column prop="failure_action" label="失败兜底" width="100" />
          <el-table-column label="操作" width="90"><template #default="{ row }"><el-button link type="primary" @click="editConfig(row)">编辑</el-button></template></el-table-column>
        </el-table>
        <el-button size="small" style="margin-top: 12px" @click="configDialog = true">新增租户级配置</el-button>
      </el-tab-pane>
    </el-tabs>

    <el-dialog v-model="configDialog" :title="configForm.id ? '编辑审核配置' : '新增租户级配置'" width="560px">
      <el-form :model="configForm" label-width="120px">
        <el-form-item v-if="!configForm.id" label="租户 ID" required><el-input-number v-model="configForm.tenant_id" :min="1" /></el-form-item>
        <el-form-item label="启用"><el-switch v-model="configForm.enabled" /></el-form-item>
        <el-form-item label="审核模式"><el-select v-model="configForm.mode"><el-option label="本地规则" value="local" /><el-option label="第三方 API" value="third_party" /><el-option label="本地+第三方" value="both" /></el-select></el-form-item>
        <el-form-item label="服务商编码"><el-input v-model="configForm.provider" /></el-form-item>
        <el-form-item label="Endpoint"><el-input v-model="configForm.endpoint" /></el-form-item>
        <el-form-item label="鉴权方式"><el-select v-model="configForm.auth_type"><el-option label="API Key" value="api_key" /><el-option label="Bearer" value="bearer" /><el-option label="无" value="none" /></el-select></el-form-item>
        <el-form-item label="密钥（覆盖）"><el-input v-model="configForm.credentials" type="password" show-password placeholder="留空不修改" /></el-form-item>
        <el-form-item label="本地规则 JSON"><el-input v-model="configForm.rulesJson" type="textarea" :rows="5" /></el-form-item>
        <el-form-item label="请求模板 JSON"><el-input v-model="configForm.requestJson" type="textarea" :rows="3" /></el-form-item>
        <el-form-item label="响应映射 JSON"><el-input v-model="configForm.mappingJson" type="textarea" :rows="4" /></el-form-item>
        <el-form-item label="失败兜底"><el-select v-model="configForm.failure_action"><el-option label="转人工" value="review" /><el-option label="放行" value="pass" /><el-option label="拦截" value="reject" /></el-select></el-form-item>
      </el-form>
      <template #footer><el-button @click="configDialog = false">取消</el-button><el-button type="primary" @click="saveConfig">保存</el-button></template>
    </el-dialog>

    <el-dialog v-model="checkDialog" title="手动审核抽查" width="520px">
      <el-form :model="checkForm" label-width="100px">
        <el-form-item label="图片路径/URL" required><el-input v-model="checkForm.subject" /></el-form-item>
        <el-form-item label="备注"><el-input v-model="checkForm.note" /></el-form-item>
      </el-form>
      <pre class="json" v-if="checkResult">{{ JSON.stringify(checkResult, null, 2) }}</pre>
      <template #footer><el-button @click="checkDialog = false">关闭</el-button><el-button type="primary" @click="runCheck">执行审核</el-button></template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { ElMessage } from 'element-plus'
import { moderationApi } from '../../api'

const tab = ref('records')
const records = ref<any[]>([])
const configs = ref<any[]>([])
const stats = ref<any>({})
const decisionFilter = ref('')
const configDialog = ref(false)
const checkDialog = ref(false)
const checkResult = ref<any>(null)
const configForm = reactive<any>({})
const checkForm = reactive<any>({})
const statCards = [
  { label: '近 7 天总数', key: 'total' }, { label: '放行', key: 'pass' },
  { label: '待复核', key: 'review' }, { label: '拦截', key: 'reject' }, { label: '待处理', key: 'pending_handled' },
]

async function loadRecords() { records.value = ((await moderationApi.records({ decision: decisionFilter.value || undefined })) as any).data || [] }
async function loadConfigs() { configs.value = ((await moderationApi.configs()) as any).data || [] }
async function loadStats() { stats.value = ((await moderationApi.stats()) as any).data || {} }
function loadAll() { loadRecords(); loadConfigs(); loadStats() }
function tagType(d: string) { return d === 'reject' ? 'danger' : d === 'review' ? 'warning' : 'success' }

async function handle(row: any, action: string) {
  await moderationApi.handle(row.id, { action, note: '运营后台人工复核' })
  ElMessage.success('复核完成'); loadAll()
}
function editConfig(row: any) {
  Object.assign(configForm, {
    id: row.id, tenant_id: row.tenant_id, enabled: row.enabled, mode: row.mode,
    provider: row.provider, endpoint: row.endpoint, auth_type: row.auth_type,
    credentials: '', failure_action: row.failure_action,
    rulesJson: JSON.stringify(row.rules || {}, null, 2),
    requestJson: JSON.stringify(row.request_template || {}, null, 2),
    mappingJson: JSON.stringify(row.response_mapping || {}, null, 2),
  })
  configDialog.value = true
}
async function saveConfig() {
  const payload: any = {
    enabled: configForm.enabled, mode: configForm.mode, provider: configForm.provider,
    endpoint: configForm.endpoint, auth_type: configForm.auth_type, failure_action: configForm.failure_action,
    rules: JSON.parse(configForm.rulesJson || '{}'),
    request_template: JSON.parse(configForm.requestJson || '{}'),
    response_mapping: JSON.parse(configForm.mappingJson || '{}'),
  }
  if (configForm.credentials) payload.credentials = configForm.credentials
  if (!configForm.id) payload.tenant_id = configForm.tenant_id
  if (configForm.id) await moderationApi.updateConfig(configForm.id, payload)
  else await moderationApi.createConfig(payload)
  ElMessage.success('审核配置已保存'); configDialog.value = false; loadAll()
}
async function runCheck() {
  const res: any = await moderationApi.check(checkForm)
  checkResult.value = res.data
  ElMessage.success('审核完成'); loadAll()
}

onMounted(loadAll)
</script>

<style scoped>
.page { background: #fff; padding: 20px; min-height: 100%; }
.page-header h2 { margin: 0 0 16px; font-size: 18px; }
.stats { margin-bottom: 16px; }
.label { color: #6b7280; font-size: 12px; }
.value { font-size: 22px; font-weight: 600; }
.toolbar { margin-bottom: 12px; display: flex; gap: 8px; }
.labels { font-size: 12px; color: #9ca3af; }
.json { background: #f3f4f6; padding: 12px; border-radius: 6px; font-size: 12px; max-height: 240px; overflow: auto; }
</style>
