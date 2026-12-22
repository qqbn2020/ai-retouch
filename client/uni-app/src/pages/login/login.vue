<script setup lang="ts">
import { ref } from 'vue'
import { api } from '@/api'

const phone = ref('')
const code = ref('')
const sending = ref(false)

async function sendCode() {
  if (!/^1\d{10}$/.test(phone.value)) {
    uni.showToast({ icon: 'none', title: '请输入正确手机号' })
    return
  }
  sending.value = true
  try {
    await api.sendCode(phone.value)
    uni.showToast({ icon: 'none', title: '验证码已发送' })
  } finally {
    sending.value = false
  }
}

async function doLogin() {
  if (!phone.value || !code.value) return
  try {
    await api.login(phone.value, code.value)
    uni.switchTab({ url: '/pages/index/index' })
  } catch (e: any) {
    uni.showToast({ icon: 'none', title: e?.message || '登录失败' })
  }
}
</script>

<template>
  <view class="page">
    <view class="title">欢迎使用 AI 修图</view>
    <input v-model="phone" class="input" placeholder="手机号" type="number" maxlength="11" />
    <view class="row">
      <input v-model="code" class="input code" placeholder="验证码" type="number" maxlength="6" />
      <button class="send" :disabled="sending" @tap="sendCode">{{ sending ? '发送中' : '获取验证码' }}</button>
    </view>
    <button class="primary" @tap="doLogin">登录</button>
    <view class="tip">沙箱环境验证码固定为 123456</view>
  </view>
</template>

<style scoped>
.page { padding: 40rpx; }
.title { font-size: 44rpx; font-weight: 600; margin: 60rpx 0; text-align: center; }
.input { background: #fff; padding: 24rpx; border-radius: 12rpx; margin-bottom: 24rpx; }
.row { display: flex; gap: 16rpx; }
.code { flex: 1; }
.send { width: 220rpx; font-size: 26rpx; }
.primary { background: #e64340; color: #fff; margin-top: 40rpx; }
.tip { margin-top: 30rpx; font-size: 24rpx; color: #999; text-align: center; }
</style>
