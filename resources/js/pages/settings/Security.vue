<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { Props as ManagePasskeysProps } from '@/components/ManagePasskeys.vue';
import ManagePasskeys from '@/components/ManagePasskeys.vue';
import type { Props as ManageTwoFactorProps } from '@/components/ManageTwoFactor.vue';
import ManageTwoFactor from '@/components/ManageTwoFactor.vue';
import UpdatePasswordForm from '@/components/UpdatePasswordForm.vue';

// oxfmt-ignore
type Props = {
    passwordRules: string;
} & ManagePasskeysProps &
    ManageTwoFactorProps;

const props = defineProps<Props>();
const page = usePage();
const canUpdate = computed(() =>
    (page.props.flow as { permissions: string[] }).permissions.includes(
        'account.security.update',
    ),
);
</script>

<template>
    <div class="space-y-12">
        <Head title="Security settings" />

        <UpdatePasswordForm
            v-if="canUpdate"
            :password-rules="props.passwordRules"
        />

        <ManageTwoFactor
            v-if="canUpdate"
            :canManageTwoFactor="canManageTwoFactor"
            :requiresConfirmation="requiresConfirmation"
            :twoFactorEnabled="twoFactorEnabled"
        />

        <ManagePasskeys
            v-if="canUpdate"
            :canManagePasskeys="canManagePasskeys"
            :passkeys="passkeys"
        />
    </div>
</template>
