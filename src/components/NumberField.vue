<!--
  - SPDX-FileCopyrightText: 2026 X-Pult contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<!-- One field shows the number and takes a new one, so that nothing moves when it is tapped.
		It empties then, with the number as its placeholder. Leaving it counts as well, because
		the number keyboard of a phone has no Enter. -->
	<input type="text"
		:inputmode="inputmode"
		autocomplete="off"
		class="number-field"
		:style="{ '--pult-digits': digits }"
		:value="typed ?? value"
		:placeholder="value"
		:aria-label="label"
		:title="label"
		@focus="typed = ''"
		@input="typed = $event.target.value"
		@keydown.enter="$event.target.blur()"
		@keydown.esc.stop="typed = null; $event.target.blur()"
		@blur="submit">
</template>

<script setup>
import { ref } from 'vue'

defineProps({
	value: { type: String, required: true },
	// The longest number sets the width of the field, so that it keeps its size while playing.
	digits: { type: Number, required: true },
	label: { type: String, required: true },
	// The keyboard of a phone: "numeric" has digits only, "decimal" a comma as well.
	inputmode: { type: String, required: true },
})

const emit = defineEmits(['submit'])

// What is typed into the field, null while it shows its number.
const typed = ref(null)

function submit() {
	const number = typed.value?.trim()
	typed.value = null
	// Nothing typed, or the whole window has lost the focus, as when a phone is locked: that
	// is not the wish to change anything.
	if (number && document.hasFocus()) {
		emit('submit', number)
	}
}
</script>

<style scoped>
/* A number to read that is also a field: the dashed line shows that it can be changed, the
   frame appears on hover and focus without changing the size. */
.number-field.number-field {
	/* The digits, the padding and the frame. */
	width: calc(var(--pult-digits) * 1ch + 12px);
	min-height: 0;
	/* The core gives every field the height of a button, with a more specific rule. */
	height: 24px !important;
	margin: 0;
	/* The padding below puts the larger digits on the same line as the text around them. */
	padding: 0 4px 1px;
	border: 2px solid transparent;
	border-radius: var(--border-radius-element, 8px);
	/* The dashed line, drawn as a picture because a text decoration does not reach the text
	   of a field in every browser. */
	background: repeating-linear-gradient(to right,
		var(--color-text-maxcontrast) 0 3px, transparent 3px 6px) center bottom / calc(var(--pult-digits) * 1ch) 1px no-repeat;
	box-shadow: none;
	color: var(--color-main-text);
	/* Safari on the iPhone zooms the page into a field with smaller letters. */
	font-size: 16px;
	font-weight: 600;
	font-variant-numeric: tabular-nums;
	text-align: end;
	cursor: pointer;
}

.number-field.number-field:hover {
	border-color: var(--color-border-maxcontrast);
}

.number-field.number-field:focus {
	border-color: var(--color-primary-element);
	outline: none;
	background: none;
	cursor: text;
}

.number-field.number-field::placeholder {
	color: var(--color-text-maxcontrast);
	font-weight: normal;
	opacity: 1;
}
</style>
