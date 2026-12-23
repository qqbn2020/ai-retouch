<script setup lang="ts">
import { ref, onMounted, onUnmounted } from 'vue'
import { api } from '@/api'

const orderId = ref(0)
const batch = ref<any>(null)
const downloads = ref<Array<{ id: number; name: string; download_url: string }>>([])
const expiresAt = ref('')
const timer = ref<any>(null)

async function load() {
  if (!orderId.value) return
  try {
    const order: any = await api.orderDetail(orderId.value)
    const batches = order.batches || []
    if (batches.length) {
      batch.value = batches[0]
      if (['completed', 'delivered'].includes(batch.value.status)) {
        const res = await api.downloads(batch.value.id)
        downloads.value = res.items || []
        expiresAt.value = res.expires_at || ''
      }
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

async function subscribe() {
  const ok = await api.subscribeMessage()
  uni.showToast({ icon: 'none', title: ok ? '已订阅进度通知' : '订阅未开启' })
}

async function confirm() {
  await api.confirm(batch.value.id)
  uni.showToast({ icon: 'success', title: '已确认收图' })
  load()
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
        load()
      }
    },
  })
}

function doReview() {
  uni.showModal({
    title: '评价本次服务',
    editable: true,
    placeholderText: '请输入评价内容（选填）',
    success: async (res) => {
      if (res.confirm) {
        await api.review(batch.value.id, 5, res.content || '')
        uni.showToast({ icon: 'success', title: '感谢评价' })
      }
    },
  })
}

function download(item: { name: string; download_url: string }) {
  // #ifdef H5
  window.location.href = item.download_url
  // #endif
  // #ifdef MP-WEIXIN
  uni.setClipboardData({
    data: item.download_url,
    success: () => uni.showToast({ icon: 'none', title: '链接已复制，请在浏览器打开' }),
  })
  // #endif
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
        <button class="ghost" @tap="subscribe">订阅进度通知</button>
        <button v-if="batch.status === 'completed'" class="primary" @tap="confirm">确认收图</button>
        <button v-if="batch.status === 'completed'" @tap="applyRevision">申请返修</button>
        <button v-if="batch.status === 'completed'" @tap="doReview">评价服务</button>
      </view>

      <view v-if="downloads.length" class="card" style="margin-top: 24rpx">
        <view class="label">成品下载</view>
        <view class="expire">链接有效期至 {{ expiresAt }}</view>
        <view v-for="item in downloads" :key="item.id" class="dl" @tap="download(item)">
          <text>{{ item.name || '成品图' }}</text>
          <text class="link">下载</text>
        </view>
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
.label { font-size: 28rpx; font-weight: 600; margin-bottom: 8rpx; }
.expire { font-size: 22rpx; color: #999; margin-bottom: 16rpx; }
.dl { display: flex; justify-content: space-between; padding: 20rpx 0; border-top: 1rpx solid #f0f0f0; font-size: 26rpx; }
.link { color: #e64340; }
.actions { margin-top: 32rpx; }
.actions button { margin-bottom: 16rpx; }
.primary { background: #e64340; color: #fff; }
.ghost { background: #fff; color: #07c160; border: 1rpx solid #07c160; }
.empty { text-align: center; color: #999; padding: 120rpx 0; }
</style>
