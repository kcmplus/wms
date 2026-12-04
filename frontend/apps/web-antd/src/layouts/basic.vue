<script setup lang="ts">
import { BasicLayout, UserDropdown } from '@vben/layouts';
import { useUserStore } from '@vben/stores';
import { useAuthStore } from '#/store';
const user = useUserStore();
const auth = useAuthStore();
</script>

<template>
  <BasicLayout @clear-preferences-and-logout="auth.logout">
    <template #user-dropdown>
      <UserDropdown :avatar="user.userInfo?.avatar" :text="user.userInfo?.realName"
        :description="user.userInfo?.username" :menus="[]" @logout="auth.logout"
        @clear-preferences-and-logout="auth.logout" />
    </template>
  </BasicLayout>
</template>
