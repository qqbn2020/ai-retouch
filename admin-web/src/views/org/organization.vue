<template>
  <div class="page">
    <div class="page-header"><h2>组织与权限</h2></div>
    <el-tabs v-model="tab">
      <el-tab-pane label="门店管理" name="stores">
        <div class="toolbar">
          <el-button type="primary" size="small" @click="openStore()">新增门店</el-button>
          <el-button size="small" @click="loadStores">刷新</el-button>
        </div>
        <el-table :data="stores" size="small" v-loading="loading">
          <el-table-column prop="id" label="ID" width="60" />
          <el-table-column prop="name" label="门店" />
          <el-table-column prop="code" label="编码" />
          <el-table-column prop="tenant_id" label="租户" width="80" />
          <el-table-column prop="city" label="城市" />
          <el-table-column prop="status" label="状态" width="90">
            <template #default="{ row }"><el-tag :type="row.status === 'active' ? 'success' : 'info'">{{ row.status }}</el-tag></template>
          </el-table-column>
          <el-table-column label="操作" width="160">
            <template #default="{ row }">
              <el-button link type="primary" @click="openStore(row)">编辑</el-button>
              <el-button link @click="toggleStore(row)">{{ row.status === 'active' ? '停用' : '启用' }}</el-button>
            </template>
          </el-table-column>
        </el-table>
      </el-tab-pane>

      <el-tab-pane label="账号管理" name="users">
        <div class="toolbar">
          <el-button type="primary" size="small" @click="openUser()">新增账号</el-button>
          <el-button size="small" @click="loadUsers">刷新</el-button>
        </div>
        <el-table :data="users" size="small" v-loading="loading">
          <el-table-column prop="id" label="ID" width="60" />
          <el-table-column prop="name" label="姓名" />
          <el-table-column prop="email" label="邮箱" />
          <el-table-column prop="tenant_id" label="租户" width="80" />
          <el-table-column prop="store_id" label="门店" width="80" />
          <el-table-column prop="status" label="状态" width="90" />
          <el-table-column label="操作" width="220">
            <template #default="{ row }">
              <el-button link type="primary" @click="openUser(row)">编辑</el-button>
              <el-button link @click="resetPassword(row)">重置密码</el-button>
              <el-button link @click="openRoles(row)">角色</el-button>
            </template>
          </el-table-column>
        </el-table>
      </el-tab-pane>

      <el-tab-pane label="角色权限矩阵" name="roles">
        <el-table :data="roles" size="small">
          <el-table-column prop="name" label="角色" />
          <el-table-column label="权限">
            <template #default="{ row }">
              <el-tag v-for="p in row.permissions" :key="p.id" size="small" style="margin: 2px">{{ p.name }}</el-tag>
            </template>
          </el-table-column>
          <el-table-column label="操作" width="100">
            <template #default="{ row }"><el-button link type="primary" @click="openRole(row)">配置</el-button></template>
          </el-table-column>
        </el-table>
      </el-tab-pane>
    </el-tabs>

    <el-dialog v-model="storeDialog" :title="storeForm.id ? '编辑门店' : '新增门店'" width="520px">
      <el-form :model="storeForm" label-width="100px">
        <el-form-item label="名称" required><el-input v-model="storeForm.name" /></el-form-item>
        <el-form-item label="编码" required><el-input v-model="storeForm.code" :disabled="!!storeForm.id" /></el-form-item>
        <el-form-item label="租户 ID"><el-input-number v-model="storeForm.tenant_id" :min="1" /></el-form-item>
        <el-form-item label="城市"><el-input v-model="storeForm.city" /></el-form-item>
        <el-form-item label="电话"><el-input v-model="storeForm.phone" /></el-form-item>
        <el-form-item label="状态">
          <el-select v-model="storeForm.status"><el-option label="启用" value="active" /><el-option label="停用" value="suspended" /></el-select>
        </el-form-item>
      </el-form>
      <template #footer><el-button @click="storeDialog = false">取消</el-button><el-button type="primary" @click="saveStore">保存</el-button></template>
    </el-dialog>

    <el-dialog v-model="userDialog" :title="userForm.id ? '编辑账号' : '新增账号'" width="520px">
      <el-form :model="userForm" label-width="100px">
        <el-form-item label="姓名" required><el-input v-model="userForm.name" /></el-form-item>
        <el-form-item label="邮箱" required><el-input v-model="userForm.email" :disabled="!!userForm.id" /></el-form-item>
        <el-form-item v-if="!userForm.id" label="初始密码" required><el-input v-model="userForm.password" type="password" show-password /></el-form-item>
        <el-form-item label="租户 ID"><el-input-number v-model="userForm.tenant_id" :min="0" /></el-form-item>
        <el-form-item label="门店 ID"><el-input-number v-model="userForm.store_id" :min="0" /></el-form-item>
        <el-form-item label="状态">
          <el-select v-model="userForm.status"><el-option label="启用" value="active" /><el-option label="停用" value="suspended" /></el-select>
        </el-form-item>
      </el-form>
      <template #footer><el-button @click="userDialog = false">取消</el-button><el-button type="primary" @click="saveUser">保存</el-button></template>
    </el-dialog>

    <el-dialog v-model="roleDialog" title="分配角色" width="420px">
      <el-checkbox-group v-model="userRoles">
        <el-checkbox v-for="r in roles" :key="r.id" :value="r.name">{{ r.name }}</el-checkbox>
      </el-checkbox-group>
      <template #footer><el-button @click="roleDialog = false">取消</el-button><el-button type="primary" @click="saveUserRoles">保存</el-button></template>
    </el-dialog>

    <el-dialog v-model="permDialog" title="编辑角色权限" width="560px">
      <el-checkbox-group v-model="rolePermissions">
        <el-checkbox v-for="p in permissions" :key="p.id" :value="p.name" style="width: 200px">{{ p.name }}</el-checkbox>
      </el-checkbox-group>
      <template #footer><el-button @click="permDialog = false">取消</el-button><el-button type="primary" @click="saveRole">保存</el-button></template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { orgApi } from '../../api'

