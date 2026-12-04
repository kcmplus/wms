<script setup lang="ts">
import type { VbenFormSchema } from '@vben/common-ui';
import { AuthenticationLogin, z } from '@vben/common-ui';
import { useAuthStore } from '#/store';

const auth = useAuthStore();
const schema: VbenFormSchema[] = [
  { fieldName: 'username', label: '登录邮箱', component: 'VbenInput',
    componentProps: { type: 'email', autocomplete: 'username', placeholder: '登录邮箱' },
    rules: z.string().trim().email('请输入有效邮箱') },
  { fieldName: 'password', label: '密码', component: 'VbenInputPassword',
    componentProps: { autocomplete: 'current-password', placeholder: '密码' },
    rules: z.string().min(1, '请输入密码') },
];
</script>
<template>
  <div>
    <AuthenticationLogin title="后台登录" sub-title="使用青禾后台账号登录" :form-schema="schema"
      :loading="auth.loginLoading" :show-code-login="false" :show-qrcode-login="false"
      :show-register="false" :show-forget-password="false" :show-third-party-login="false"
      @submit="auth.authLogin" />
    <p v-if="auth.error" role="alert" class="mt-3 text-destructive">{{ auth.error }}</p>
  </div>
</template>
