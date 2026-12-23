<template>
  <div class="page">
    <div class="page-header"><h2>计费与套餐</h2></div>
    <el-tabs v-model="tab">
      <el-tab-pane label="套餐定义" name="plans">
        <div class="toolbar"><el-button type="primary" size="small" @click="planDialog = true">新增套餐</el-button><el-button size="small" @click="loadPlans">刷新</el-button></div>
        <el-table :data="plans" size="small">
          <el-table-column prop="code" label="编码" />
          <el-table-column prop="name" label="名称" />
          <el-table-column prop="type" label="类型" width="90" />
          <el-table-column prop="quota" label="额度(张)" width="100" />
          <el-table-column prop="price" label="价格" width="90" />
          <el-table-column prop="validity_days" label="有效期(天)" width="100" />
          <el-table-column prop="status" label="状态" width="90" />
          <el-table-column label="操作" width="90">
            <template #default="{ row }"><el-button link type="primary" @click="editPlan(row)">编辑</el-button></template>
          </el-table-column>
        </el-table>
      </el-tab-pane>

      <el-tab-pane label="订阅与开通" name="subs">
        <div class="toolbar"><el-button type="primary" size="small" @click="openSubDialog = true">线下开通套餐</el-button></div>
        <el-table :data="subscriptions" size="small">
          <el-table-column prop="id" label="ID" width="60" />
          <el-table-column prop="tenant_id" label="租户" width="80" />
          <el-table-column label="套餐"><template #default="{ row }">{{ row.plan?.name || row.billing_plan_id }}</template></el-table-column>
          <el-table-column prop="quota_total" label="发放额度" width="100" />
          <el-table-column prop="quota_used" label="已用" width="80" />
          <el-table-column prop="status" label="状态" width="90" />
          <el-table-column prop="expired_at" label="到期" />
        </el-table>
      </el-tab-pane>

      <el-tab-pane label="退款" name="refunds">
        <div class="toolbar"><el-button type="primary" size="small" @click="refundDialog = true">申请退款</el-button></div>
        <el-table :data="refunds" size="small">
          <el-table-column prop="refund_no" label="退款单号" />
          <el-table-column prop="order_id" label="订单" width="80" />
          <el-table-column prop="amount" label="金额" width="90" />
          <el-table-column prop="reason" label="原因" show-overflow-tooltip />
          <el-table-column prop="status" label="状态" width="100" />
          <el-table-column label="操作" width="160">
            <template #default="{ row }">
              <template v-if="row.status === 'pending'">
                <el-button link type="primary" @click="approve(row)">通过</el-button>
                <el-button link @click="reject(row)">驳回</el-button>
              </template>
            </template>
          </el-table-column>
        </el-table>
      </el-tab-pane>

      <el-tab-pane label="发票" name="invoices">
        <div class="toolbar"><el-button type="primary" size="small" @click="invoiceDialog = true">申请开票</el-button></div>
        <el-table :data="invoices" size="small">
          <el-table-column prop="invoice_no" label="票号" />
          <el-table-column prop="title" label="抬头" />
          <el-table-column prop="amount" label="金额" width="90" />
          <el-table-column prop="status" label="状态" width="90" />
          <el-table-column label="操作" width="100">
            <template #default="{ row }">
              <el-button v-if="row.status === 'pending'" link type="primary" @click="issue(row)">开具</el-button>
            </template>
          </el-table-column>
        </el-table>
      </el-tab-pane>

      <el-tab-pane label="对账单" name="statement">
        <el-button size="small" @click="loadStatement">生成对账单</el-button>
        <pre class="json" v-if="statement">{{ JSON.stringify(statement, null, 2) }}</pre>
      </el-tab-pane>
    </el-tabs>

    <el-dialog v-model="planDialog" title="套餐定义" width="520px">
      <el-form :model="planForm" label-width="110px">
        <el-form-item label="编码" required><el-input v-model="planForm.code" :disabled="!!planForm.id" /></el-form-item>
        <el-form-item label="名称" required><el-input v-model="planForm.name" /></el-form-item>
        <el-form-item label="赠送额度"><el-input-number v-model="planForm.quota" :min="0" /></el-form-item>
        <el-form-item label="价格"><el-input-number v-model="planForm.price" :min="0" :precision="2" /></el-form-item>
        <el-form-item label="有效天数"><el-input-number v-model="planForm.validity_days" :min="1" /></el-form-item>
        <el-form-item label="状态"><el-select v-model="planForm.status"><el-option label="启用" value="active" /><el-option label="停用" value="inactive" /></el-select></el-form-item>
      </el-form>
      <template #footer><el-button @click="planDialog = false">取消</el-button><el-button type="primary" @click="savePlan">保存</el-button></template>
    </el-dialog>

    <el-dialog v-model="openSubDialog" title="线下开通套餐" width="440px">
      <el-form :model="subForm" label-width="100px">
        <el-form-item label="租户 ID" required><el-input-number v-model="subForm.tenant_id" :min="1" /></el-form-item>
        <el-form-item label="套餐" required>
          <el-select v-model="subForm.billing_plan_id" style="width: 100%">
            <el-option v-for="p in plans" :key="p.id" :label="p.name" :value="p.id" />
          </el-select>
        </el-form-item>
      </el-form>
      <template #footer><el-button @click="openSubDialog = false">取消</el-button><el-button type="primary" @click="openSubscription">开通</el-button></template>
    </el-dialog>

    <el-dialog v-model="refundDialog" title="申请退款" width="440px">
      <el-form :model="refundForm" label-width="90px">
        <el-form-item label="订单 ID" required><el-input-number v-model="refundForm.order_id" :min="1" /></el-form-item>
        <el-form-item label="金额" required><el-input-number v-model="refundForm.amount" :min="0.01" :precision="2" /></el-form-item>
        <el-form-item label="原因"><el-input v-model="refundForm.reason" /></el-form-item>
      </el-form>
      <template #footer><el-button @click="refundDialog = false">取消</el-button><el-button type="primary" @click="createRefund">提交</el-button></template>
    </el-dialog>

    <el-dialog v-model="invoiceDialog" title="申请开票" width="480px">
      <el-form :model="invoiceForm" label-width="90px">
        <el-form-item label="订单 ID"><el-input-number v-model="invoiceForm.order_id" :min="1" /></el-form-item>
        <el-form-item label="金额" required><el-input-number v-model="invoiceForm.amount" :min="0.01" :precision="2" /></el-form-item>
        <el-form-item label="抬头" required><el-input v-model="invoiceForm.title" /></el-form-item>
        <el-form-item label="税号"><el-input v-model="invoiceForm.tax_no" /></el-form-item>
        <el-form-item label="类型"><el-select v-model="invoiceForm.type"><el-option label="企业" value="company" /><el-option label="个人" value="personal" /><el-option label="专票" value="vat" /></el-select></el-form-item>
      </el-form>
      <template #footer><el-button @click="invoiceDialog = false">取消</el-button><el-button type="primary" @click="createInvoice">提交</el-button></template>
    </el-dialog>
  </div>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { ElMessage } from 'element-plus'
