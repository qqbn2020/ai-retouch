<script setup lang="ts">
import { ref } from 'vue'
import { api } from '@/api'

const services = [
  { code: 'wedding', name: '婚纱精修套餐', capabilities: ['cutout', 'portrait_retouch', 'skin_tone', 'background_replace'], price: 12 },
  { code: 'portrait', name: '写真精修套餐', capabilities: ['portrait_retouch', 'body_shape', 'skin_tone', 'color_match'], price: 10 },
  { code: 'id_photo', name: '证件照套餐', capabilities: ['id_photo', 'cutout'], price: 5 },
  { code: 'single', name: '智能抠图', capabilities: ['cutout'], price: 3 },
]

const serviceIndex = ref(0)
const quantity = ref(1)
const channel = ref<'wechat' | 'alipay' | 'sandbox'>('sandbox')
const remark = ref('')
const photos = ref<string[]>([])
const uploading = ref(false)
const submitting = ref(false)

const currentService = () => services[serviceIndex.value]
const unitPrice = () => currentService().price

async function choosePhotos() {
  try {
    const res: any = await uni.chooseImage({ count: Math.max(1, 9 - photos.value.length), sizeType: ['original'] })
    uploading.value = true
    for (const p of res.tempFilePaths || []) {
      const uploaded = await api.uploadPhoto(p)
      photos.value.push(uploaded.path)
    }
  } catch (e: any) {
    if (e?.errMsg && !e.errMsg.includes('cancel')) {
      uni.showToast({ icon: 'none', title: '照片上传失败' })
    }
  } finally {
    uploading.value = false
  }
}

function removePhoto(index: number) {
  photos.value.splice(index, 1)
}

async function submit() {
  submitting.value = true
  try {
    await api.subscribeMessage()

    const order: any = await api.createOrder({
      quantity: quantity.value,
      service: currentService().code,
      capabilities: currentService().capabilities,
      images: photos.value,
      remark: remark.value,
    })

    const openid = uni.getStorageSync('aigc_customer_openid') || undefined
    const result: any = await api.pay(order.id, channel.value, { openid })

    // #ifdef MP-WEIXIN
    if (channel.value === 'wechat' && result.pay_params?.mode === 'wechat_jsapi') {
      await uni.requestPayment(result.pay_params)
    } else if (result.pay_params?.code_url) {
      uni.showToast({ icon: 'none', title: '请使用微信扫码支付' })
    }
    // #endif
    // #ifdef H5
    if (result.pay_params?.qr_code) {
      uni.showToast({ icon: 'none', title: '支付二维码已生成' })
    }
    // #endif

    uni.showToast({ icon: 'success', title: '下单成功' })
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
      <view class="label">选择修图服务</view>
      <picker :range="services" range-key="name" :value="serviceIndex" @change="e => serviceIndex = Number(e.detail.value)">
        <view class="picker">{{ currentService().name }}（¥{{ unitPrice() }}/张） ▾</view>
      </picker>
    </view>

    <view class="section">
      <view class="label">上传照片（可先传图，也可下单后补传）</view>
      <view class="photos">
        <view v-for="(p, i) in photos" :key="p" class="photo">
          <image :src="p" mode="aspectFill" />
          <text class="remove" @tap="removePhoto(i)">×</text>
        </view>
        <view class="add" @tap="choosePhotos">+ 添加</view>
      </view>
    </view>

    <view class="section">
      <view class="label">修图张数</view>
      <view class="stepper">
        <button @tap="quantity = Math.max(1, quantity - 1)">-</button>
        <text>{{ quantity }}</text>
        <button @tap="quantity = Math.min(1000, quantity + 1)">+</button>
      </view>
    </view>

    <view class="section">
      <view class="label">修图要求</view>
      <textarea v-model="remark" class="remark" placeholder="例如：肤色自然、背景换成海景、保留婚纱纹理" />
    </view>

    <view class="section">
      <view class="label">支付方式</view>
      <radio-group @change="e => channel = e.detail.value">
        <label class="radio"><radio value="wechat" :checked="channel === 'wechat'" /> 微信支付</label>
        <label class="radio"><radio value="alipay" :checked="channel === 'alipay'" /> 支付宝</label>
        <label class="radio"><radio value="sandbox" :checked="channel === 'sandbox'" /> 沙箱（测试）</label>
      </radio-group>
    </view>

    <view class="total">合计：<text class="price">¥{{ (quantity * unitPrice()).toFixed(2) }}</text></view>
    <button class="primary" :disabled="submitting || uploading" @tap="submit">
      {{ uploading ? '上传中...' : '提交并支付' }}
    </button>
  </view>
</template>

<style scoped>
.page { padding: 32rpx; }
.section { background: #fff; border-radius: 16rpx; padding: 28rpx; margin-bottom: 24rpx; }
.label { font-size: 28rpx; font-weight: 600; margin-bottom: 20rpx; }
.picker { padding: 16rpx; background: #f7f8fa; border-radius: 8rpx; font-size: 28rpx; }
.stepper { display: flex; align-items: center; gap: 32rpx; }
.stepper button { width: 72rpx; }
.remark { width: 100%; height: 140rpx; background: #f7f8fa; padding: 16rpx; font-size: 26rpx; }
.radio { display: block; margin: 16rpx 0; font-size: 28rpx; }
.photos { display: flex; flex-wrap: wrap; gap: 16rpx; }
.photo, .add { width: 140rpx; height: 140rpx; border-radius: 10rpx; position: relative; }
.photo image { width: 100%; height: 100%; border-radius: 10rpx; }
.remove { position: absolute; top: -12rpx; right: -12rpx; background: #e64340; color: #fff; width: 36rpx; height: 36rpx; border-radius: 50%; text-align: center; line-height: 36rpx; }
.add { border: 2rpx dashed #ccc; display: flex; align-items: center; justify-content: center; color: #888; font-size: 26rpx; }
.total { font-size: 30rpx; text-align: right; margin: 32rpx 0; }
.price { color: #e64340; font-size: 40rpx; font-weight: 700; }
.primary { background: #e64340; color: #fff; }
</style>
