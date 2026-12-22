<script setup lang="ts">
import { ref, onMounted, onUnmounted } from 'vue'
import { api } from '@/api'

const orderId = ref(0)
const batch = ref<any>(null)
const timer = ref<any>(null)

async function load() {
  if (!orderId.value) return
  try {
    const order: any = await api.orderDetail(orderId.value)
    const batches = order.batches || []
    if (batches.length) {
      // 进度详情由工作台 progress 接口提供；这里展示批次状态与结果
      batch.value = batches[0]
      if (['created', 'processing'].includes(batch.value.status)) {
        timer.value = setTimeout(load, 3000)
      }
    }
  } catch (e) {
    console.error(e)
  }
}

onMounted(() => {
  const pages = getCurrentPages()
  const current: any = pages[pages.length - 1]
  orderId.value = Number(current.options?.orderId || 0)
  load()
})

onUnmounted(() => timer.value && clearTimeout(timer.value))

async function confirm() {
  await api.confirm(batch.value.id)
  uni.showToast({ icon: 'success', title: '已确认收图' })
}

function applyRevision() {
  uni.showModal({
    title: '申请返修',
    editable: true,
    placeholderText: '请填写返修原因',
    success: async (res) => {
      if (res.confirm && res.content) {
        await api.revision(batch.value.id, res.content)
        uni.showToast({ icon: 'none', title: '返修申请已提交' })
      }
    },
  })
}
</script>

<template>
  <view class="page">
    <template v-if="batch">
      <view class="card">
        <view class="row"><text>批次号</text><text>{{ batch.batch_no }}</text></view>
        <view class="row"><text>状态</text><text class="status">{{ batch.status }}</text></view>
        <view class="row"><text>进度</text><text>{{ batch.success_images }}/{{ batch.total_images }} 张</text></view>
      </view>
      <view class="actions">
        <button v-if="batch.status === 'completed'" class="primary" @tap="confirm">确认收图</button>
        <button v-if="batch.status === 'completed'" @tap="applyRevision">申请返修</button>
      </view>
    </template>
    <view v-else class="empty">暂无修图批次</view>
  </view>
</template>

<style scoped>
.page { padding: 24rpx; }
.card { background: #fff; border-radius: 16rpx; padding: 28rpx; }
.row { display: flex; justify-content: space-between; margin-bottom: 16rpx; font-size: 28rpx; }
.status { color: #e64340; }
.actions { margin-top: 32rpx; }
.primary { background: #e64340; color: #fff; margin-bottom: 16rpx; }
.empty { text-align: center; color: #999; padding: 120rpx 0; }
</style>
