<template>
  <div class="page">
    <div class="page-header">
      <h2>开放平台客户端与 Webhook</h2>
      <div class="toolbar">
        <el-button type="primary" @click="clientDialog = true">创建 AK/SK</el-button>
        <el-button @click="webhookDialog = true">新增 Webhook</el-button>
      </div>
    </div>

    <el-card header="API 客户端">
      <el-table :data="clients" size="small">
        <el-table-column prop="id" label="ID" width="60" />
        <el-table-column prop="name" label="名称" />
        <el-table-column prop="app_key" label="App Key" />
        <el-table-column prop="scopes" label="Scopes">
          <template #default="{ row }">{{ (row.scopes || []).join(', ') }}</template>
        </el-table-column>
        <el-table-column prop="status" label="状态" width="90" />
        <el-table-column label="操作" width="90">
          <template #default="{ row }">
            <el-button link @click="toggle(row)">{{ row.status === 'active' ? '停用' : '启用' }}</el-button>
          </template>
        </el-table-column>
      </el-table>
    </el-card>

    <el-card header="Webhook 订阅" style="margin-top: 16px">
      <el-table :data="webhooks" size="small">
        <el-table-column prop="id" label="ID" width="60" />
        <el-table-column prop="name" label="名称" />
        <el-table-column prop="url" label="回调地址" show-overflow-tooltip />
        <el-table-column prop="events" label="事件">
          <template #default="{ row }">{{ (row.events || []).join(', ') }}</template>
        </el-table-column>
        <el-table-column prop="status" label="状态" width="90" />
        <el-table-column label="投递记录" width="90">
          <template #default="{ row }">
            <el-button link type="primary" @click="showDeliveries(row)">查看</el-button>
          </template>
        </el-table-column>
      </el-table>
    </el-card>

    <el-dialog v-model="clientDialog" title="创建 API 客户端" width="480px">
      <el-form :model="clientForm" label-width="100px">
        <el-form-item label="名称"><el-input v-model="clientForm.name" /></el-form-item>
        <el-form-item label="Scopes">
          <el-select v-model="clientForm.scopes" multiple>
            <el-option label="task.create" value="task.create" />
            <el-option label="task.read" value="task.read" />
            <el-option label="*" value="*" />
          </el-select>
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="clientDialog = false">取消</el-button>
        <el-button type="primary" @click="saveClient">创建</el-button>
      </template>
    </el-dialog>

    <el-dialog v-model="webhookDialog" title="新增 Webhook" width="480px">
      <el-form :model="webhookForm" label-width="100px">
        <el-form-item label="名称"><el-input v-model="webhookForm.name" /></el-form-item>
        <el-form-item label="回调 URL"><el-input v-model="webhookForm.url" /></el-form-item>
        <el-form-item label="验签密钥"><el-input v-model="webhookForm.secret" /></el-form-item>
        <el-form-item label="订阅事件">
          <el-select v-model="webhookForm.events" multiple>
            <el-option v-for="e in events" :key="e" :label="e" :value="e" />
          </el-select>
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="webhookDialog = false">取消</el-button>
        <el-button type="primary" @click="saveWebhook">创建</el-button>
      </template>
    </el-dialog>

    <el-dialog v-model="deliveryDialog" title="投递记录" width="800px">
      <el-table :data="deliveries" size="small">
        <el-table-column prop="event" label="事件" />
        <el-table-column prop="status" label="状态" width="90" />
        <el-table-column prop="response_code" label="HTTP" width="80" />
        <el-table-column prop="attempts" label="尝试次数" width="90" />
        <el-table-column prop="error" label="错误" show-overflow-tooltip />
        <el-table-column prop="created_at" label="时间" width="170" />
      </el-table>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { ElMessage } from 'element-plus'
import { openApi } from '../../api'

const clients = ref<any[]>([])
const webhooks = ref<any[]>([])
const deliveries = ref<any[]>([])
const clientDialog = ref(false)
const webhookDialog = ref(false)
const deliveryDialog = ref(false)
const clientForm = reactive<any>({ name: '', scopes: ['task.create', 'task.read'] })
const webhookForm = reactive<any>({ name: '', url: '', secret: '', events: [] })
const events = ['batch.completed', 'payment.succeeded', 'quota.low', 'monitor.alert']

async function load() {
  const [c, w] = await Promise.all([openApi.clients(), openApi.webhooks()])
  clients.value = (c as any).data || []
  webhooks.value = (w as any).data || []
}

async function saveClient() {
  const res: any = await openApi.createClient(clientForm)
  ElMessage.success(`已创建，App Secret（仅显示一次）：${res.app_secret || res.data?.app_secret || ''}`)
  clientDialog.value = false
  load()
}

async function toggle(row: any) {
  await openApi.toggleClient(row.id)
  load()
}

async function saveWebhook() {
  await openApi.createWebhook(webhookForm)
  ElMessage.success('已创建')
  webhookDialog.value = false
  load()
}

async function showDeliveries(row: any) {
  const res: any = await openApi.deliveries(row.id)
  deliveries.value = res.data || []
  deliveryDialog.value = true
}

onMounted(load)
</script>
