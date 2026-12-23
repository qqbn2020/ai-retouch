<template>
  <div class="page">
    <div class="page-header"><h2>模型映射与路由策略</h2></div>

    <el-tabs v-model="tab">
      <el-tab-pane label="模型映射" name="mappings">
        <div class="toolbar">
          <el-button type="primary" @click="mapDialog = true">新增映射</el-button>
          <el-button @click="load">刷新</el-button>
        </div>
        <el-table :data="mappings" size="small">
          <el-table-column prop="provider.name" label="供应商" />
          <el-table-column prop="capability_code" label="能力编码" />
          <el-table-column prop="model_id" label="模型 ID" />
          <el-table-column prop="model_name" label="模型名称" />
          <el-table-column prop="unit_price" label="单价" width="90" />
          <el-table-column prop="quality_score" label="质量分" width="80" />
          <el-table-column prop="status" label="状态" width="80" />
          <el-table-column label="操作" width="80">
            <template #default="{ row }">
              <el-button link type="danger" @click="delMapping(row)">删除</el-button>
            </template>
          </el-table-column>
        </el-table>
      </el-tab-pane>

      <el-tab-pane label="路由策略" name="rules">
        <div class="toolbar">
          <el-button type="primary" @click="ruleDialog = true">新增规则</el-button>
          <el-button @click="load">刷新</el-button>
        </div>
        <el-table :data="rules" size="small">
          <el-table-column prop="capability_code" label="能力编码" />
          <el-table-column prop="tenant_id" label="租户" width="80" />
          <el-table-column prop="store_id" label="门店" width="80" />
          <el-table-column prop="scene" label="场景" width="100" />
          <el-table-column prop="strategy" label="策略" width="120" />
          <el-table-column prop="fallback_action" label="降级" width="100" />
          <el-table-column label="候选">
            <template #default="{ row }"><code>{{ JSON.stringify(row.rules) }}</code></template>
          </el-table-column>
          <el-table-column label="操作" width="150">
            <template #default="{ row }">
              <el-button link type="danger" @click="delRule(row)">删除</el-button>
            </template>
          </el-table-column>
        </el-table>
      </el-tab-pane>
    </el-tabs>

    <el-dialog v-model="mapDialog" title="新增模型映射" width="520px">
      <el-form :model="mapForm" label-width="110px">
        <el-form-item label="供应商">
          <el-select v-model="mapForm.ai_provider_id" filterable>
            <el-option v-for="p in providers" :key="p.id" :label="p.name" :value="p.id" />
          </el-select>
        </el-form-item>
        <el-form-item label="能力编码">
          <el-select v-model="mapForm.capability_code" filterable>
            <el-option v-for="c in capabilities" :key="c.code" :label="`${c.name} (${c.code})`" :value="c.code" />
          </el-select>
        </el-form-item>
        <el-form-item label="模型 ID"><el-input v-model="mapForm.model_id" /></el-form-item>
        <el-form-item label="模型名称"><el-input v-model="mapForm.model_name" /></el-form-item>
        <el-form-item label="单价"><el-input-number v-model="mapForm.unit_price" :precision="4" :min="0" :step="0.01" /></el-form-item>
        <el-form-item label="默认参数 JSON"><el-input v-model="mapForm.paramsJson" type="textarea" :rows="2" /></el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="mapDialog = false">取消</el-button>
        <el-button type="primary" @click="saveMapping">保存</el-button>
      </template>
    </el-dialog>

    <el-dialog v-model="ruleDialog" title="新增路由策略" width="560px">
      <el-form :model="ruleForm" label-width="110px">
        <el-form-item label="能力编码">
          <el-select v-model="ruleForm.capability_code" filterable>
            <el-option v-for="c in capabilities" :key="c.code" :label="`${c.name} (${c.code})`" :value="c.code" />
          </el-select>
        </el-form-item>
        <el-form-item label="策略">
          <el-select v-model="ruleForm.strategy">
            <el-option label="优先级" value="priority" />
            <el-option label="权重" value="weighted" />
            <el-option label="轮询" value="round_robin" />
          </el-select>
        </el-form-item>
        <el-form-item label="场景">
          <el-input v-model="ruleForm.scene" placeholder="wedding / portrait / id_photo，留空为通用" />
        </el-form-item>
        <el-form-item label="降级动作"><el-input v-model="ruleForm.fallback_action" /></el-form-item>
        <el-form-item label="候选 JSON">
          <el-input v-model="ruleForm.rulesJson" type="textarea" :rows="4" placeholder='[{"provider_id":1,"model_id":"mock-v1","priority":1,"weight":100}]' />
        </el-form-item>
      </el-form>
      <template #footer>
        <el-button @click="ruleDialog = false">取消</el-button>
        <el-button type="primary" @click="saveRule">保存</el-button>
      </template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { aiApi } from '../../api'

const tab = ref('mappings')
const mappings = ref<any[]>([])
const rules = ref<any[]>([])
const providers = ref<any[]>([])
const capabilities = ref<any[]>([])
const mapDialog = ref(false)
const ruleDialog = ref(false)
const mapForm = reactive<any>({ paramsJson: '' })
const ruleForm = reactive<any>({ rulesJson: '[]', strategy: 'priority', fallback_action: 'original' })

async function load() {
  const [m, r, p, c] = await Promise.all([
    aiApi.mappings(), aiApi.routingRules(), aiApi.providers(), aiApi.capabilities(),
  ])
  mappings.value = (m as any).data || []
  rules.value = (r as any).data || []
  providers.value = (p as any).data || []
  capabilities.value = (c as any).data || []
}

async function saveMapping() {
  try {
    const payload = { ...mapForm, params: mapForm.paramsJson ? JSON.parse(mapForm.paramsJson) : {} }
    delete payload.paramsJson
    await aiApi.createMapping(payload)
    ElMessage.success('已保存')
    mapDialog.value = false
    load()
  } catch (e: any) { ElMessage.error(e?.message || '保存失败') }
}

async function saveRule() {
  try {
    const payload = { ...ruleForm, rules: JSON.parse(ruleForm.rulesJson || '[]') }
    delete payload.rulesJson
    await aiApi.createRoutingRule(payload)
    ElMessage.success('已保存')
    ruleDialog.value = false
    load()
  } catch (e: any) { ElMessage.error(e?.message || '保存失败') }
}

async function delMapping(row: any) {
  await ElMessageBox.confirm('确认删除该模型映射？', '提示', { type: 'warning' })
  await aiApi.deleteMapping(row.id)
  load()
}

async function delRule(row: any) {
  await ElMessageBox.confirm('确认删除该路由策略？', '提示', { type: 'warning' })
  await aiApi.deleteRoutingRule(row.id)
  load()
}

onMounted(load)
</script>

<style scoped>code { font-size: 12px; }</style>
