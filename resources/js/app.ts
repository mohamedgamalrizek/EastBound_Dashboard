import { createApp } from 'vue';
import FlowNotifications from '@/components/FlowNotifications.vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import FlowLayout from '@/layouts/FlowLayout.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => {
        const brand =
            typeof document !== 'undefined'
                ? document
                      .querySelector('meta[name="application-name"]')
                      ?.getAttribute('content') || appName
                : appName;
        return title ? `${title} - ${brand}` : brand;
    },
    layout: (name) => {
        switch (true) {
            case [
                'Notifications',
                'B2bWork',
                'Insights',
                'SalesQueue',
                'DeletedLeads',
                'FollowUps',
                'Customers',
                'CustomerProfile',
                'Hotels',
                'Accounting',
                'WebsiteStudio',
            ].includes(name) ||
                name === 'Dashboard' ||
                name === 'Users' ||
                name === 'Roles' ||
                name === 'SystemSettings' ||
                name === 'Sales' ||
                name === 'Trip' ||
                name === 'B2b':
                return FlowLayout;
            case name === 'auth/Login' || name === 'auth/B2bLogin':
                return null;
            case name === 'Welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [FlowLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app, { ssr }) => {
        if (!ssr && !document.getElementById('flow-notifications')) {
            const host = document.createElement('div');
            host.id = 'flow-notifications';
            document.body.appendChild(host);
            createApp(FlowNotifications).mount(host);
        }
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
const removeToastListeners = initializeFlashToast();
if (import.meta.hot) {
    import.meta.hot.dispose(removeToastListeners);
}
