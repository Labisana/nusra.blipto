import { createInertiaApp, router } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

// Simpan & kirim X-CSRF-TOKEN langsung dari session app ini agar tidak bentrok dengan cookie XSRF-TOKEN dari port lain pada IP yang sama
let currentCsrfToken =
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content || '';

router.on('before', (event) => {
    if (currentCsrfToken && event.detail.visit.method.toLowerCase() !== 'get') {
        event.detail.visit.headers = {
            ...event.detail.visit.headers,
            'X-CSRF-TOKEN': currentCsrfToken,
        };
    }
});

router.on('navigate', (event) => {
    const token = (event.detail.page?.props as Record<string, unknown> | undefined)?.csrf_token;
    if (typeof token === 'string' && token.length > 0) {
        currentCsrfToken = token;
        const meta = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]');
        if (meta) {
            meta.content = token;
        }
    }
});

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
            case name === 'fiber-optic/PublicMap':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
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
initializeFlashToast();
