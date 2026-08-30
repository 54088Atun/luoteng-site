<template>
  <div class="game-player">
    <div class="game-toolbar">
      <router-link to="/games" class="back-link">← 返回游戏中心</router-link>
      <h1>{{ gameTitle }}</h1>
      <span class="spacer"></span>
    </div>
    <iframe
      v-if="gameId"
      :src="gameUrl"
      class="game-frame"
      frameborder="0"
      allowfullscreen
      :title="gameTitle"
    ></iframe>
    <div v-else class="game-error">
      未找到该游戏，<router-link to="/games">返回游戏中心</router-link>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { GAMES, MAHJONG } from '@/constants/games.js'

const route = useRoute()
const gameId = computed(() => route.params.id)

const game = computed(() => {
  return GAMES.find(g => g.id === gameId.value) || (MAHJONG.id === gameId.value ? MAHJONG : null)
})

const gameTitle = computed(() => game.value?.name || '小游戏')
const gameUrl = computed(() => `/pages/games/${gameId.value}.html`)
</script>

<style scoped>
.game-player {
  position: fixed;
  inset: 0;
  background: #0b0f19;
  z-index: 300;
  display: flex;
  flex-direction: column;
}

.game-toolbar {
  display: flex;
  align-items: center;
  gap: 1rem;
  padding: 0.75rem 1rem;
  background: var(--surface, #1a1f2b);
  border-bottom: 1px solid var(--border, #2a3f5f);
  flex-shrink: 0;
}

.game-toolbar h1 {
  font-size: 1rem;
  margin: 0;
}

.back-link {
  color: var(--accent, #8CB4C5);
  text-decoration: none;
  font-size: 0.9rem;
}

.back-link:hover {
  text-decoration: underline;
}

.spacer {
  flex: 1;
}

.game-frame {
  flex: 1;
  width: 100%;
  border: 0;
}

.game-error {
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-direction: column;
  gap: 1rem;
  color: var(--text-dim);
}

.game-error a {
  color: var(--accent);
}
</style>
