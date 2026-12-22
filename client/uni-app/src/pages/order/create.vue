<script setup lang="ts">
import { ref } from 'vue'
import { api } from '@/api'

const quantity = ref(1)
const channel = ref<'wechat' | 'alipay' | 'sandbox'>('sandbox')
const submitting = ref(false)

const unitPrice = 5

async function submit() {
  submitting.value = true
  try {
    const order: any = await api.createOrder(quantity.value)
    const result: any = await api.pay(order.id, channel.value)

    // 小程序微信支付：调用 uni.requestPayment；H5 根据 pay_params.checkout_url 跳转
    // #ifdef MP-WEIXIN
    if (channel.value === 'wechat') {
      await uni.requestPayment(result.pay_params)
    }
    // #endif
    // #ifdef H5
    if (result.pay_params?.checkout_url) {
      location.href = result.pay_params.checkout_url
    }
    // #endif

    uni.showToast({ icon: 'success', title: '支付成功' })
    setTimeout(() => uni.navigateTo({ url: '/pages/order/list' }), 800)
  } catch (e: any) {
    uni.showToast({ icon: 'none', title: e?.message || '下单失败' })
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <view class="page">
    <view class="section">
      <view class="label">修图张数</view>
      <view class="stepper">
        <button @tap="quantity = Math.max(1, quantity - 1)">-</button>
        <text>{{ quantity }}</text>
        <button @tap="quantity = Math.min(1000, quantity + 1)">+</button>
      </view>
    </view>
    <view class="section">
      <view class="label">支付方式</view>
      <radio-group v-model="channel">
        <label class="radio"><radio value="wechat" :checked="channel === 'wechat'" /> 微信支付</label>
        <label class="radio"><radio value="alipay" :checked="channel === 'alipay'" /> 支付宝</label>
        <label class="radio"><radio value="sandbox" :checked="channel === 'sandbox'" /> 沙箱（测试）</label>
      </radio-group>
    </view>
    <view class="total">合计：<text class="price">¥{{ (quantity * unitPrice).toFixed(2) }}</text></view>
    <button class="primary" :disabled="submitting" @tap="submit">提交并支付</button>
  </view>
</template>

<style scoped>
.page { padding: 32rpx; }
.section { background: #fff; border-radius: 16rpx; padding: 28rpx; margin-bottom: 24rpx; }
.label { font-size: 28rpx; font-weight: 600; margin-bottom: 20rpx; }
.stepper { display: flex; align-items: center; gap: 32rpx; }
.stepper button { width: 72rpx; }
.radio { display: block; margin: 16rpx 0; font-size: 28rpx; }
.total { font-size: 30rpx; text-align: right; margin: 32rpx 0; }
.price { color: #e64340; font-size: 40rpx; font-weight: 700; }
.primary { background: #e64340; color: #fff; }
</style>
