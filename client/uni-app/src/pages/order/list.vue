<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { api } from '@/api'

const orders = ref<any[]>([])
const loading = ref(true)

async function load() {
  try {
    const res: any = await api.orders()
    orders.value = res.data || []
  } finally {
    loading.value = false
  }
}

onMounted(load)

const statusText: Record<string, string> = {
  pending: '待支付', paid: '已支付', cancelled: '已取消', refunded: '已退款',
}
</script>

<template>
  <view class="page">
    <view v-if="loading" class="empty">加载中...</view>
    <view v-else-if="orders.length === 0" class="empty">
      <view>暂无订单</view>
      <button class="primary" @tap="uni.navigateTo({ url: '/pages/order/create' })">去下单</button>
    </view>
    <view v-else>
      <view v-for="o in orders" :key="o.id" class="order" @tap="uni.navigateTo({ url: `/pages/progress/progress?orderId=${o.id}` })">
        <view class="row">
          <text class="no">{{ o.order_no }}</text>
          <text class="status">{{ statusText[o.status] || o.status }}</text>
        </view>
        <view class="row">
          <text>{{ o.quantity }} 张</text>
          <text class="amount">¥{{ o.amount }}</text>
        </view>
      </view>
    </view>
  </view>
</template>

<style scoped>
.page { padding: 24rpx; }
.order { background: #fff; border-radius: 16rpx; padding: 28rpx; margin-bottom: 20rpx; }
.row { display: flex; justify-content: space-between; margin-bottom: 12rpx; font-size: 28rpx; }
.no { color: #666; font-size: 24rpx; }
.status { color: #e64340; }
.amount { color: #e64340; font-weight: 600; }
.empty { text-align: center; color: #999; padding: 120rpx 0; }
.primary { width: 320rpx; margin: 40rpx auto; background: #e64340; color: #fff; }
</style>