import { billingApi } from '../../api'

const tab = ref('plans')
const plans = ref<any[]>([])
const subscriptions = ref<any[]>([])
const refunds = ref<any[]>([])
const invoices = ref<any[]>([])
const statement = ref<any>(null)
const planDialog = ref(false)
const openSubDialog = ref(false)
const refundDialog = ref(false)
const invoiceDialog = ref(false)
const planForm = reactive<any>({})
const subForm = reactive<any>({})
const refundForm = reactive<any>({})
const invoiceForm = reactive<any>({})

async function loadPlans() { plans.value = ((await billingApi.plans()) as any).data || [] }
async function loadSubs() { subscriptions.value = ((await billingApi.subscriptions()) as any).data || [] }
async function loadRefunds() { refunds.value = ((await billingApi.refunds()) as any).data || [] }
async function loadInvoices() { invoices.value = ((await billingApi.invoices()) as any).data || [] }
async function loadStatement() { statement.value = ((await billingApi.statement()) as any).data }
function loadAll() { loadPlans(); loadSubs(); loadRefunds(); loadInvoices() }

function editPlan(row: any) { Object.assign(planForm, { ...row }); planDialog.value = true }
async function savePlan() {
  if (planForm.id) await billingApi.updatePlan(planForm.id, planForm)
  else await billingApi.createPlan(planForm)
  ElMessage.success('已保存'); planDialog.value = false; await loadPlans()
}
async function openSubscription() {
  await billingApi.openSubscription(subForm)
  ElMessage.success('套餐已开通，额度已发放'); openSubDialog.value = false; await loadSubs()
}
async function createRefund() {
  await billingApi.createRefund(refundForm)
  ElMessage.success('退款申请已提交'); refundDialog.value = false; await loadRefunds()
}
async function approve(row: any) { await billingApi.approveRefund(row.id); ElMessage.success('退款已入账'); await loadRefunds() }
async function reject(row: any) { await billingApi.rejectRefund(row.id); ElMessage.success('已驳回'); await loadRefunds() }
async function createInvoice() {
  await billingApi.createInvoice(invoiceForm)
  ElMessage.success('开票申请已提交'); invoiceDialog.value = false; await loadInvoices()
}
async function issue(row: any) { await billingApi.issueInvoice(row.id); ElMessage.success('发票已开具'); await loadInvoices() }

onMounted(loadAll)
</script>

<style scoped>
.page { background: #fff; padding: 20px; min-height: 100%; }
.page-header h2 { margin: 0 0 16px; font-size: 18px; }
.toolbar { margin-bottom: 12px; display: flex; gap: 8px; }
.json { background: #f3f4f6; padding: 12px; border-radius: 6px; font-size: 12px; }
</style>
