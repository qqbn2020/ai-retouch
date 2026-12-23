<template>
  <div class="page">
    <div class="page-header">
      <h2>告警与通知</h2>
      <el-button @click="check">立即检查阈值</el-button>
    </div>
    <el-table :data="rows" v-loading="loading" size="small">
      <el-table-column prop="id" label="ID" width="70" />
      <el-table-column prop="type" label="类型" width="150" />
      <el-table-column prop="title" label="标题" />
      <el-table-column prop="content" label="内容" show-overflow-tooltip />
      <el-table-column prop="status" label="状态" width="90" />
      <el-table-column prop="created_at" label="时间" width="170" />
    </el-table>
    <el-pagination
      style="margin-top: 14px; justify-content: flex-end"
      layout="total, prev, pager, next"
      :total="total"
      v-model:current-page="page"
      @current-change="load"
    />
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { ElMessage } from 'element-plus'
import { monitorApi } from '../../api'

const rows = ref<any[]>([])
const total = ref(0)
const page = ref(1)
const loading = ref(false)

async function load() {
  loading.value = true
  try {
    const res: any = await monitorApi.alerts({ page: page.value })
    rows.value = res.data || []
    total.value = res.total || 0
  } finally { loading.value = false }
}

async function check() {
  const res: any = await monitorApi.checkAlerts()
  ElMessage.success(res.triggered?.length ? `触发 ${res.triggered.length} 项告警` : '各项指标正常')
  load()
}

onMounted(load)
</script>
