<template>
  <div class="page" v-if="batch">
    <div class="page-header">
      <h2>{{ batch.name }} <small style="color:#9ca3af;font-size:13px">({{ batch.batch_no }})</small></h2>
      <div class="toolbar">
        <el-button type="primary" @click="start" :disabled="!batch.total_images || batch.status === 'processing'">启动批次</el-button>
        <el-button @click="retryFailed" :disabled="!batch.failed_images">失败重试</el-button>
        <el-button @click="downloadZip" :disabled="!batch.success_images">打包下载</el-button>
        <el-button @click="load">刷新</el-button>
      </div>
    </div>

    <el-card style="margin-bottom: 16px">
      <el-descriptions :column="5" size="small" border>
        <el-descriptions-item label="状态">{{ batch.status }}</el-descriptions-item>
        <el-descriptions-item label="场景">{{ batch.scene || '-' }}</el-descriptions-item>
        <el-descriptions-item label="能力组合">{{ (batch.capabilities || []).join(' → ') }}</el-descriptions-item>
        <el-descriptions-item label="图片总数">{{ progress.total_images }}</el-descriptions-item>
        <el-descriptions-item label="完成情况">{{ progress.success_images }} 成功 / {{ progress.failed_images }} 失败</el-descriptions-item>
      </el-descriptions>
      <el-progress :percentage="progress.percent" style="margin-top: 14px" :status="progress.failed_images ? 'exception' : undefined" />
    </el-card>

    <el-card header="上传图片（自动 SHA256 去重）">
      <el-upload
        :action="uploadUrl"
        :headers="{ Authorization: `Bearer ${token}` }"
        name="files[]"
        multiple
        :show-file-list="false"
        :on-success="onUploaded"
        :on-error="onUploadError"
      >
        <el-button type="primary" plain>选择图片上传</el-button>
        <template #tip><div class="tip">支持 JPEG/PNG/WebP，单张 ≤ 50MB</div></template>
      </el-upload>
    </el-card>

    <el-card header="图片明细" style="margin-top: 16px">
      <el-table :data="batch.images || []" size="small">
        <el-table-column prop="id" label="ID" width="65" />
        <el-table-column prop="original_name" label="原图" show-overflow-tooltip />
        <el-table-column prop="status" label="状态" width="100">
          <template #default="{ row }">
            <el-tag :type="row.status === 'succeeded' ? 'success' : row.status === 'failed' ? 'danger' : 'info'">{{ row.status }}</el-tag>
          </template>
        </el-table-column>
        <el-table-column prop="review_status" label="复核" width="90" />
        <el-table-column prop="error_message" label="错误" show-overflow-tooltip />
        <el-table-column label="操作" width="260">
          <template #default="{ row }">
            <el-button link type="primary" :disabled="!row.result_path" @click="compare(row)">对比</el-button>
            <el-button link @click="review(row, 'approved')">通过</el-button>
            <el-button link type="warning" @click="review(row, 'rejected')">退回</el-button>
            <el-button link @click="retouch(row)">微调</el-button>
          </template>
        </el-table-column>
      </el-table>
    </el-card>

    <el-dialog v-model="compareVisible" title="原图 / 结果对比" width="1000px">
      <div class="compare-box" v-if="current">
        <div style="flex:1">
          <div class="label">原图</div>
          <img :src="assetUrl(current.original_path)" />
        </div>
        <div style="flex:1">
          <div class="label">AI 结果（已加合规标识）</div>
          <img :src="assetUrl(current.result_path)" />
        </div>
      </div>
    </el-dialog>

    <el-dialog v-model="retouchVisible" title="单图微调" width="480px">
      <el-form :model="retouchForm" label-width="100px">
        <el-form-item label="能力编码"><el-input v-model="retouchForm.capability" /></el-form-item>
        <el-form-item label="参数 JSON"><el-input v-model="retouchForm.paramsJson" type="textarea" :rows="4" /></el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="retouchVisible = false">取消</el-button>
        <el-button type="primary" @click="submitRetouch">提交</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import { ElMessage } from 'element-plus'
import { assetUrl, batchApi } from '../../api'
import { getToken } from '../../api/request'

const route = useRoute()
const id = computed(() => Number(route.params.id))
const token = getToken()
const uploadUrl = computed(() => `/api/v1/batches/${id.value}/upload`)

const batch = ref<any>(null)
const progress = ref<any>({ total_images: 0, success_images: 0, failed_images: 0, percent: 0 })
const compareVisible = ref(false)
const retouchVisible = ref(false)
const current = ref<any>(null)
const retouchForm = reactive<any>({ capability: '', paramsJson: '{}' })
let timer: number | undefined

async function load() {
  batch.value = await batchApi.show(id.value)
  progress.value = await batchApi.progress(id.value)
}

function onUploaded(res: any) {
  ElMessage.success(`新增 ${res.added} 张，去重 ${res.duplicates} 张`)
  load()
}
function onUploadError() { ElMessage.error('上传失败') }

async function start() {
  await batchApi.start(id.value)
  ElMessage.success('批次已入队')
  load()
}

async function retryFailed() {
  const res: any = await batchApi.retryFailed(id.value)
  ElMessage.success(`已重试 ${res.requeued ?? 0} 张`)
  load()
}

async function downloadZip() {
  const res = await fetch(`/api/v1/batches/${id.value}/download`, {
    headers: { Authorization: `Bearer ${getToken()}` },
  })
  if (!res.ok) { ElMessage.error('打包下载失败'); return }
  const blob = await res.blob()
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = `${batch.value.batch_no}.zip`
  a.click()
  URL.revokeObjectURL(url)
}

function compare(row: any) { current.value = row; compareVisible.value = true }

async function review(row: any, status: string) {
  await batchApi.imageReview(row.id, { status })
  ElMessage.success('已更新复核状态')
  load()
}

function retouch(row: any) {
  current.value = row
  retouchForm.capability = (batch.value.capabilities || [])[0] || 'cutout'
  retouchForm.paramsJson = '{}'
  retouchVisible.value = true
}

async function submitRetouch() {
  try {
    await batchApi.imageRetouch(current.value.id, {
      capability: retouchForm.capability,
      params: JSON.parse(retouchForm.paramsJson || '{}'),
    })
    ElMessage.success('微调任务已提交')
    retouchVisible.value = false
    load()
  } catch (e: any) { ElMessage.error(e?.message || '提交失败') }
}

onMounted(() => {
  load()
  timer = window.setInterval(load, 5000)
})
onUnmounted(() => { if (timer) clearInterval(timer) })
</script>

<style scoped>
.tip { color: #9ca3af; font-size: 12px; margin-top: 6px; }
.label { font-size: 13px; color: #4b5563; margin-bottom: 6px; }
</style>
