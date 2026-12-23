<template>
  <div class="page">
    <div class="page-header">
      <h2>任务监控</h2>
      <div>
        <el-button @click="load">刷新</el-button>
        <el-button type="primary" @click="exportCsv">导出 CSV</el-button>
      </div>
    </div>

    <el-form :inline="true" size="small" class="filters">
      <el-form-item label="任务号"><el-input v-model="filters.task_no" placeholder="模糊匹配" clearable style="width: 180px" /></el-form-item>
      <el-form-item label="状态">
        <el-select v-model="filters.status" clearable placeholder="全部" style="width: 140px">
          <el-option v-for="s in statuses" :key="s" :label="s" :value="s" />
        </el-select>
      </el-form-item>
      <el-form-item label="能力"><el-input v-model="filters.capability" clearable style="width: 150px" /></el-form-item>
      <el-form-item label="供应商ID"><el-input v-model="filters.provider_id" clearable style="width: 120px" /></el-form-item>
      <el-form-item label="批次ID"><el-input v-model="filters.batch_id" clearable style="width: 120px" /></el-form-item>
      <el-form-item><el-button type="primary" @click="reload">查询</el-button></el-form-item>
    </el-form>

    <el-table :data="rows" v-loading="loading" size="small">
      <el-table-column prop="id" label="ID" width="70" />
      <el-table-column prop="task_no" label="任务号" width="200" show-overflow-tooltip />
      <el-table-column prop="capability_code" label="能力" width="140" />
      <el-table-column prop="status" label="状态" width="110">
        <template #default="{ row }"><el-tag :type="tagType(row.status)" size="small">{{ row.status }}</el-tag></template>
      </el-table-column>
      <el-table-column label="供应商" width="140">
        <template #default="{ row }">{{ row.provider?.name || row.ai_provider_id || '-' }}</template>
      </el-table-column>
      <el-table-column prop="model_id" label="模型" width="140" show-overflow-tooltip />
      <el-table-column prop="cost" label="成本" width="90" />
      <el-table-column prop="duration_ms" label="耗时(ms)" width="100" />
      <el-table-column prop="retry_count" label="重试" width="70" />
      <el-table-column prop="error_message" label="失败原因" min-width="180" show-overflow-tooltip />
      <el-table-column prop="created_at" label="创建时间" width="170" />
      <el-table-column label="操作" width="150" fixed="right">
        <template #default="{ row }">
          <el-button link type="primary" :disabled="!['failed', 'cancelled'].includes(row.status)" @click="retry(row)">重试</el-button>
          <el-button link type="primary" @click="replay(row)">重放</el-button>
        </template>
      </el-table-column>
    </el-table>
    <el-pagination style="margin-top: 14px; justify-content: flex-end" layout="total, prev, pager, next"
      :total="total" v-model:current-page="page" @current-change="load" />
  </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import http from '../../api/request'
import { taskApi } from '../../api'

const statuses = ['created', 'queued', 'dispatching', 'processing', 'retrying', 'succeeded', 'failed', 'cancelled']
const rows = ref<any[]>([])
const total = ref(0)
const page = ref(1)
const loading = ref(false)
const filters = reactive<Record<string, string>>({ task_no: '', status: '', capability: '', provider_id: '', batch_id: '' })

function params(extra: Record<string, any> = {}) {
  const p: Record<string, any> = { page: page.value, ...extra }
  Object.entries(filters).forEach(([k, v]) => { if (v) p[k] = v })
  return p
}

async function load() {
  loading.value = true
  try {
    const res: any = await taskApi.list(params())
    rows.value = res.data || []
    total.value = res.total || 0
  } finally { loading.value = false }
}

function reload() { page.value = 1; load() }

function tagType(status: string) {
  return ({ succeeded: 'success', failed: 'danger', cancelled: 'info', processing: 'primary' } as Record<string, string>)[status] || 'warning'
}

async function retry(row: any) {
  await ElMessageBox.confirm(`确认重试任务 ${row.task_no}？`, '提示', { type: 'warning' })
  await taskApi.retry(row.id)
  ElMessage.success('已重新入队')
  load()
}

async function replay(row: any) {
  await ElMessageBox.confirm(`确认按原参数重放任务 ${row.task_no}？将生成新任务。`, '提示', { type: 'warning' })
  await taskApi.replay(row.id)
  ElMessage.success('已创建重放任务')
  load()
}

async function exportCsv() {
  const blob: any = await http.get('/admin/tasks/export', { params: params({ page: undefined }), responseType: 'blob' })
  const url = URL.createObjectURL(blob instanceof Blob ? blob : new Blob([blob]))
  const a = document.createElement('a')
  a.href = url
  a.download = `tasks_${new Date().toISOString().slice(0, 10)}.csv`
  a.click()
  URL.revokeObjectURL(url)
}

onMounted(load)
</script>