const tab = ref('stores')
const loading = ref(false)
const stores = ref<any[]>([])
const users = ref<any[]>([])
const roles = ref<any[]>([])
const permissions = ref<any[]>([])

const storeDialog = ref(false)
const userDialog = ref(false)
const roleDialog = ref(false)
const permDialog = ref(false)
const storeForm = reactive<any>({})
const userForm = reactive<any>({})
const userRoles = ref<string[]>([])
const rolePermissions = ref<string[]>([])
const currentUser = ref<any>(null)
const currentRole = ref<any>(null)

async function loadStores() {
  loading.value = true
  try { stores.value = ((await orgApi.stores()) as any).data || [] } finally { loading.value = false }
}
async function loadUsers() {
  loading.value = true
  try { users.value = ((await orgApi.users()) as any).data || [] } finally { loading.value = false }
}
async function loadRoles() {
  const [r, p]: any[] = await Promise.all([orgApi.roles(), orgApi.permissions()])
  roles.value = r.data || []
  permissions.value = p.data || []
}
function loadAll() { loadStores(); loadUsers(); loadRoles() }

function openStore(row?: any) {
  Object.assign(storeForm, row ? { ...row } : { name: '', code: '', tenant_id: undefined, city: '', phone: '', status: 'active' })
  storeDialog.value = true
}
async function saveStore() {
  if (storeForm.id) await orgApi.updateStore(storeForm.id, storeForm)
  else await orgApi.createStore(storeForm)
  ElMessage.success('已保存'); storeDialog.value = false; await loadStores()
}
async function toggleStore(row: any) {
  await orgApi.toggleStore(row.id)
  ElMessage.success('状态已切换'); await loadStores()
}
function openUser(row?: any) {
  Object.assign(userForm, row ? { ...row } : { name: '', email: '', password: '', tenant_id: undefined, store_id: undefined, status: 'active' })
  userDialog.value = true
}
async function saveUser() {
  if (userForm.id) await orgApi.updateUser(userForm.id, userForm)
  else await orgApi.createUser(userForm)
  ElMessage.success('已保存'); userDialog.value = false; await loadUsers()
}
async function resetPassword(row: any) {
  const { value } = await ElMessageBox.prompt('输入新密码（至少 8 位）', '重置密码', { inputType: 'password' })
  await orgApi.resetPassword(row.id, { password: value })
  ElMessage.success('密码已重置，原登录令牌已失效')
}
function openRoles(row: any) {
  currentUser.value = row
  userRoles.value = (row.roles || []).map((r: any) => r.name)
  roleDialog.value = true
}
async function saveUserRoles() {
  await orgApi.syncUserRoles(currentUser.value.id, { roles: userRoles.value })
  ElMessage.success('角色已更新'); roleDialog.value = false; await loadUsers()
}
function openRole(row: any) {
  currentRole.value = row
  rolePermissions.value = (row.permissions || []).map((p: any) => p.name)
  permDialog.value = true
}
async function saveRole() {
  await orgApi.updateRole(currentRole.value.id, { permissions: rolePermissions.value })
  ElMessage.success('权限矩阵已更新'); permDialog.value = false; await loadRoles()
}

onMounted(loadAll)
</script>

<style scoped>
.page { background: #fff; padding: 20px; min-height: 100%; }
.page-header h2 { margin: 0 0 16px; font-size: 18px; }
.toolbar { margin-bottom: 12px; display: flex; gap: 8px; }
</style>
