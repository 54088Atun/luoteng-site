<template>
  <div class="mj-invite-overlay" @click.self="$emit('reject')">
    <div class="mj-invite-popup">
      <div class="mj-invite-icon">📨</div>
      <div class="mj-invite-title">好友邀请</div>
      <div class="mj-invite-msg">{{ invite.inviter_nickname }} 邀请你加入麻将房间</div>
      <div class="mj-invite-room">{{ invite.room_id || invite.roomId }}</div>
      <div class="mj-invite-countdown" :class="{ 'mj-invite-urgent': countdown <= 10 }">{{ countdown }}</div>
      <div class="mj-invite-actions">
        <button class="mj-invite-btn mj-invite-btn-accept" @click="$emit('accept')">接受邀请</button>
        <button class="mj-invite-btn mj-invite-btn-reject" @click="$emit('reject')">拒绝</button>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
// 只用到的字段显式声明；调用方传入的完整邀请对象结构上兼容即可
// countdown 保持原默认值 0（原为 props 默认值，TS 化后用 withDefaults 表达）
withDefaults(
  defineProps<{
    invite: { inviter_nickname?: string; room_id?: string; roomId?: string }
    countdown?: number
  }>(),
  { countdown: 0 }
)
defineEmits<{ accept: []; reject: [] }>()
</script>
