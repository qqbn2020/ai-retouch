<template>
  <div class="page">
    <div class="page-header">
      <h2>批次工作台</h2>
      <el-button type="primary" @click="dialog = true">新建批次</el-button>
    </div>

    <div class="toolbar">
      <el-select v-model="filter.status" placeholder="状态" clearable style="width: 140px" @change="load">
        <el-option v-for="s in statuses" :key="s" :label="s" :value="s" />
      </el-select>
      <el-button @click="load">刷新</el-button>
    </div>

    <el-table :data="rows" v-loading="loading" size="small">
      <el-table-column prop="batch_no" label="批次号" width="180" />
      <el-table-column prop="name" label="批次名称" />
      <el-table-column prop="scene" label="场景" width="100" />
      <el-table-column label="能力组合">
        <template #default="{ row }">{{ (row.capabilities || []).join(' → ') }}</template>
      </el-table-column>
      <el-table-column prop="total_images" label="图片数" width="80" />
      <el-table-column prop="success_images" label="成功" width="70" />
      <el-table-column prop="failed_images" label="失败" width="70" />
      <el-table-column prop="status" label="状态" width="100">
        <template #default="{ row }">
          <el-tag :type="tagType(row.status)">{{ row.status }}</el-tag>
        </template>
      </el-table-column>
      <el-table-column prop="created_at" label="创建时间" width="170" />
      <el-table-column label="操作" width="100">
        <template #default="{ row }">
          <el-button link type="primary" @click="router.push(`/workbench/batches/${row.id}`)">进入</el-button>
        </template>
      </el-table-column>
    </el-table>

    <el-pagination
      style="margin-top: 14px; justify-content: flex-end"
      layout="total, prev, pager, next"
      :total="total"
      v-model:current-page="filter.page"
      @current-change="load"
    />

    <el-dialog v-model="dialog" title="新建修图批次" width="560px">
      <el-form :model="form" label-width="110px">
        <el-form-item label="批次名称" required><el-input v-model="form.name" /></el-form-item>
        <el-form-item label="场景">
          <el-select v-model="form.scene" clearable>
            <el-option label="婚纱照" value="wedding" />
            <el-option label="写真" value="portrait" />
            <el-option label="证件照" value="id_photo" />
          </el-select>
        </el-form-item>
        <el-form-item label="预设模板">
          <el-select v-model="form.preset_id" clearable>
            <el-option v-for="p in presets" :key="p.id" :label="p.name" :value="p.id" />
          </el-select>
        </el-form-item>
        <el-form-item label="能力组合">
          <el-select v-model="form.capabilities" multiple filterable>
            <el-option v-for="c in capabilities" :key="c.code" :label="c.name" :value="c.code" />
          </el-select>
        </el-form-item>
        <el-form-item label="备注"><el-input v-model="form.notes" type="textarea" :rows="2" /></el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="dialog = false">取消</el-button>
        <el-button type="primary" @click="create">创建</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { aiApi, batchApi } from '../../api'

const router = useRouter()
const rows = ref<any[]>([])
const total = ref(0)
const loading = ref(false)
const dialog = ref(false)
const presets = ref<any[]>([])
const capabilities = ref<any[]>([])
const statuses = ['created', 'processing', 'completed', 'failed', 'cancelled']
const filter = reactive<any>({ status: '', page: 1 })
const form = reactive<any>({ name: '', scene: '', capabilities: [], notes: '' })

function tagType(status: string) {
  return status === 'completed' ? 'success' : status === 'failed' ? 'danger' : status === 'processing' ? 'warning' : 'info'
}

async function load() {
  loading.value = true
  try {
    const res: any = await batchApi.list(filter)
    rows.value = res.data || []
    total.value = res.total || 0
  } finally { loading.value = false }
}

async function create() {
  const res: any = await batchApi.create(form)
  ElMessage.success('批次已创建')
  dialog.value = false
  router.push(`/workbench/batches/${res.id}`)
}

onMounted(async () => {
  load()
  const [p, c] = await Promise.all([aiApi.presets(), aiApi.capabilities()])
  presets.value = (p as any).data || []
  capabilities.value = (c as any).data || []
})
</script>
