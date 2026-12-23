<template>
  <el-container class="layout">
    <el-aside width="220px" class="aside">
      <div class="brand">AI 修图管理平台</div>
      <el-menu
        :default-active="route.path"
        router
        background-color="#1f2937"
        text-color="#d1d5db"
        active-text-color="#ffffff"
      >
        <el-menu-item-group title="运营总览">
          <el-menu-item index="/dashboard">运营看板</el-menu-item>
          <el-menu-item index="/monitor/alerts">告警与通知</el-menu-item>
          <el-menu-item index="/monitor/tasks">任务监控</el-menu-item>
          <el-menu-item index="/monitor/audit">操作审计</el-menu-item>
        </el-menu-item-group>
        <el-menu-item-group title="AI 配置">
          <el-menu-item index="/ai/providers">AI 供应商</el-menu-item>
          <el-menu-item index="/ai/routing">模型映射与路由</el-menu-item>
          <el-menu-item index="/ai/capabilities">能力字典</el-menu-item>
          <el-menu-item index="/ai/protocol">供应商协议配置</el-menu-item>
        </el-menu-item-group>
        <el-menu-item-group title="组织与计费">
          <el-menu-item index="/org/organization">组织与权限</el-menu-item>
          <el-menu-item index="/billing">计费与套餐</el-menu-item>
          <el-menu-item index="/material/materials">素材与服务组合</el-menu-item>
        </el-menu-item-group>
        <el-menu-item-group title="影楼生产">
          <el-menu-item index="/workbench/batches">批次工作台</el-menu-item>
          <el-menu-item index="/workbench/usage">用量与成本</el-menu-item>
        </el-menu-item-group>
        <el-menu-item-group title="对接与合规">
          <el-menu-item index="/open/clients">开放平台</el-menu-item>
          <el-menu-item index="/compliance/labels">AI 标识配置</el-menu-item>
          <el-menu-item index="/compliance/moderation">内容审核</el-menu-item>
        </el-menu-item-group>
      </el-menu>
    </el-aside>
    <el-container>
      <el-header class="header">
        <span>{{ route.meta.title || 'AI 修图管理平台' }}</span>
        <div>
          <span class="user">{{ user?.name || '管理员' }}</span>
          <el-button size="small" @click="logout">退出</el-button>
        </div>
      </el-header>
      <el-main class="main">
        <router-view />
      </el-main>
    </el-container>
  </el-container>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ElMessageBox } from 'element-plus'
import { authApi } from '../api'
import { clearToken } from '../api/request'

const route = useRoute()
const router = useRouter()
const user = ref<any>(null)

onMounted(async () => {
  try {
    user.value = await authApi.me()
  } catch {
    // 401 由拦截器处理
  }
})

async function logout() {
  await ElMessageBox.confirm('确认退出登录？', '提示', { type: 'warning' })
  try { await authApi.logout() } catch { /* ignore */ }
  clearToken()
  router.push('/login')
}
</script>

<style scoped>
.layout { height: 100%; }
.aside { background: #1f2937; overflow-y: auto; }
.brand { height: 60px; line-height: 60px; text-align: center; color: #fff; font-weight: 600; letter-spacing: 1px; }
.el-menu { border-right: none; }
.header { display: flex; align-items: center; justify-content: space-between; background: #fff; border-bottom: 1px solid #e5e7eb; }
.user { margin-right: 12px; color: #4b5563; }
.main { background: #f3f4f6; }
</style>
