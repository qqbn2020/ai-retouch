/** 客户交付端 API 集合 */
import { request, uploadFile, setToken, clearToken } from './request'

export const TENANT_ID = Number(import.meta.env.VITE_TENANT_ID || 1)

export interface OrderPayload {
  quantity: number
  type?: 'package' | 'recharge' | 'per_use'
  service?: string
  capabilities?: string[]
  images?: string[]
  remark?: string
}

export const api = {
  // 鉴权
  sendCode: (phone: string) =>
    request('POST', '/customer/auth/send-code', { phone, tenant_id: TENANT_ID }, false),

  login: (phone: string, code: string) =>
    request<{ token: string; customer: any }>(
      'POST',
      '/customer/auth/login',
      { phone, code, tenant_id: TENANT_ID },
      false,
    ).then((res) => {
      setToken(res.token)
      return res
    }),

  /** 微信小程序授权登录 + 手机号绑定 */
  wechatLogin: (code: string, phone: string, smsCode: string, profile?: { nickname?: string; avatar?: string }) =>
    request<{ token: string; customer: any }>(
      'POST',
      '/customer/auth/wechat',
      { code, phone, sms_code: smsCode, tenant_id: TENANT_ID, ...profile },
      false,
    ).then((res) => {
      setToken(res.token)
      return res
    }),

  logout: () => {
    request('POST', '/customer/auth/logout').finally(() => clearToken())
  },

  me: () => request('GET', '/customer/auth/me'),

  // 原图上传
  uploadPhoto: (filePath: string) =>
    uploadFile<{ path: string; url: string }>('/customer/uploads', filePath),

  // 订单与支付
  createOrder: (payload: OrderPayload) => request('POST', '/customer/orders', payload),
  orders: (params?: any) => request('GET', '/customer/orders', params),
  orderDetail: (id: number) => request('GET', `/customer/orders/${id}`),
  pay: (orderId: number, channel: 'wechat' | 'alipay' | 'sandbox', options?: { openid?: string }) =>
    request('POST', `/customer/orders/${orderId}/pay`, { channel, ...options }),

  // 交付
  confirm: (batchId: number) => request('POST', `/customer/batches/${batchId}/confirm`),
  revision: (batchId: number, reason: string, imageIds?: number[]) =>
    request('POST', `/customer/batches/${batchId}/revision`, { reason, image_ids: imageIds }),
  review: (batchId: number, rating: number, content?: string) =>
    request('POST', `/customer/batches/${batchId}/review`, { rating, content }),
  downloads: (batchId: number) =>
    request<{ expires_at: string; items: Array<{ id: number; name: string; download_url: string }> }>(
      'GET',
      `/customer/batches/${batchId}/downloads`,
    ),

  // 通知与订阅消息
  notifications: () => request('GET', '/customer/notifications'),
  subscribeMessage: () =>
    new Promise<boolean>((resolve) => {
      // #ifdef MP-WEIXIN
      const tpl = import.meta.env.VITE_WECHAT_SUBSCRIBE_TEMPLATE_ID
      if (!tpl) return resolve(false)
      uni.requestSubscribeMessage({
        tmplIds: [tpl],
        success: (res: any) => resolve(res[tpl] === 'accept'),
        fail: () => resolve(false),
      })
      // #endif
      // #ifndef MP-WEIXIN
      resolve(false)
      // #endif
    }),
}
