<template>
  <div class="page">
    <div class="page-header"><h2>AI 生成合成内容标识配置</h2><el-button @click="load">刷新</el-button></div>
    <el-alert
      type="warning"
      :closable="false"
      title="依据《人工智能生成合成内容标识办法》（2025-09-01 施行）：输出图片须包含显式标识与隐式元数据标识，商用前请确认文案与字段符合监管要求。"
      style="margin-bottom: 16px"
    />

    <el-card v-for="cfg in configs" :key="cfg.id" :header="cfg.tenant_id ? `租户 #${cfg.tenant_id} 专属配置` : '全局默认配置'" style="margin-bottom: 16px">
      <el-form :model="cfg" label-width="140px">
        <el-form-item label="显式水印开关">
          <el-switch v-model="cfg.explicit_enabled" />
        </el-form-item>
        <el-form-item label="显式标识文案">
          <el-input v-model="cfg.explicit_text" maxlength="100" />
        </el-form-item>
        <el-form-item label="水印位置">
          <el-select v-model="cfg.explicit_position">
            <el-option label="右下角" value="bottom_right" />
            <el-option label="左下角" value="bottom_left" />
            <el-option label="右上角" value="top_right" />
            <el-option label="左上角" value="top_left" />
          </el-select>
        </el-form-item>
        <el-form-item label="字号 / 颜色">
          <el-input-number v-model="cfg.explicit_font_size" :min="12" :max="48" />
          <el-color-picker v-model="cfg.explicit_color" style="margin-left: 12px" />
        </el-form-item>
        <el-form-item label="隐式元数据开关">
          <el-switch v-model="cfg.implicit_enabled" />
        </el-form-item>
        <el-form-item label="隐式字段 JSON">
          <el-input v-model="cfg.implicitFieldsJson" type="textarea" :rows="3" />
        </el-form-item>
        <el-form-item>
          <el-button type="primary" @click="save(cfg)">保存配置</el-button>
        </el-form-item>
      </el-form>
    </el-card>
  </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { ElMessage } from 'element-plus'
import { complianceApi } from '../../api'

const configs = ref<any[]>([])

async function load() {
  const res: any = await complianceApi.labelConfigs()
  configs.value = (res.data || []).map((c: any) => ({
    ...c,
    implicitFieldsJson: JSON.stringify(c.implicit_fields || {}, null, 2),
  }))
}

async function save(cfg: any) {
  try {
    const payload = {
      explicit_enabled: cfg.explicit_enabled,
      explicit_text: cfg.explicit_text,
      explicit_position: cfg.explicit_position,
      explicit_font_size: cfg.explicit_font_size,
      explicit_color: cfg.explicit_color,
      implicit_enabled: cfg.implicit_enabled,
      implicit_fields: JSON.parse(cfg.implicitFieldsJson || '{}'),
    }
    await complianceApi.updateLabelConfig(cfg.id, payload)
    ElMessage.success('已保存')
    load()
  } catch (e: any) { ElMessage.error(e?.message || '保存失败，请检查 JSON 格式') }
}

onMounted(load)
</script>
