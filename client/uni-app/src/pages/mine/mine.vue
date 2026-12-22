<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { api } from '@/api'
import { clearToken } from '@/api/request'

const profile = ref<any>(null)
const notifications = ref<any[]>([])

onMounted(async () => {
  try {
    profile.value = await api.me()
    const res: any = await api.notifications()
    notifications.value = res.data || []
  } catch (e) {
    uni.navigateTo({ url: '/pages/login/login' })
  }
})

function logout() {
  api.logout()
  clearToken()
  uni.navigateTo({ url: '/pages/login/login' })
}
</script>

<template>
  <view class="page">
    <view class="profile">
      <view class="avatar">{{ profile?.name?.[0] || '客' }}</view>
      <view>
        <view class="name">{{ profile?.name || '未登录' }}</view>
        <view class="phone">{{ profile?.phone }}</view>
      </view>
    </view>
    <view class="section-title">消息通知</view>
    <view v-if="notifications.length === 0" class="empty">暂无通知</view>
    <view v-for="n in notifications" :key="n.id" class="notice">
      <view class="notice-title">{{ n.title }}</view>
      <view class="notice-content">{{ n.content }}</view>
    </view>
    <button class="logout" @tap="logout">退出登录</button>
  </view>
</template>

<style scoped>
.page { padding: 24rpx; }
.profile { display: flex; align-items: center; gap: 24rpx; background: #fff; border-radius: 16rpx; padding: 32rpx; }
.avatar { width: 96rpx; height: 96rpx; border-radius: 50%; background: #e64340; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 40rpx; }
.name { font-size: 32rpx; font-weight: 600; }
.phone { font-size: 26rpx; color: #999; margin-top: 8rpx; }
.section-title { font-size: 28rpx; font-weight: 600; margin: 32rpx 0 16rpx; }
.notice { background: #fff; border-radius: 12rpx; padding: 24rpx; margin-bottom: 16rpx; }
.notice-title { font-size: 28rpx; }
.notice-content { font-size: 24rpx; color: #666; margin-top: 8rpx; }
.empty { color: #999; text-align: center; padding: 40rpx; }
.logout { margin-top: 48rpx; color: #e64340; background: #fff; }
</style>
