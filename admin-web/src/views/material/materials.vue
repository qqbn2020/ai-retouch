<template>
  <div class="page">
    <div class="page-header"><h2>素材与服务组合</h2></div>
    <el-tabs v-model="tab">
      <el-tab-pane label="素材模板" name="templates">
        <div class="toolbar">
          <el-upload :show-file-list="false" :http-request="uploadFile" accept="image/*,.cube">
            <el-button size="small">上传素材文件</el-button>
          </el-upload>
          <el-button type="primary" size="small" @click="openTemplate()">新增记录</el-button>
        </div>
        <el-table :data="templates" size="small">
          <el-table-column prop="id" label="ID" width="60" />
          <el-table-column prop="name" label="名称" />
          <el-table-column prop="type" label="类型" width="130" />
          <el-table-column prop="file_path" label="路径" show-overflow-tooltip />
          <el-table-column prop="tenant_id" label="租户" width="80" />
          <el-table-column prop="status" label="状态" width="90" />
          <el-table-column label="操作" width="140">
            <template #default="{ row }">
              <el-button link type="primary" @click="openTemplate(row)">编辑</el-button>
              <el-button link type="danger" @click="removeTemplate(row)">删除</el-button>
            </template>
          </el-table-column>
        </el-table>
      </el-tab-pane>

      <el-tab-pane label="服务组合套餐" name="packages">
        <div class="toolbar"><el-button type="primary" size="small" @click="openPackage()">新增组合</el-button></div>
        <el-table :data="packages" size="small">
          <el-table-column prop="code" label="编码" />
          <el-table-column prop="name" label="名称" />
          <el-table-column prop="scene" label="场景" width="100" />
          <el-table-column label="能力组合"><template #default="{ row }"><el-tag v-for="c in row.capabilities" :key="c" size="small" style="margin: 2px">{{ c }}</el-tag></template></el-table-column>
          <el-table-column prop="price" label="单价" width="90" />
          <el-table-column prop="status" label="状态" width="90" />
          <el-table-column label="操作" width="90"><template #default="{ row }"><el-button link type="primary" @click="openPackage(row)">编辑</el-button></template></el-table-column>
        </el-table>
      </el-tab-pane>
    </el-tabs>

    <el-dialog v-model="templateDialog" title="素材记录" width="520px">
      <el-form :model="templateForm" label-width="100px">
        <el-form-item label="名称" required><el-input v-model="templateForm.name" /></el-form-item>
        <el-form-item label="类型" required>
          <el-select v-model="templateForm.type">
            <el-option label="背景图" value="background" /><el-option label="LUT 滤镜" value="lut" />
            <el-option label="特效模板" value="effect" /><el-option label="证件照版式" value="id_photo_layout" />
          </el-select>
        </el-form-item>
        <el-form-item label="文件路径" required><el-input v-model="templateForm.file_path" placeholder="materials/0/background/xxx.png" /></el-form-item>
        <el-form-item label="状态"><el-select v-model="templateForm.status"><el-option label="启用" value="active" /><el-option label="停用" value="inactive" /></el-select></el-form-item>
        <el-form-item label="排序"><el-input-number v-model="templateForm.sort_order" :min="0" /></el-form-item>
      </el-form>
      <template #footer><el-button @click="templateDialog = false">取消</el-button><el-button type="primary" @click="saveTemplate">保存</el-button></template>
    </el-dialog>

    <el-dialog v-model="packageDialog" title="服务组合" width="560px">
      <el-form :model="packageForm" label-width="100px">
        <el-form-item label="编码" required><el-input v-model="packageForm.code" :disabled="!!packageForm.id" /></el-form-item>
        <el-form-item label="名称" required><el-input v-model="packageForm.name" /></el-form-item>
        <el-form-item label="场景"><el-select v-model="packageForm.scene" clearable><el-option label="婚纱" value="wedding" /><el-option label="写真" value="portrait" /><el-option label="证件照" value="id_photo" /></el-select></el-form-item>
        <el-form-item label="能力组合" required>
          <el-select v-model="packageForm.capabilities" multiple filterable allow-create style="width: 100%" placeholder="按顺序链式执行">
            <el-option v-for="c in capabilities" :key="c.code" :label="c.name" :value="c.code" />
          </el-select>
        </el-form-item>
        <el-form-item label="单价"><el-input-number v-model="packageForm.price" :min="0" :precision="2" /></el-form-item>
        <el-form-item label="状态"><el-select v-model="packageForm.status"><el-option label="启用" value="active" /><el-option label="停用" value="inactive" /></el-select></el-form-item>
      </el-form>
      <template #footer><el-button @click="packageDialog = false">取消</el-button><el-button type="primary" @click="savePackage">保存</el-button></template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { aiApi, materialApi } from '../../api'

const tab = ref('templates')
const templates = ref<any[]>([])
const packages = ref<any[]>([])
const capabilities = ref<any[]>([])
const templateDialog = ref(false)
const packageDialog = ref(false)
const templateForm = reactive<any>({})
const packageForm = reactive<any>({})

async function loadTemplates() { templates.value = ((await materialApi.templates()) as any).data || [] }
async function loadPackages() { packages.value = ((await materialApi.packages()) as any).data || [] }
async function loadCapabilities() { capabilities.value = ((await aiApi.capabilities()) as any).data || [] }
function loadAll() { loadTemplates(); loadPackages(); loadCapabilities() }

async function uploadFile(options: any) {
  const form = new FormData()
  form.append('file', options.file)
  form.append('type', templateForm.type || 'background')
  const res: any = await materialApi.uploadTemplate(form)
  Object.assign(templateForm, { file_path: res.path })
  templateDialog.value = true
  ElMessage.success('素材已上传，请补充名称与类型后保存')
}
function openTemplate(row?: any) {
  Object.assign(templateForm, row ? { ...row } : { name: '', type: 'background', file_path: '', status: 'active', sort_order: 0 })
  templateDialog.value = true
}
async function saveTemplate() {
  if (templateForm.id) await materialApi.updateTemplate(templateForm.id, templateForm)
  else await materialApi.createTemplate(templateForm)
  ElMessage.success('已保存'); templateDialog.value = false; await loadTemplates()
}
async function removeTemplate(row: any) {
  await ElMessageBox.confirm('确认删除该素材？', '提示', { type: 'warning' })
  await materialApi.deleteTemplate(row.id)
  ElMessage.success('已删除'); await loadTemplates()
}
function openPackage(row?: any) {
  Object.assign(packageForm, row ? { ...row } : { code: '', name: '', scene: '', capabilities: [], price: 0, status: 'active' })
  packageDialog.value = true
}
async function savePackage() {
  if (packageForm.id) await materialApi.updatePackage(packageForm.id, packageForm)
  else await materialApi.createPackage(packageForm)
  ElMessage.success('已保存'); packageDialog.value = false; await loadPackages()
}

onMounted(loadAll)
</script>

<style scoped>
.page { background: #fff; padding: 20px; min-height: 100%; }
.page-header h2 { margin: 0 0 16px; font-size: 18px; }
.toolbar { margin-bottom: 12px; display: flex; gap: 8px; }
</style>
