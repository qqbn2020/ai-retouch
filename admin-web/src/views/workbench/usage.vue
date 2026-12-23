<template>
  <div class="page">
    <div class="page-header">
      <h2>用量与成本</h2>
      <div>
        <el-select v-model="days" size="small" style="width: 130px" @change="load">
          <el-option :value="7" label="近 7 天" />
          <el-option :value="30" label="近 30 天" />
          <el-option :value="90" label="近 90 天" />
        </el-select>
        <el-button @click="load">刷新</el-button>
      </div>
    </div>

    <el-row :gutter="12" class="cards">
      <el-col :span="6"><el-card><div class="label">套餐额度</div><div class="value">{{ data?.quota?.total ?? '-' }}</div></el-card></el-col>
      <el-col :span="6"><el-card><div class="label">已用 / 剩余</div><div class="value">{{ data?.quota?.used ?? 0 }} / {{ data?.quota?.remaining ?? '不限' }}</div></el-card></el-col>
      <el-col :span="6"><el-card><div class="label">调用次数（成功）</div><div class="value">{{ data?.totals?.calls ?? 0 }}（{{ data?.totals?.success_calls ?? 0 }}）</div></el-card></el-col>
      <el-col :span="6"><el-card><div class="label">AI 成本</div><div class="value">¥ {{ data?.totals?.cost ?? 0 }}</div></el-card></el-col>
    </el-row>

    <el-row :gutter="12">
      <el-col :span="12">
        <h3>按能力统计</h3>
        <el-table :data="data?.by_capability || []" size="small">
          <el-table-column prop="capability_code" label="能力" />
          <el-table-column prop="calls" label="调用次数" width="110" />
          <el-table-column prop="cost" label="成本" width="110" />
        </el-table>
      </el-col>
      <el-col :span="12">
        <h3>按门店统计</h3>
        <el-table :data="data?.by_store || []" size="small">
          <el-table-column prop="store_id" label="门店ID" />
          <el-table-column prop="calls" label="调用次数" width="110" />
          <el-table-column prop="cost" label="成本" width="110" />
        </el-table>
      </el-col>
    </el-row>

    <h3>每日趋势</h3>
    <el-table :data="data?.by_day || []" size="small">
      <el-table-column prop="stat_date" label="日期" />
      <el-table-column prop="calls" label="调用次数" />
      <el-table-column prop="cost" label="成本" />
    </el-table>

    <h3>最近消耗明细</h3>
    <el-table :data="data?.recent || []" size="small">
      <el-table-column prop="id" label="ID" width="70" />
      <el-table-column prop="capability_code" label="能力" />
      <el-table-column prop="cost" label="成本" width="110" />
      <el-table-column prop="charge" label="计费" width="110" />
      <el-table-column prop="duration_ms" label="耗时(ms)" width="110" />
      <el-table-column prop="success" label="成功" width="80" />
      <el-table-column prop="created_at" label="时间" width="180" />
    </el-table>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { usageApi } from '../../api'

const days = ref(30)
const data = ref<any>(null)

async function load() {
  data.value = await usageApi.summary(days.value)
}

onMounted(load)
</script>

<style scoped>
.cards { margin-bottom: 16px; }
.label { color: #6b7280; font-size: 13px; }
.value { font-size: 22px; font-weight: 600; margin-top: 6px; }
h3 { margin: 18px 0 8px; font-size: 15px; }
</style>
