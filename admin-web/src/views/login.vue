<template>
  <div class="login-page">
    <el-card class="login-card">
      <h2>AI 修图管理平台</h2>
      <p class="sub">运营后台 / 影楼工作台统一入口</p>
      <el-form :model="form" label-width="70px" @keyup.enter="submit">
        <el-form-item label="账号">
          <el-input v-model="form.account" placeholder="邮箱或用户名" />
        </el-form-item>
        <el-form-item label="密码">
          <el-input v-model="form.password" type="password" show-password placeholder="密码" />
        </el-form-item>
        <el-button type="primary" style="width: 100%" :loading="loading" @click="submit">登录</el-button>
      </el-form>
    </el-card>
  </div>
</template>

<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { authApi } from '../api'
import { setToken } from '../api/request'

const router = useRouter()
const loading = ref(false)
const form = reactive({ account: '', password: '' })

async function submit() {
  loading.value = true
  try {
    const res: any = await authApi.login(form.account, form.password)
    setToken(res.token)
    router.push('/dashboard')
  } catch (e: any) {
    ElMessage.error(e.response?.data?.message || '登录失败')
  } finally {
    loading.value = false
  }
}
</script>

<style scoped>
.login-page { height: 100%; display: flex; align-items: center; justify-content: center; background: #eef2f7; }
.login-card { width: 380px; }
h2 { margin: 0 0 6px; text-align: center; }
.sub { text-align: center; color: #6b7280; margin: 0 0 24px; font-size: 13px; }
</style>
