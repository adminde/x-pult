<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<!-- A circular arrow around the number, drawn with thin lines: the icon set has only
		filled ones, which look heavy beside the time. The line keeps its width in pixels at
		any size of the icon. Forward mirrors the arrow, not the number. -->
	<svg class="skip-icon"
		viewBox="0 0 24 24"
		width="30"
		height="30"
		aria-hidden="true">
		<g :transform="forward ? 'matrix(-1 0 0 1 24 0)' : undefined"
			fill="none"
			stroke="currentColor"
			stroke-width="1.6"
			vector-effect="non-scaling-stroke"
			stroke-linecap="round"
			stroke-linejoin="round">
			<path d="M3.75 13A8.25 8.25 0 1 0 12 4.75" />
			<path d="M14.5 2.25 12 4.75 14.5 7.25" />
		</g>
		<text x="12"
			y="15.9"
			text-anchor="middle"
			font-size="8"
			letter-spacing="-0.3"
			font-weight="500"
			fill="currentColor">{{ amount }}</text>
	</svg>
</template>

<script setup>
defineProps({
	// How many seconds or bars the button jumps, written inside the arrow.
	amount: { type: Number, required: true },
	// Clockwise for a jump forward, anticlockwise for one back.
	forward: { type: Boolean, default: false },
})
</script>
