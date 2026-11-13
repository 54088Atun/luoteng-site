<template>
  <MahjongModal v-model="localVisible" wide>
    <h3>👥 好友</h3>
    <div class="mj-friend-tabs">
      <button class="mj-friend-tab" :class="{ active: tab === 'list' }" @click="tab = 'list'">好友列表</button>
      <button class="mj-friend-tab" :class="{ active: tab === 'add' }" @click="tab = 'add'">添加好友</button>
      <button class="mj-friend-tab" :class="{ active: tab === 'requests' }" @click="tab = 'requests'">
        好友申请<span v-if="incomingCount" class="mj-friend-badge">{{ incomingCount }}</span>
      </button>
    </div>

    <div v-if="tab === 'list'" class="mj-friend-panel">
      <p v-if="!friends.length" class="mj-friend-empty">还没有好友，去添加吧</p>
      <div v-for="f in friends" :key="f.friend_id" class="mj-friend-row">
        <span class="mj-friend-name">
          <span class="mj-friend-status-dot" :class="f.is_online ? 'mj-online' : 'mj-offline'"></span>
          {{ f.nickname }}
          <span class="mj-friend-status-text" :class="f.is_online ? 'mj-online-text' : 'mj-offline-text'">{{ f.is_online ? '在线' : '离线' }}</span>
        </span>
        <button class="mj-friend-remove" @click="removeFriend(f.friend_id, f.nickname)">删除</button>
      </div>
    </div>

    <div v-if="tab === 'add'" class="mj-friend-panel">
      <div class="mj-friend-search">
        <input v-model="searchNickname" type="text" placeholder="输入昵称搜索..." @keydown.enter="searchFriends">
        <button class="mj-friend-search-btn" @click="searchFriends">搜索</button>
      </div>
      <p v-if="searchLoading" class="mj-friend-empty">搜索中...</p>
      <div v-for="u in searchResults" :key="u.id" class="mj-friend-row">
        <span class="mj-friend-name">{{ u.nickname }}</span>
        <span v-if="u.relation === 'accepted'" class="mj-friend-status">已是好友</span>
        <span v-else-if="u.relation === 'pending'" class="mj-friend-status">申请中</span>
        <button v-else class="mj-friend-add" @click="sendRequest(u.id)">添加</button>
      </div>
      <p v-if="!searchResults.length && !searchLoading && searched" class="mj-friend-empty">未找到匹配用户</p>
    </div>

    <div v-if="tab === 'requests'" class="mj-friend-panel">
      <p v-if="!incoming.length" class="mj-friend-empty">暂无好友申请</p>
      <div v-for="inc in incoming" :key="inc.requester_uid" class="mj-friend-row">
        <span class="mj-friend-name">{{ inc.nickname }}</span>
        <div class="mj-friend-actions">
          <button class="mj-friend-accept" @click="acceptFriend(inc.requester_uid)">接受</button>
          <button class="mj-friend-reject" @click="rejectFriend(inc.requester_uid)">拒绝</button>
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

/** 好友列表行 */
interface FriendRow {
  friend_id: number
  nickname: string
  is_online?: boolean
}

/** 待处理的好友申请 */
interface FriendRequestRow {
  requester_uid: number
  nickname: string
}

/** 昵称搜索结果 */
interface SearchUserRow {
  id: number
  nickname: string
  relation?: string
}

const props = defineProps<{ modelValue?: boolean }>()
const emit = defineEmits<{
  'update:modelValue': [value: boolean]
  'update-count': [count: number]
}>()
const store = useMahjongStore()
const toast = useToast()

const localVisible = computed({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', !!v)
})

const tab = ref<'list' | 'add' | 'requests'>('list')
const friends = ref<FriendRow[]>([])
const incoming = ref<FriendRequestRow[]>([])
const incomingCount = ref(0)
const searchNickname = ref('')
const searchResults = ref<SearchUserRow[]>([])
const searchLoading = ref(false)
const searched = ref(false)

async function load() {
  const data = await store.loadFriends()
  if (!data.ok) return
  friends.value = data.friends || []
  incoming.value = data.incoming || []
  incomingCount.value = incoming.value.length
  emit('update-count', friends.value.length)
}

async function sendRequest(targetUid: number) {
  const data = await store.addFriendHttp(targetUid)
  toast.info(data.message || (data.ok ? '已发送' : data.error))
  if (data.ok) {
    await searchFriends()
    await load()
  }
}

async function acceptFriend(requesterUid: number) {
  const data = await store.acceptFriendHttp(requesterUid)
  toast.info(data.message || data.error)
  if (data.ok) await load()
}

async function rejectFriend(requesterUid: number) {
  const formData = new FormData()
  formData.append('action', 'reject')
  formData.append('requester_uid', String(requesterUid))
  const res = await store.post(`${store.API_BASE}/friends.php`, formData)
  const data = res.data || res
  if (data.ok) await load()
}

async function removeFriend(friendUid: number, nickname: string) {
  if (!confirm(`确定删除好友 ${nickname} 吗？`)) return
  const formData = new FormData()
  formData.append('action', 'remove')
  formData.append('friend_uid', String(friendUid))
  const res = await store.post(`${store.API_BASE}/friends.php`, formData)
  const data = res.data || res
  if (data.ok) await load()
}

async function searchFriends() {
  const nickname = searchNickname.value.trim()
  if (!nickname) return
  searchLoading.value = true
  searched.value = true
  searchResults.value = []
  const formData = new FormData()
  formData.append('action', 'search')
  formData.append('nickname', nickname)
  const res = await store.post(`${store.API_BASE}/friends.php`, formData)
  const data = res.data || res
  searchLoading.value = false
  if (!data.ok) {
    searchResults.value = []
    return
  }
  searchResults.value = data.results || []
}

watch(localVisible, (v) => {
  if (v) load()
})
</script>
