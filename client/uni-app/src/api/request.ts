/** 统一请求封装：自动携带客户 token，统一错误提示 */

const BASE_URL = import.meta.env.VITE_API_BASE_URL || 'https://api.example.com/api/v1'
const TOKEN_KEY = 'aigc_customer_token'

export function getToken(): string {
  return uni.getStorageSync(TOKEN_KEY) || ''
}

export function setToken(token: string): void {
  uni.setStorageSync(TOKEN_KEY, token)
}

export function clearToken(): void {
  uni.removeStorageSync(TOKEN_KEY)
}

export interface ApiResponse<T = any> {
  code?: number
  message?: string
  data?: T
  [key: string]: any
}

/** 文件上传：自动携带客户 token */
export function uploadFile<T = any>(path: string, filePath: string, name = 'file'): Promise<T> {
  return new Promise((resolve, reject) => {
    uni.uploadFile({
      url: `${BASE_URL}${path}`,
      filePath,
      name,
      header: getToken() ? { Authorization: `Bearer ${getToken()}` } : {},
      success: (res: any) => {
        if (res.statusCode >= 200 && res.statusCode < 300) {
          resolve(JSON.parse(res.data) as T)
        } else {
          const msg = JSON.parse(res.data || '{}')?.message || '上传失败'
          uni.showToast({ icon: 'none', title: msg })
          reject(res)
        }
      },
      fail: (err: any) => {
        uni.showToast({ icon: 'none', title: '上传失败' })
        reject(err)
      },
    })
  })
}

export function request<T = any>(
  method: 'GET' | 'POST' | 'PUT' | 'DELETE',
  path: string,
  data?: any,
  auth = true,
): Promise<T> {
  return new Promise((resolve, reject) => {
    const header: Record<string, string> = {
      'Content-Type': 'application/json',
    }
    if (auth && getToken()) {
      header['Authorization'] = `Bearer ${getToken()}`
    }

    uni.request({
      url: `${BASE_URL}${path}`,
      method,
      data,
      header,
      success: (res: any) => {
        const status = res.statusCode
        if (status >= 200 && status < 300) {
          resolve(res.data as T)
        } else if (status === 401) {
          clearToken()
          uni.navigateTo({ url: '/pages/login/login' })
          reject(res.data)
        } else {
          uni.showToast({ icon: 'none', title: res.data?.message || '请求失败' })
          reject(res.data)
        }
      },
      fail: (err: any) => {
        uni.showToast({ icon: 'none', title: '网络异常' })
        reject(err)
      },
    })
  })
}
