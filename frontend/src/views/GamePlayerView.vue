<template>
  <div class="game-player">
    <div class="game-toolbar">
      <router-link to="/games" class="back-link">← 返回游戏中心</router-link>
      <h1>{{ gameTitle }}</h1>
      <span class="spacer"></span>
    </div>

    <div v-if="gameId" class="game-stage">
      <component :is="gameComponent" v-if="gameComponent" />
      <iframe
        v-else-if="gameUrl"
        :src="gameUrl"
        class="game-frame"
        frameborder="0"
        allowfullscreen
        :title="gameTitle"
      ></iframe>
      <div v-else class="game-error">
        该游戏尚未迁移到新版游戏中心，敬请期待<br />
        <router-link to="/games">返回游戏中心</router-link>
      </div>
    </div>

    <div v-else class="game-error">
      未找到该游戏，<router-link to="/games">返回游戏中心</router-link>
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, defineAsyncComponent } from 'vue'
import type { Component } from 'vue'
import { useRoute } from 'vue-router'
import { GAMES, MAHJONG } from '@/constants/games'

const route = useRoute()
const gameId = computed(() => String(route.params.id ?? ''))

const game = computed(() => {
  return GAMES.find(g => g.id === gameId.value) || (MAHJONG.id === gameId.value ? MAHJONG : null)
})

const gameTitle = computed(() => game.value?.name || '小游戏')
// 仅显式配置 url（2048 / 泡泡龙等 iframe 引入）的游戏才有嵌入地址，不再回退到旧静态页面
const gameUrl = computed(() => game.value?.url || '')

// 已迁移为 Vue 组件的游戏列表
const VUE_GAMES: Record<string, Component> = {
  tictactoe: defineAsyncComponent(() => import('@/components/games/TicTacToeGame.vue')),
  snake: defineAsyncComponent(() => import('@/components/games/SnakeGame.vue')),
  tetris: defineAsyncComponent(() => import('@/components/games/TetrisGame.vue'))
}

const gameComponent = computed(() => VUE_GAMES[gameId.value] || null)
</script>

<style scoped>
.game-player {
  position: fixed;
  inset: 0;
  background: var(--bg, #0b0f19);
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
  color: var(--text);
}

.back-link {
  color: var(--accent);
  text-decoration: none;
  font-size: 0.9rem;
}

.back-link:hover {
  text-decoration: underline;
}

.spacer {
  flex: 1;
}

.game-stage {
  flex: 1;
  overflow-y: auto;
  display: flex;
  flex-direction: column;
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
