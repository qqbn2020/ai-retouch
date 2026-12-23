import { createRouter, createWebHistory } from 'vue-router'
import { getToken } from '../api/request'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/login', component: () => import('../views/login.vue'), meta: { public: true } },
    {
      path: '/',
      component: () => import('../layout/index.vue'),
      redirect: '/dashboard',
      children: [
        { path: 'dashboard', component: () => import('../views/dashboard.vue'), meta: { title: '运营看板' } },
        { path: 'ai/providers', component: () => import('../views/ai/providers.vue'), meta: { title: 'AI 供应商' } },
        { path: 'ai/routing', component: () => import('../views/ai/routing.vue'), meta: { title: '模型映射与路由' } },
        { path: 'ai/capabilities', component: () => import('../views/ai/capabilities.vue'), meta: { title: '能力字典' } },
        { path: 'ai/protocol', component: () => import('../views/ai/protocol.vue'), meta: { title: '供应商协议配置' } },
        { path: 'org/organization', component: () => import('../views/org/organization.vue'), meta: { title: '组织与权限' } },
        { path: 'billing', component: () => import('../views/billing/billing.vue'), meta: { title: '计费与套餐' } },
        { path: 'material/materials', component: () => import('../views/material/materials.vue'), meta: { title: '素材与服务组合' } },
        { path: 'workbench/batches', component: () => import('../views/workbench/batches.vue'), meta: { title: '批次工作台' } },
        { path: 'workbench/batches/:id', component: () => import('../views/workbench/batch-detail.vue'), meta: { title: '批次详情' } },
        { path: 'monitor/alerts', component: () => import('../views/monitor/alerts.vue'), meta: { title: '告警与通知' } },
        { path: 'monitor/tasks', component: () => import('../views/monitor/tasks.vue'), meta: { title: '任务监控' } },
        { path: 'monitor/audit', component: () => import('../views/monitor/audit.vue'), meta: { title: '操作审计' } },
        { path: 'workbench/usage', component: () => import('../views/workbench/usage.vue'), meta: { title: '用量与成本' } },
        { path: 'open/clients', component: () => import('../views/open/clients.vue'), meta: { title: '开放平台' } },
        { path: 'compliance/labels', component: () => import('../views/compliance/labels.vue'), meta: { title: 'AI 标识配置' } },
        { path: 'compliance/moderation', component: () => import('../views/compliance/moderation.vue'), meta: { title: '内容审核' } },
      ],
    },
  ],
})

router.beforeEach((to) => {
  if (!to.meta.public && !getToken()) return '/login'
  return true
})

export default router
