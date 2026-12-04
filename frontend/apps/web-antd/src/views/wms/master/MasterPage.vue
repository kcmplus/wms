<script setup lang="ts">
import MasterList from './MasterList.vue';
import type { Kind } from './catalog';
defineProps<{ kind: Kind }>();
</script>
<template><MasterList :key="kind" :kind="kind" /></template>
