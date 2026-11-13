<template>
  <MahjongModal v-model="localVisible" wide>
    <h3>📅 每日签到</h3>
    <div class="mj-signin-container">
      <div class="mj-signin-left">
        <div class="mj-signin-calendar">
          <div class="mj-cal-header">
            <button class="mj-cal-nav" @click="changeMonth(-1)">◀</button>
            <span class="mj-cal-month">{{ calLabel }}</span>
            <button class="mj-cal-nav" @click="changeMonth(1)">▶</button>
          </div>
          <div class="mj-cal-weekdays">
            <span>日</span><span>一</span><span>二</span><span>三</span><span>四</span><span>五</span><span>六</span>
          </div>
          <div class="mj-cal-grid">
            <div v-for="n in firstDay" :key="'e' + n" class="mj-cal-cell mj-cal-empty"></div>
            <div
              v-for="d in daysInMonth"
              :key="d"
              class="mj-cal-cell"
              :class="{ 'mj-cal-signed': signedDates.includes(d), 'mj-cal-today': isToday(d) }"
              @click="isToday(d) && doSignin()"
            >
              {{ d }} <span v-if="signedDates.includes(d)" class="mj-cal-check">✓</span>
            </div>
          </div>
        </div>
        <div class="mj-signin-tip">今日签到可得 <strong>50</strong> 豆</div>
        <button class="mj-signin-btn" :disabled="signinDisabled" @click="doSignin">{{ signinBtnText }}</button>
      </div>
      <div class="mj-signin-right">
        <h4 class="mj-milestone-title">累积奖励</h4>
        <div class="mj-milestone-list">
          <div v-for="m in milestones" :key="m.days" class="mj-milestone-item" :class="{ 'mj-milestone-claimed': m.claimed, 'mj-milestone-ready': m.reachable && isCurrentMonth, 'mj-milestone-locked': !m.claimed && !(m.reachable && isCurrentMonth) }">
            <div class="mj-milestone-info">
              <span class="mj-milestone-label">累计签到 <strong>{{ m.days }}</strong> 天</span>
              <span class="mj-milestone-beans">{{ m.beans }} 豆</span>
            </div>
            <button v-if="m.reachable && isCurrentMonth && !m.claimed" class="mj-milestone-btn" @click="claimMilestone(m.days)">领取</button>
            <span v-else-if="m.claimed" class="mj-milestone-done">已领取</span>
          </div>
          <p v-if="!milestones.length" class="mj-milestone-empty">暂无数据</p>
        </div>
      </div>
    </div>
  </MahjongModal>
</template>

<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import { useMahjongStore } from '@/stores/mahjong'
import { useToast } from '@/composables/useToast'
import MahjongModal from './MahjongModal.vue'

/** 累积奖励档位 */
interface SigninMilestone {
  days: number
  beans: number
  claimed?: boolean
  reachable?: boolean
}

const props = defineProps<{ modelValue?: boolean }>()
const emit = defineEmits<{
  'update:modelValue': [value: boolean]
}>()
const store = useMahjongStore()
const toast = useToast()

const localVisible = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', !!v)
})

const calYear = ref(new Date().getFullYear())
const calMonth = ref(new Date().getMonth() + 1)
const signedDates = ref<number[]>([])
const signedCount = ref(0)
const todaySigned = ref(false)
const todayDay = ref(0)
const daysInMonth = ref(0)
const milestones = ref<SigninMilestone[]>([])

const calLabel = computed(() => `${calYear.value}年${calMonth.value}月`)
const isCurrentMonth = computed(() => {
  const now = new Date()
  return calYear.value === now.getFullYear() && calMonth.value === now.getMonth() + 1
})
const firstDay = computed(() => new Date(calYear.value, calMonth.value - 1, 1).getDay())
const signinDisabled = computed(() => !isCurrentMonth.value || todaySigned.value)
const signinBtnText = computed(() => {
  if (!isCurrentMonth.value) return '非当月不可签到'
  if (todaySigned.value) return '今日已签到 ✓'
  return '签 到'
})

function isToday(d: number) {
  return isCurrentMonth.value && d === todayDay.value && !signedDates.value.includes(d)
}

async function loadSigninData() {
  const res = await store.get(`${store.API_BASE}/signin.php?y=${calYear.value}&m=${calMonth.value}`)
  const data = res.data || res
  if (!data.ok) return
  todayDay.value = data.today
  daysInMonth.value = data.days_in_month
  signedDates.value = data.signed_dates || []
  signedCount.value = data.signed_count || 0
  todaySigned.value = data.today_signed
  milestones.value = data.milestones || []
  calYear.value = data.year
  calMonth.value = data.month
}

async function doSignin() {
  if (todaySigned.value) return
  const res = await store.post(`${store.API_BASE}/signin.php`, { action: 'sign' })
  const data = res.data || res
  if (data.error === 'already_signed') {
    toast.info('今日已签到！')
    return
  }
  if (!data.ok) {
    toast.error(data.error || '签到失败')
    return
  }
  toast.success(`签到成功！获得 ${data.reward} 豆`)
  await loadSigninData()
  await store.loadBeans()
}

async function claimMilestone(days: number) {
  const res = await store.post(`${store.API_BASE}/signin.php`, { action: 'claim_bonus', milestone: days })
  const data = res.data || res
  if (!data.ok) {
    toast.error(data.error || '领取失败')
    return
  }
  toast.success(`领取成功！获得 ${data.beans} 豆`)
  await loadSigninData()
  await store.loadBeans()
}

function changeMonth(delta: number) {
  calMonth.value += delta
  if (calMonth.value < 1) { calMonth.value = 12; calYear.value-- }
  if (calMonth.value > 12) { calMonth.value = 1; calYear.value++ }
  loadSigninData()
}

watch(localVisible, (v) => {
  if (v) loadSigninData()
})
</script>
