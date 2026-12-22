/** 客户交付端 API 集合 */
import { request, setToken, clearToken } from './request'

export const TENANT_ID = Number(import.meta.env.VITE_TENANT_ID || 1)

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

  logout: () => {
    request('POST', '/customer/auth/logout').finally(() => clearToken())
  },

  me: () => request('GET', '/customer/auth/me'),

  // 订单与支付
  createOrder: (quantity: number) => request('POST', '/customer/orders', { quantity }),
  orders: () => request('GET', '/customer/orders'),
  orderDetail: (id: number) => request('GET', `/customer/orders/${id}`),
  pay: (orderId: number, channel: 'wechat' | 'alipay' | 'sandbox') =>
    request('POST', `/customer/orders/${orderId}/pay`, { channel }),

  // 交付
  confirm: (batchId: number) => request('POST', `/customer/batches/${batchId}/confirm`),
  revision: (batchId: number, reason: string, imageIds?: number[]) =>
    request('POST', `/customer/batches/${batchId}/revision`, { reason, image_ids: imageIds }),
  review: (batchId: number, rating: number, content?: string) =>
    request('POST', `/customer/batches/${batchId}/review`, { rating, content }),

  // 通知
  notifications: () => request('GET', '/customer/notifications'),
}
