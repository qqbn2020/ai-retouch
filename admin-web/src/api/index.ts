import http from './request'

// 认证
export const authApi = {
  login: (account: string, password: string) => http.post('/auth/login', { account, password }),
  me: () => http.get('/auth/me'),
  logout: () => http.post('/auth/logout'),
}

// 运营看板与告警
export const monitorApi = {
  dashboard: (hours = 24) => http.get('/admin/dashboard', { params: { hours } }),
  alerts: (params = {}) => http.get('/admin/alerts', { params }),
  checkAlerts: () => http.post('/admin/alerts/check'),
}

// AI 配置
export const aiApi = {
  capabilities: () => http.get('/ai/capabilities'),
  providers: () => http.get('/ai/providers'),
  createProvider: (data: any) => http.post('/ai/providers', data),
  updateProvider: (id: number, data: any) => http.put(`/ai/providers/${id}`, data),
  deleteProvider: (id: number) => http.delete(`/ai/providers/${id}`),
  healthCheck: (id: number) => http.post(`/ai/providers/${id}/health-check`),
  mappings: () => http.get('/ai/mappings'),
  createMapping: (data: any) => http.post('/ai/mappings', data),
  deleteMapping: (id: number) => http.delete(`/ai/mappings/${id}`),
  routingRules: (capability?: string) => http.get('/ai/routing-rules', { params: { capability } }),
  createRoutingRule: (data: any) => http.post('/ai/routing-rules', data),
  updateRoutingRule: (id: number, data: any) => http.put(`/ai/routing-rules/${id}`, data),
  deleteRoutingRule: (id: number) => http.delete(`/ai/routing-rules/${id}`),
  presets: () => http.get('/ai/presets'),
}

// 批次工作台
export const batchApi = {
  list: (params = {}) => http.get('/batches', { params }),
  show: (id: number) => http.get(`/batches/${id}`),
  create: (data: any) => http.post('/batches', data),
  update: (id: number, data: any) => http.put(`/batches/${id}`, data),
  addImages: (id: number, items: any[]) => http.post(`/batches/${id}/images`, { images: items }),
  upload: (id: number, files: File[]) => {
    const form = new FormData()
    files.forEach((f) => form.append('files[]', f))
    return http.post(`/batches/${id}/upload`, form, { headers: { 'Content-Type': 'multipart/form-data' } })
  },
  start: (id: number) => http.post(`/batches/${id}/start`),
  progress: (id: number) => http.get(`/batches/${id}/progress`),
  results: (id: number) => http.get(`/batches/${id}/results`),
  retryFailed: (id: number) => http.post(`/batches/${id}/retry-failed`),
  review: (id: number, data: any) => http.post(`/batches/${id}/review`, data),
  downloadUrl: (id: number) => `/api/v1/batches/${id}/download`,
  imageRetouch: (imageId: number, data: any) => http.post(`/images/${imageId}/retouch`, data),
  imageReview: (imageId: number, data: any) => http.post(`/images/${imageId}/review`, data),
  imageNote: (imageId: number, data: any) => http.post(`/images/${imageId}/note`, data),
}

// 开放平台配置
export const openApi = {
  clients: () => http.get('/open/clients'),
  createClient: (data: any) => http.post('/open/clients', data),
  toggleClient: (id: number) => http.post(`/open/clients/${id}/toggle`),
  webhooks: () => http.get('/open/webhooks'),
  createWebhook: (data: any) => http.post('/open/webhooks', data),
  deliveries: (id: number) => http.get(`/open/webhooks/${id}/deliveries`),
}

// 合规标识配置
export const complianceApi = {
  labelConfigs: () => http.get('/admin/label-configs'),
  updateLabelConfig: (id: number, data: any) => http.put(`/admin/label-configs/${id}`, data),
}

export function assetUrl(path?: string | null): string {
  if (!path) return ''
  if (/^https?:\/\//.test(path)) return path
  return `/storage/${path.replace(/^\/+/, '')}`
}
