<template>
  <div class="page">
    <div class="page-header">
      <h2>运营看板</h2>
      <div class="toolbar">
        <el-radio-group v-model="hours" @change="load">
          <el-radio-button :value="1">近 1 小时</el-radio-button>
          <el-radio-button :value="24">近 24 小时</el-radio-button>
          <el-radio-button :value="168">近 7 天</el-radio-button>
        </el-radio-group>
        <el-button @click="load">刷新</el-button>
      </div>
    </div>

    <div class="stat-grid" v-if="data">
      <el-card class="stat-card"><div class="label">修图任务总数</div><div class="value">{{ data.tasks.total }}</div></el-card>
      <el-card class="stat-card"><div class="label">成功率</div><div class="value">{{ (data.tasks.success_rate * 100).toFixed(1) }}%</div></el-card>
      <el-card class="stat-card"><div class="label">平均耗时</div><div class="value">{{ data.tasks.avg_duration_ms }} ms</div></el-card>
      <el-card class="stat-card"><div class="label">AI 成本</div><div class="value">¥{{ data.tasks.ai_cost }}</div></el-card>
      <el-card class="stat-card"><div class="label">客户收入</div><div class="value">¥{{ data.tasks.revenue }}</div></el-card>
      <el-card class="stat-card"><div class="label">失败任务</div><div class="value">{{ data.tasks.failed }}</div></el-card>
      <el-card class="stat-card"><div class="label">批次数</div><div class="value">{{ data.batches.total }}</div></el-card>
      <el-card class="stat-card"><div class="label">异常供应商</div><div class="value">{{ data.unhealthy_providers }}</div></el-card>
    </div>

    <el-card header="AI 供应商健康度">
      <el-table :data="data?.providers || []" size="small">
        <el-table-column prop="name" label="供应商" />
        <el-table-column prop="code" label="编码" />
        <el-table-column prop="health_status" label="健康状态">
          <template #default="{ row }">
            <el-tag :type="row.health_status === 'healthy' ? 'success' : row.health_status === 'unhealthy' ? 'danger' : 'info'">
              {{ row.health_status }}
            </el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="last_health_check_at" label="最近探活" />
      </el-table>
    </el-card>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { monitorApi } from '../api'

const hours = ref(24)
const data = ref<any>(null)

async function load() {
  data.value = await monitorApi.dashboard(hours.value)
}
onMounted(load)
</script>
