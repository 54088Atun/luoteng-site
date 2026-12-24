<script setup lang="ts">
import { getCurrentInstance } from 'vue'

const uid = `xiaotong-${getCurrentInstance()?.uid ?? 0}`
</script>

<template>
  <svg class="xiaotong" viewBox="0 0 120 120" aria-hidden="true" focusable="false">
    <defs>
      <radialGradient :id="`${uid}-body`" cx="35%" cy="24%" r="82%">
        <stop offset="0" stop-color="var(--xt-body-light)" />
        <stop offset="0.46" stop-color="var(--xt-body-mid)" />
        <stop offset="1" stop-color="var(--xt-body-dark)" />
      </radialGradient>
      <linearGradient :id="`${uid}-wing`" x1="0" y1="0" x2="1" y2="1">
        <stop offset="0" stop-color="var(--xt-wing-light)" />
        <stop offset="1" stop-color="var(--xt-wing-dark)" />
      </linearGradient>
    </defs>

    <circle class="xiaotong__halo" cx="60" cy="60" r="53" />
    <ellipse class="xiaotong__shadow" cx="60" cy="96" rx="33" ry="6" />

    <path class="xiaotong__wing" d="M30 48 C20 46 15 38 16 30 C25 31 32 37 35 45 Z" :fill="`url(#${uid}-wing)`" />
    <path class="xiaotong__wing" d="M89 46 C91 36 98 30 106 29 C107 38 102 46 94 50 Z" :fill="`url(#${uid}-wing)`" />
    <path class="xiaotong__wing" d="M27 66 C19 65 15 60 15 54 C22 53 28 56 32 61 Z" :fill="`url(#${uid}-wing)`" />
    <path class="xiaotong__wing" d="M92 61 C98 56 104 55 109 57 C107 64 101 68 94 68 Z" :fill="`url(#${uid}-wing)`" />

    <path class="xiaotong__tuft" d="M53 31 C50 24 52 19 56 16 C60 20 61 25 59 31 Z" :fill="`url(#${uid}-wing)`" />
    <path class="xiaotong__tuft" d="M59 30 C59 22 63 17 68 15 C70 21 67 27 63 32 Z" :fill="`url(#${uid}-wing)`" />
    <path class="xiaotong__tuft" d="M64 32 C67 25 72 23 77 24 C76 30 71 34 66 35 Z" :fill="`url(#${uid}-wing)`" />

    <path
      class="xiaotong__body"
      d="M60 27 C76 24 91 33 98 47 C105 61 102 78 92 88 C82 99 64 102 48 98 C32 95 22 85 20 70 C17 55 24 40 37 32 C44 28 52 27 60 27 Z"
      :fill="`url(#${uid}-body)`"
    />
    <ellipse class="xiaotong__glow" cx="46" cy="42" rx="20" ry="12" />
    <ellipse class="xiaotong__blush" cx="36" cy="69" rx="5" ry="2.4" />
    <ellipse class="xiaotong__blush" cx="84" cy="69" rx="5" ry="2.4" />
    <g class="xiaotong__eyes">
      <ellipse class="xiaotong__eye" cx="45" cy="59" rx="4.2" ry="5.2" />
      <ellipse class="xiaotong__eye" cx="75" cy="59" rx="4.2" ry="5.2" />
      <g class="xiaotong__pupils">
        <ellipse class="xiaotong__pupil" cx="45.5" cy="60" rx="1.8" ry="2.4" />
        <ellipse class="xiaotong__pupil" cx="75.5" cy="60" rx="1.8" ry="2.4" />
        <circle class="xiaotong__eye-glint" cx="44.9" cy="58.9" r="0.7" />
        <circle class="xiaotong__eye-glint" cx="74.9" cy="58.9" r="0.7" />
      </g>
    </g>
    <path class="xiaotong__mouth" d="M52 70 C55 75 57 79 61 79 C65 79 68 75 69 70 C64 72 57 72 52 70 Z" />
    <path class="xiaotong__tongue" d="M57 77 C59 75 62 75 65 77 C62 79 59 79 57 77 Z" />
    <circle class="xiaotong__shine" cx="88" cy="78" r="2.2" />
    <circle class="xiaotong__shine xiaotong__shine--small" cx="92" cy="72" r="1.2" />
  </svg>
</template>

<style scoped>
.xiaotong {
  --xt-body-light: color-mix(in srgb, var(--accent) 24%, white);
  --xt-body-mid: color-mix(in srgb, var(--accent) 60%, white);
  --xt-body-dark: color-mix(in srgb, var(--accent) 82%, var(--accent2));
  --xt-wing-light: color-mix(in srgb, var(--accent) 38%, white);
  --xt-wing-dark: color-mix(in srgb, var(--accent) 76%, var(--accent2));
  display: block;
  width: 100%;
  height: 100%;
  overflow: visible;
  filter: drop-shadow(0 0 5px color-mix(in srgb, var(--accent) 34%, transparent));
}

.xiaotong__halo {
  fill: color-mix(in srgb, var(--accent) 5%, transparent);
  stroke: color-mix(in srgb, white 78%, var(--accent));
  stroke-width: 1.5;
  opacity: 0.9;
}

.xiaotong__shadow {
  fill: color-mix(in srgb, var(--accent) 28%, transparent);
}

.xiaotong__wing,
.xiaotong__tuft {
  stroke: color-mix(in srgb, white 28%, var(--accent));
  stroke-width: 0.7;
  stroke-linejoin: round;
}

.xiaotong__body {
  stroke: color-mix(in srgb, white 32%, var(--accent));
  stroke-width: 0.9;
}

.xiaotong__glow {
  fill: white;
  opacity: 0.12;
  transform: rotate(-18deg);
  transform-origin: 46px 42px;
}

.xiaotong__blush {
  fill: white;
  opacity: 0.2;
}

.xiaotong__eyes {
  transform-origin: 60px 59px;
  animation: xiaotong-blink 6s ease-in-out infinite;
}

.xiaotong__eye,
.xiaotong__mouth {
  fill: color-mix(in srgb, white 96%, var(--accent));
}

.xiaotong__pupils {
  animation: xiaotong-look 8s ease-in-out infinite;
}

.xiaotong__pupil {
  fill: color-mix(in srgb, var(--accent) 80%, var(--bg));
}

.xiaotong__eye-glint {
  fill: white;
}

.xiaotong__mouth,
.xiaotong__tongue {
  transform-origin: 60px 74px;
  animation: xiaotong-smile 6s ease-in-out infinite;
}

.xiaotong__tongue {
  fill: color-mix(in srgb, var(--accent2) 42%, white);
}

.xiaotong__shine {
  fill: color-mix(in srgb, white 96%, var(--accent));
  opacity: 0.72;
}

.xiaotong__shine--small {
  opacity: 0.5;
}

@keyframes xiaotong-blink {
  0%, 41%, 45%, 82%, 86%, 100% { transform: scaleY(1); }
  43%, 84% { transform: scaleY(0.12); }
}

@keyframes xiaotong-look {
  0%, 18%, 80%, 100% { transform: translate(0, 0); }
  28%, 44% { transform: translate(1.1px, -0.3px); }
  56%, 68% { transform: translate(-0.9px, 0.3px); }
}

@keyframes xiaotong-smile {
  0%, 40%, 48%, 100% { transform: scale(1); }
  44% { transform: scale(1.04, 0.94); }
}

@media (prefers-reduced-motion: reduce) {
  .xiaotong__eyes,
  .xiaotong__pupils,
  .xiaotong__mouth,
  .xiaotong__tongue {
    animation: none;
  }
}
</style>
