<script setup lang="ts">
import { RouterView } from 'vue-router'
import ConfirmationHost from '@/components/shared/ConfirmationHost.vue'
import ToastHost from '@/components/shared/ToastHost.vue'
</script>

<template>
  <RouterView />
  <ConfirmationHost />
  <ToastHost />
</template>
