<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const page = usePage();
const sidebarNavItems: (NavItem & { permission: string })[] = [
    {
        title: 'Profile',
        permission: 'account.profile.view',
        href: editProfile(),
    },
    {
        title: 'Security',
        permission: 'account.security.view',
        href: editSecurity(),
    },
    {
        title: 'Appearance',
        permission: 'account.appearance.view',
        href: editAppearance(),
    },
];

const visibleNav = computed(() =>
    sidebarNavItems.filter((item) =>
        (page.props.flow as { permissions: string[] }).permissions.includes(
            item.permission,
        ),
    ),
);
const { isCurrentOrParentUrl } = useCurrentUrl();
</script>

<template>
    <div>
        <h1>Account settings</h1>
        <nav class="mb-4 flex flex-wrap gap-2" aria-label="Account settings">
            <Link
                v-for="item in visibleNav"
                :key="toUrl(item.href)"
                :href="item.href"
                class="flow-button"
                :class="{ primary: isCurrentOrParentUrl(item.href) }"
                :aria-current="
                    isCurrentOrParentUrl(item.href) ? 'page' : undefined
                "
            >
                {{ item.title }}
            </Link>
        </nav>
        <slot />
    </div>
</template>
