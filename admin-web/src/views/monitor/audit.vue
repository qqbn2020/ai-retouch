<template>
  <div class="page">
    <div class="page-header">
      <h2>操作审计</h2>
      <el-button @click="load">刷新</el-button>
    </div>
    <el-form :inline="true" size="small" class="filters">
      <el-form-item label="模块"><el-input v-model="filters.module" clearable style="width: 150px" /></el-form-item>
      <el-form-item label="动作"><el-input v-model="filters.action" clearable style="width: 150px" /></el-form-item>
      <el-form-item label="用户ID"><el-input v-model="filters.user_id" clearable style="width: 120px" /></el-form-item>
      <el-form-item><el-button type="primary" @click="reload">查询</el-button></el-form-item>
    </el-form>
    <el-table :data="rows" v-loading="loading" size="small">
      <el-table-column prop="id" label="ID" width="70" />
      <el-table-column prop="module" label="模块" width="140" />
      <el-table-column prop="action" label="动作" width="120" />
      <el-table-column prop="user_id" label="操作人ID" width="110" />
      <el-table-column prop="target_type" label="目标类型" width="150" />
      <el-table-column prop="target_id" label="目标ID" width="90" />
      <el-table-column prop="ip" label="IP" width="140" />
      <el-table-column label="变更摘要" min-width="200">
        <template #default="{ row }">
          <el-button v-if="row.before || row.after" link type="primary" @click="show(row)">查看</el-button>
          <span v-else>-</span>
        </template>
      </el-table-column>
      <el-table-column prop="created_at" label="时间" width="170" />
    </el-table>
    <el-pagination style="margin-top: 14px; justify-content: flex-end" layout="total, prev, pager, next"
      :total="total" v-model:current-page="page" @current-change="load" />

    <el-dialog v-model="visible" title="变更详情" width="640px">
      <div class="kv"><b>变更前</b><pre>{{ JSON.stringify(current?.before, null, 2) }}</pre></div>
      <div class="kv"><b>变更后</b><pre>{{ JSON.stringify(current?.after, null, 2) }}</pre></div>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { auditApi } from '../../api'

const rows = ref<any[]>([])
const total = ref(0)
const page = ref(1)
const loading = ref(false)
const visible = ref(false)
const current = ref<any>(null)
const filters = reactive<Record<string, string>>({ module: '', action: '', user_id: '' })

function params() {
  const p: Record<string, any> = { page: page.value }
  Object.entries(filters).forEach(([k, v]) => { if (v) p[k] = v })
  return p
}

async function load() {
  loading.value = true
  try {
    const res: any = await auditApi.list(params())
    rows.value = res.data || []
    total.value = res.total || 0
  } finally { loading.value = false }
}

function reload() { page.value = 1; load() }
function show(row: any) { current.value = row; visible.value = true }

onMounted(load)
</script>

<style scoped>
.kv { margin-bottom: 12px; }
.kv pre { background: #f3f4f6; padding: 10px; max-height: 220px; overflow: auto; font-size: 12px; }
</style>
