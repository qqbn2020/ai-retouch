import http from './request'

// 认证
export const authApi = {
  login: (account: string, password: string) => http.post('/auth/login', { account, password }),
  me: () => http.get('/auth/me'),
  logout: () => http.post('/auth/logout'),
}

// 任务监控
export const taskApi = {
  list: (params = {}) => http.get('/admin/tasks', { params }),
  retry: (id: number, data: any = {}) => http.post(`/admin/tasks/${id}/retry`, data),
  replay: (id: number, data: any = {}) => http.post(`/admin/tasks/${id}/replay`, data),
}

// 操作审计
export const auditApi = {
  list: (params = {}) => http.get('/admin/audit-logs', { params }),
}

// 工作台用量与成本
export const usageApi = {
  summary: (days = 30) => http.get('/usage/summary', { params: { days } }),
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
  protocolTemplate: () => http.get('/ai/protocol-template'),
  showProvider: (id: number) => http.get(`/ai/providers/${id}`),
  createCapability: (data: any) => http.post('/ai/capabilities', data),
  deleteCapability: (id: number) => http.delete(`/ai/capabilities/${id}`),
}

// 组织与权限
export const orgApi = {
  tenants: () => http.get('/org/tenants'),
  createTenant: (data: any) => http.post('/org/tenants', data),
  updateTenant: (id: number, data: any) => http.put(`/org/tenants/${id}`, data),
  stores: (params = {}) => http.get('/org/stores', { params }),
  showStore: (id: number) => http.get(`/org/stores/${id}`),
  createStore: (data: any) => http.post('/org/stores', data),
  updateStore: (id: number, data: any) => http.put(`/org/stores/${id}`, data),
  toggleStore: (id: number) => http.post(`/org/stores/${id}/toggle`),
  users: (params = {}) => http.get('/org/users', { params }),
  createUser: (data: any) => http.post('/org/users', data),
  updateUser: (id: number, data: any) => http.put(`/org/users/${id}`, data),
  resetPassword: (id: number, data: any) => http.post(`/org/users/${id}/reset-password`, data),
  syncUserRoles: (id: number, data: any) => http.post(`/org/users/${id}/roles`, data),
  roles: () => http.get('/org/roles'),
  permissions: () => http.get('/org/permissions'),
  updateRole: (id: number, data: any) => http.put(`/org/roles/${id}`, data),
}

// 计费
export const billingApi = {
  plans: () => http.get('/billing/plans'),
  createPlan: (data: any) => http.post('/billing/plans', data),
  updatePlan: (id: number, data: any) => http.put(`/billing/plans/${id}`, data),
  subscriptions: () => http.get('/billing/subscriptions'),
  openSubscription: (data: any) => http.post('/billing/subscriptions', data),
  refunds: (params = {}) => http.get('/billing/refunds', { params }),
  createRefund: (data: any) => http.post('/billing/refunds', data),
  approveRefund: (id: number, data: any = {}) => http.post(`/billing/refunds/${id}/approve`, data),
  rejectRefund: (id: number) => http.post(`/billing/refunds/${id}/reject`),
  invoices: (params = {}) => http.get('/billing/invoices', { params }),
  createInvoice: (data: any) => http.post('/billing/invoices', data),
  issueInvoice: (id: number, data: any = {}) => http.post(`/billing/invoices/${id}/issue`, data),
  statement: (params = {}) => http.get('/billing/statement', { params }),
}

// 素材与服务组合
export const materialApi = {
  templates: (params = {}) => http.get('/materials/templates', { params }),
  uploadTemplate: (form: FormData) => http.post('/materials/templates/upload', form,
    { headers: { 'Content-Type': 'multipart/form-data' } }),
  createTemplate: (data: any) => http.post('/materials/templates', data),
  updateTemplate: (id: number, data: any) => http.put(`/materials/templates/${id}`, data),
  deleteTemplate: (id: number) => http.delete(`/materials/templates/${id}`),
  packages: () => http.get('/materials/packages'),
  createPackage: (data: any) => http.post('/materials/packages', data),
  updatePackage: (id: number, data: any) => http.put(`/materials/packages/${id}`, data),
}

// 内容审核
export const moderationApi = {
  configs: () => http.get('/admin/moderation/configs'),
  createConfig: (data: any) => http.post('/admin/moderation/configs', data),
  updateConfig: (id: number, data: any) => http.put(`/admin/moderation/configs/${id}`, data),
  records: (params = {}) => http.get('/admin/moderation/records', { params }),
  handle: (id: number, data: any) => http.post(`/admin/moderation/records/${id}/handle`, data),
  stats: () => http.get('/admin/moderation/stats'),
  check: (data: any) => http.post('/admin/moderation/check', data),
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
  pause: (id: number) => http.post(`/batches/${id}/pause`),
  resume: (id: number) => http.post(`/batches/${id}/resume`),
  priority: (id: number, priority: number) => http.post(`/batches/${id}/priority`, { priority }),
  assign: (id: number, data: any) => http.post(`/batches/${id}/assign`, data),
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
