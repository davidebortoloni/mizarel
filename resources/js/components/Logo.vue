<script setup>
// The logo: six stars of different sizes that, from afar, look like one (the Mizar system, brand/).
const id = Math.random().toString(36).slice(2, 8);
const stars = [
    [44, 54, 22],
    [73, 38, 10.5],
    [72, 66, 7],
    [58, 23, 5],
    [88, 53, 3.6],
    [86, 21, 2.4],
];
</script>

<template>
    <svg class="logo" viewBox="20.8 11 72 72" aria-hidden="true">
        <defs>
            <linearGradient :id="`mizarel-${id}`" x1="0" y1="0" x2="1" y2="1">
                <!-- Colours from the theme (mizarel.css): pale lilac on dark, a deeper lilac on light. -->
                <stop offset="0" style="stop-color: var(--logo-1, #f1eaff)" />
                <stop offset=".55" style="stop-color: var(--logo-2, #b9a6ff)" />
                <stop offset="1" style="stop-color: var(--logo-3, #7b67f5)" />
            </linearGradient>
        </defs>
        <g :fill="`url(#mizarel-${id})`">
            <circle v-for="[cx, cy, r] in stars" :key="`${cx}-${cy}`" :cx="cx" :cy="cy" :r="r" />
        </g>
    </svg>
</template>
