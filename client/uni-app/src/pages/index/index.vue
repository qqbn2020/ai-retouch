<script setup lang="ts">
import { getToken } from '@/api/request'

function go(path: string) {
  uni.navigateTo({ url: path })
}
</script>

<template>
  <view class="page">
    <view class="hero">
      <view class="hero-title">AI 智能修图</view>
      <view class="hero-sub">婚纱照 · 写真 · 证件照 批量精修</view>
      <button class="cta" @tap="getToken() ? go('/pages/order/create') : go('/pages/login/login')">
        立即下单
      </button>
    </view>
    <view class="grid">
      <view class="card" @tap="go('/pages/order/list')">
        <view class="card-icon">📷</view>
        <view class="card-title">我的订单</view>
        <view class="card-desc">查看修图进度与结果</view>
      </view>
      <view class="card" @tap="go('/pages/mine/mine')">
        <view class="card-icon">👤</view>
        <view class="card-title">个人中心</view>
        <view class="card-desc">通知与评价</view>
      </view>
    </view>
  </view>
</template>

<style scoped>
.hero { background: linear-gradient(135deg, #ff7a7a, #e64340); padding: 60rpx 40rpx; color: #fff; border-radius: 0 0 32rpx 32rpx; }
.hero-title { font-size: 48rpx; font-weight: 700; }
.hero-sub { font-size: 26rpx; opacity: 0.85; margin-top: 16rpx; }
.cta { background: #fff; color: #e64340; width: 300rpx; margin-top: 40rpx; font-weight: 600; }
.grid { display: flex; gap: 24rpx; padding: 40rpx; }
.card { flex: 1; background: #fff; border-radius: 16rpx; padding: 32rpx; }
.card-icon { font-size: 56rpx; }
.card-title { font-size: 30rpx; font-weight: 600; margin-top: 16rpx; }
.card-desc { font-size: 24rpx; color: #999; margin-top: 8rpx; }
</style>
