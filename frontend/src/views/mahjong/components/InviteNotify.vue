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

<script setup>
defineProps({
  invite: { type: Object, required: true },
  countdown: { type: Number, default: 0 }
})
defineEmits(['accept', 'reject'])
</script>
