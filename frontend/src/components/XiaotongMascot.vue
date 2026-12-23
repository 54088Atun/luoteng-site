<script setup lang="ts">
import { getCurrentInstance } from 'vue'

const uid = `xiaotong-${getCurrentInstance()?.uid ?? 0}`
</script>

<template>
  <svg class="xiaotong" viewBox="0 0 120 120" aria-hidden="true" focusable="false">
    <defs>
      <radialGradient :id="`${uid}-body`" cx="34%" cy="24%" r="82%">
        <stop offset="0" stop-color="var(--xt-light)" />
        <stop offset="0.52" stop-color="var(--xt-mid)" />
        <stop offset="1" stop-color="var(--xt-deep)" />
      </radialGradient>
      <linearGradient :id="`${uid}-limb`" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0" stop-color="var(--xt-light)" />
        <stop offset="1" stop-color="var(--xt-mid)" />
      </linearGradient>
      <radialGradient :id="`${uid}-shine`" cx="50%" cy="50%" r="50%">
        <stop offset="0" stop-color="var(--xt-shine)" stop-opacity="0.9" />
        <stop offset="1" stop-color="var(--xt-shine)" stop-opacity="0" />
      </radialGradient>
    </defs>

    <path class="xiaotong__antenna" d="M47 35 C45 26 40 22 38 15" />
    <path class="xiaotong__antenna" d="M73 35 C75 26 80 22 82 15" />
    <circle class="xiaotong__antenna-tip" cx="38" cy="13" r="5" />
    <circle class="xiaotong__antenna-tip" cx="82" cy="13" r="5" />

    <ellipse class="xiaotong__foot" cx="43" cy="102" rx="13" ry="6" />
    <ellipse class="xiaotong__foot" cx="77" cy="102" rx="13" ry="6" />
    <path class="xiaotong__arm" d="M27 61 C14 59 9 70 14 81 C17 87 23 86 28 80" />
    <path class="xiaotong__arm" d="M93 61 C106 59 111 70 106 81 C103 87 97 86 92 80" />

    <path
      class="xiaotong__body"
      d="M60 27 C84 27 98 43 98 66 C98 90 83 103 60 103 C37 103 22 90 22 66 C22 43 36 27 60 27 Z"
      :fill="`url(#${uid}-body)`"
    />
    <ellipse cx="47" cy="41" rx="27" ry="18" :fill="`url(#${uid}-shine)`" />
    <path class="xiaotong__rim" d="M34 45 C42 32 59 28 75 34" />

    <ellipse class="xiaotong__cheek" cx="36" cy="76" rx="8" ry="5" />
    <ellipse class="xiaotong__cheek" cx="84" cy="76" rx="8" ry="5" />
    <ellipse class="xiaotong__eye" cx="44" cy="63" rx="6" ry="9" />
    <ellipse class="xiaotong__eye" cx="76" cy="63" rx="6" ry="9" />
    <circle class="xiaotong__eye-shine" cx="42" cy="60" r="2" />
    <circle class="xiaotong__eye-shine" cx="74" cy="60" r="2" />
    <path class="xiaotong__mouth" d="M51 77 Q60 86 69 77" />

    <path class="xiaotong__spark" d="M99 25 L101.5 31.5 L108 34 L101.5 36.5 L99 43 L96.5 36.5 L90 34 L96.5 31.5 Z" />
  </svg>
</template>

<style scoped>
.xiaotong {
  --xt-light: color-mix(in srgb, var(--accent) 52%, white);
  --xt-mid: color-mix(in srgb, var(--accent) 84%, white);
  --xt-deep: color-mix(in srgb, var(--accent) 70%, black);
  --xt-face: color-mix(in srgb, var(--accent) 35%, black);
  --xt-cheek: color-mix(in srgb, var(--accent2) 38%, var(--xt-light));
  --xt-shine: color-mix(in srgb, var(--accent) 12%, white);
  display: block;
  width: 100%;
  height: 100%;
  overflow: visible;
  filter: drop-shadow(0 7px 9px color-mix(in srgb, var(--accent) 28%, transparent));
}

.xiaotong__antenna {
  fill: none;
  stroke: var(--xt-mid);
  stroke-width: 4;
  stroke-linecap: round;
}

.xiaotong__antenna-tip,
.xiaotong__arm {
  fill: var(--xt-mid);
}

.xiaotong__antenna-tip {
  stroke: var(--xt-light);
  stroke-width: 2;
}

.xiaotong__foot {
  fill: var(--xt-deep);
  opacity: 0.9;
}

.xiaotong__arm {
  stroke: var(--xt-light);
  stroke-width: 1.5;
}

.xiaotong__rim {
  fill: none;
  stroke: var(--xt-shine);
  stroke-width: 3;
  stroke-linecap: round;
  opacity: 0.5;
}

.xiaotong__cheek {
  fill: var(--xt-cheek);
  opacity: 0.68;
}

.xiaotong__eye {
  fill: var(--xt-face);
}

.xiaotong__eye-shine {
  fill: var(--xt-shine);
}

.xiaotong__mouth {
  fill: none;
  stroke: var(--xt-face);
  stroke-width: 3.5;
  stroke-linecap: round;
}

.xiaotong__spark {
  fill: var(--accent2);
  opacity: 0.9;
}
</style>
