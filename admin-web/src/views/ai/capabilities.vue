<template>
  <div class="page">
    <div class="page-header"><h2>AI 能力字典</h2><el-button @click="load">刷新</el-button></div>
    <el-table :data="capabilities" v-loading="loading" size="small">
      <el-table-column prop="code" label="编码" width="180" />
      <el-table-column prop="name" label="名称" width="140" />
      <el-table-column prop="category" label="分类" width="90" />
      <el-table-column prop="status" label="状态" width="80" />
      <el-table-column label="默认参数">
        <template #default="{ row }"><code>{{ JSON.stringify(row.default_params || {}) }}</code></template>
      </el-table-column>
    </el-table>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { aiApi } from '../../api'

const capabilities = ref<any[]>([])
const loading = ref(false)

async function load() {
  loading.value = true
  try {
    const res: any = await aiApi.capabilities()
    capabilities.value = res.data || []
  } finally { loading.value = false }
}
onMounted(load)
</script>
