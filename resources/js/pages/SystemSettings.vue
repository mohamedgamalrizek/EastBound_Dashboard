<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, useForm, usePage, router } from '@inertiajs/vue3';
import { update } from '@/routes/system-settings';
import LeadApiSettings, {
    type LeadIntegration,
} from '@/components/LeadApiSettings.vue';
import MailServerSettings, {
    type MailSettings,
} from '@/components/MailServerSettings.vue';
import FlowIcon from '@/components/FlowIcon.vue';
import type { SystemPreferences } from '@/types/system';
type Settings = Omit<SystemPreferences, 'logo_url' | 'favicon_url'> & {
    version: number;
    updated_at: string | null;
};
const props = defineProps<{
    settings: Settings;
    canEdit: boolean;
    leadApi: LeadIntegration | null;
    mailSettings: MailSettings | null;
}>();
const page = usePage();
const can = (key: string) =>
    (page.props.flow as { permissions: string[] }).permissions.includes(key);
const mailDirty = ref(false);
const tab = ref('identity'),
    search = ref(''),
    saved = ref(false),
    saving = ref(false);
const sections = [
    {
        id: 'mail',
        name: 'Mail server',
        icon: 'mail',
        description: 'SMTP credentials, sender & test email',
    },
    {
        id: 'integrations',
        name: 'API & integrations',
        icon: 'share',
        description: 'External leads & X-App-Key',
    },
    {
        id: 'identity',
        name: 'Brand identity',
        icon: 'grid',
        description: 'Name, browser title, logo & favicon',
    },
    {
        id: 'company',
        name: 'Company & documents',
        icon: 'brief',
        description: 'Business details and document footer',
    },
    {
        id: 'login',
        name: 'Login & communication',
        icon: 'lock',
        description: 'Welcome message, support & announcement',
    },
    {
        id: 'operations',
        name: 'Workflow preferences',
        icon: 'refresh',
        description: 'Response target and booking notice',
    },
];
const { updated_at, ...initial } = props.settings;
const form = useForm({
    ...initial,
    logo: null as File | null,
    favicon: null as File | null,
    remove_logo: false,
    remove_favicon: false,
});
const logoPreview = ref<string | null>(null),
    faviconPreview = ref<string | null>(null);
const logoInput = ref<HTMLInputElement | null>(null),
    faviconInput = ref<HTMLInputElement | null>(null);
const logo = computed(() =>
        form.remove_logo
            ? null
            : logoPreview.value || page.props.system.logo_url,
    ),
    favicon = computed(() =>
        form.remove_favicon
            ? null
            : faviconPreview.value || page.props.system.favicon_url,
    );
const filteredSections = computed(() =>
    sections.filter(
        (s) =>
            (s.id !== 'mail' || !!props.mailSettings) &&
            (s.id !== 'integrations' || !!props.leadApi) &&
            (s.name + ' ' + s.description)
                .toLowerCase()
                .includes(search.value.toLowerCase()),
    ),
);
function pick(event: Event, asset: 'logo' | 'favicon') {
    const file = (event.target as HTMLInputElement).files?.[0] || null;
    const preview = asset === 'logo' ? logoPreview : faviconPreview;
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = file ? URL.createObjectURL(file) : null;
    form[asset] = file;
    form[asset === 'logo' ? 'remove_logo' : 'remove_favicon'] = false;
    saved.value = false;
}
function clear(asset: 'logo' | 'favicon') {
    const preview = asset === 'logo' ? logoPreview : faviconPreview;
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = null;
    form[asset] = null;
    form[asset === 'logo' ? 'remove_logo' : 'remove_favicon'] = true;
    const input = asset === 'logo' ? logoInput.value : faviconInput.value;
    if (input) input.value = '';
}
function discard() {
    form.reset();
    form.clearErrors();
    for (const preview of [logoPreview, faviconPreview]) {
        if (preview.value) URL.revokeObjectURL(preview.value);
        preview.value = null;
    }
    if (logoInput.value) logoInput.value.value = '';
    if (faviconInput.value) faviconInput.value.value = '';
}
function save() {
    saving.value = true;
    form.post(update.url(), {
        preserveScroll: true,
        onFinish: () => (saving.value = false),
        onSuccess: () => {
            saved.value = true;
            form.version = Number((page.props.settings as Settings).version);
            form.logo = null;
            form.favicon = null;
            form.remove_logo = false;
            form.remove_favicon = false;
            form.defaults();
            for (const preview of [logoPreview, faviconPreview]) {
                if (preview.value) URL.revokeObjectURL(preview.value);
                preview.value = null;
            }
            document
                .querySelector('meta[name="application-name"]')
                ?.setAttribute('content', form.app_title);
            document.title = 'System Settings - ' + form.app_title;
            const icon =
                document.querySelector<HTMLLinkElement>('link[rel="icon"]');
            if (icon)
                icon.href = page.props.system.favicon_url || '/favicon.ico';
        },
        onError: () => {
            const keys = Object.keys(form.errors);
            tab.value = keys.some((k) =>
                [
                    'logo',
                    'favicon',
                    'system_name',
                    'app_title',
                    'tagline',
                ].includes(k),
            )
                ? 'identity'
                : keys.some(
                        (k) =>
                            k.startsWith('company') ||
                            ['tax_number', 'document_footer'].includes(k),
                    )
                  ? 'company'
                  : keys.some((k) =>
                          ['booking_notice_days', 'sla_minutes'].includes(k),
                      )
                    ? 'operations'
                    : 'login';
        },
    });
}
const removeLeave = router.on('before', (event) => {
    if (
        (form.isDirty || mailDirty.value) &&
        !saving.value &&
        !window.confirm('You have unsaved settings. Leave without saving?')
    )
        event.preventDefault();
});
function beforeUnload(e: BeforeUnloadEvent) {
    if (form.isDirty || mailDirty.value) {
        e.preventDefault();
        e.returnValue = '';
    }
}
onMounted(() => window.addEventListener('beforeunload', beforeUnload));
onBeforeUnmount(() => {
    removeLeave();
    if (typeof window !== 'undefined')
        window.removeEventListener('beforeunload', beforeUnload);
    for (const p of [logoPreview, faviconPreview])
        if (p.value) URL.revokeObjectURL(p.value);
});
</script>
<template>
    <div class="system-settings">
        <Head title="System Settings" />
        <p class="flow-muted">Settings / System Settings</p>
        <div class="sales-heading">
            <div>
                <h1>System Settings</h1>
                <p class="flow-muted">
                    Make this workspace your own. Manage your brand, company
                    details and operating preferences.
                </p>
            </div>
            <span class="settings-status">{{
                form.processing
                    ? 'Saving…'
                    : form.isDirty
                      ? 'Unsaved changes'
                      : saved
                        ? 'All changes saved'
                        : 'Up to date'
            }}</span>
        </div>
        <div v-if="!canEdit" class="flow-info">
            View only — you can review system settings without changing them.
        </div>
        <div class="settings-shell">
            <nav class="settings-nav">
                <input
                    v-model="search"
                    aria-label="Find settings section"
                    placeholder="Find a setting…"
                /><button
                    v-for="s in filteredSections"
                    :key="s.id"
                    type="button"
                    :class="{ active: tab === s.id }"
                    @click="tab = s.id"
                >
                    <FlowIcon :name="s.icon" /><span
                        ><b>{{ s.name }}</b
                        ><small>{{ s.description }}</small></span
                    >
                </button>
                <p v-if="!filteredSections.length" class="flow-muted">
                    No matching sections.
                </p>
                <div class="settings-note">
                    <FlowIcon name="lock" />
                    <p>Changes apply across the system when you save.</p>
                </div>
            </nav>
            <form novalidate class="settings-form" @submit.prevent="save">
                <MailServerSettings
                    v-if="mailSettings && tab === 'mail'"
                    :settings="mailSettings"
                    :can-edit="can('system.mail.update')"
                    :can-test="can('system.mail.test')"
                    @dirty="mailDirty = $event"
                />
                <LeadApiSettings
                    v-if="leadApi && tab === 'integrations'"
                    :integration="leadApi"
                    :can-reveal="can('system.integrations.reveal')"
                    :can-rotate="can('system.integrations.rotate')"
                    :can-revoke="can('system.integrations.revoke')"
                />
                <fieldset :disabled="!canEdit || form.processing">
                    <section v-show="tab === 'identity'" class="flow-card">
                        <h2><FlowIcon name="grid" />Brand identity</h2>
                        <div class="flow-body">
                            <div class="settings-fields">
                                <label
                                    >System name<span
                                        >The name shown in the sidebar and login
                                        screen.</span
                                    ><input
                                        v-model="form.system_name"
                                        maxlength="40"
                                        required /></label
                                ><label
                                    >Browser title<span
                                        >Used after the page name in every
                                        browser tab.</span
                                    ><input
                                        v-model="form.app_title"
                                        maxlength="100"
                                        required /></label
                                ><label class="wide"
                                    >Tagline<span
                                        >A short description below your system
                                        name.</span
                                    ><input
                                        v-model="form.tagline"
                                        maxlength="100"
                                /></label>
                            </div>
                            <div class="asset-grid">
                                <article class="asset-card">
                                    <h3>System logo</h3>
                                    <p>
                                        PNG, JPG or WebP · up to 2 MB. A
                                        transparent PNG works well.
                                    </p>
                                    <div class="logo-preview">
                                        <img
                                            v-if="logo"
                                            :src="logo"
                                            alt="Logo preview"
                                        /><b v-else>{{
                                            form.system_name || 'Your logo'
                                        }}</b>
                                    </div>
                                    <input
                                        ref="logoInput"
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                        aria-label="Upload system logo"
                                        @change="pick($event, 'logo')"
                                    /><button
                                        v-if="logo"
                                        type="button"
                                        class="flow-button"
                                        @click="clear('logo')"
                                    >
                                        Remove logo</button
                                    ><small
                                        >Used in the sidebar, login and document
                                        headers.</small
                                    >
                                </article>
                                <article class="asset-card">
                                    <h3>Favicon</h3>
                                    <p>
                                        Square PNG · 32–512 px · up to 512 KB.
                                    </p>
                                    <div class="browser-preview">
                                        <div>
                                            <img
                                                v-if="favicon"
                                                :src="favicon"
                                                alt="Favicon preview"
                                            /><FlowIcon
                                                v-else
                                                name="grid"
                                            /><span
                                                >Dashboard —
                                                {{ form.app_title }}</span
                                            ><span>×</span>
                                        </div>
                                        <div class="browser-address">
                                            Your workspace
                                        </div>
                                    </div>
                                    <input
                                        ref="faviconInput"
                                        type="file"
                                        accept="image/png"
                                        aria-label="Upload favicon"
                                        @change="pick($event, 'favicon')"
                                    /><button
                                        v-if="favicon"
                                        type="button"
                                        class="flow-button"
                                        @click="clear('favicon')"
                                    >
                                        Remove favicon</button
                                    ><small
                                        >Appears in browser tabs and saved
                                        bookmarks.</small
                                    >
                                </article>
                            </div>
                        </div>
                    </section>
                    <section v-show="tab === 'company'" class="flow-card">
                        <h2>
                            <FlowIcon name="brief" />Company &amp; documents
                        </h2>
                        <div class="flow-body">
                            <p class="flow-muted">
                                These details appear on quotation, invoice and
                                booking document headers.
                            </p>
                            <div class="settings-fields">
                                <label class="wide"
                                    >Company / legal name<input
                                        v-model="form.company_name"
                                        required
                                        maxlength="150" /></label
                                ><label
                                    >Contact email<input
                                        v-model="form.company_email"
                                        type="email"
                                        maxlength="150" /></label
                                ><label
                                    >Contact phone<input
                                        v-model="form.company_phone"
                                        type="tel"
                                        maxlength="50" /></label
                                ><label
                                    >Website<input
                                        v-model="form.company_website"
                                        type="url"
                                        placeholder="https://example.com"
                                        maxlength="255" /></label
                                ><label
                                    >Tax / registration number<input
                                        v-model="form.tax_number"
                                        maxlength="100" /></label
                                ><label class="wide"
                                    >Business address<textarea
                                        v-model="form.company_address"
                                        rows="3"
                                        maxlength="1000"
                                    /></label
                                ><label class="wide"
                                    >Document footer<span
                                        >Contact notes or standard wording
                                        printed at the bottom of
                                        documents.</span
                                    ><textarea
                                        v-model="form.document_footer"
                                        rows="4"
                                        maxlength="2000"
                                    />
                                </label>
                            </div>
                            <div class="document-preview">
                                <img
                                    v-if="logo"
                                    :src="logo"
                                    alt="Company logo"
                                />
                                <h3>{{ form.company_name }}</h3>
                                <p>
                                    {{
                                        [form.company_email, form.company_phone]
                                            .filter(Boolean)
                                            .join(' · ')
                                    }}
                                </p>
                                <p>{{ form.company_address }}</p>
                                <small v-if="form.tax_number"
                                    >Tax / registration:
                                    {{ form.tax_number }}</small
                                >
                                <hr />
                                <span>Document preview</span>
                                <p class="footer-preview">
                                    {{ form.document_footer }}
                                </p>
                            </div>
                        </div>
                    </section>
                    <section v-show="tab === 'login'" class="flow-card">
                        <h2>
                            <FlowIcon name="lock" />Login &amp; communication
                        </h2>
                        <div class="flow-body">
                            <div class="settings-fields">
                                <label class="wide"
                                    >Welcome headline<input
                                        v-model="form.login_heading"
                                        required
                                        maxlength="150" /></label
                                ><label class="wide"
                                    >Welcome description<textarea
                                        v-model="form.login_description"
                                        rows="2"
                                        maxlength="250"
                                    /></label
                                ><label
                                    >Login help text<input
                                        v-model="form.login_help"
                                        maxlength="250" /></label
                                ><label
                                    >Support email<span
                                        >A contact link shown on the login
                                        page.</span
                                    ><input
                                        v-model="form.support_email"
                                        type="email"
                                        maxlength="150" /></label
                                ><label class="wide"
                                    >Workspace announcement<span
                                        >Visible to signed-in users. Leave empty
                                        to hide it.</span
                                    ><textarea
                                        v-model="form.announcement"
                                        rows="3"
                                        maxlength="500"
                                    /><small
                                        >{{ form.announcement?.length || 0 }} /
                                        500</small
                                    ></label
                                >
                            </div>
                            <div class="login-preview">
                                <small
                                    >{{ form.system_name }} ·
                                    {{ form.tagline }}</small
                                >
                                <h3>{{ form.login_heading }}</h3>
                                <p>{{ form.login_description }}</p>
                            </div>
                        </div>
                    </section>
                    <section v-show="tab === 'operations'" class="flow-card">
                        <h2><FlowIcon name="refresh" />Workflow preferences</h2>
                        <div class="flow-body">
                            <div class="settings-fields">
                                <label
                                    >First response target (minutes)<span
                                        >The lead timer starts when a sales
                                        owner is assigned.</span
                                    ><input
                                        v-model.number="form.sla_minutes"
                                        type="number"
                                        min="1"
                                        max="1440"
                                        required /></label
                                ><label
                                    >B2B booking notice (days)<span
                                        >Minimum time before check-in for new
                                        package and tailor-made requests.</span
                                    ><input
                                        v-model.number="
                                            form.booking_notice_days
                                        "
                                        type="number"
                                        min="0"
                                        max="365"
                                        required
                                /></label>
                            </div>
                            <div class="flow-info">
                                Changing the booking notice affects new
                                requests. Existing bookings keep their dates and
                                prices. The response target is applied to the
                                current lead timers.
                            </div>
                            <div class="fixed-preferences">
                                <h3>Financial currency</h3>
                                <b>USD — US Dollar</b>
                                <p>
                                    Existing prices, invoices and reports are
                                    stored in USD. Currency conversion is not
                                    changed by these settings.
                                </p>
                            </div>
                        </div>
                    </section>
                </fieldset>
                <div
                    v-if="Object.keys(form.errors).length"
                    class="settings-errors"
                    role="alert"
                >
                    <b>Some settings need your attention</b>
                    <p v-for="(error, key) in form.errors" :key="key">
                        {{ error }}
                    </p>
                    <button
                        v-if="form.errors.version"
                        type="button"
                        class="flow-button"
                        @click="router.reload()"
                    >
                        Reload saved settings
                    </button>
                </div>
                <div v-show="tab !== 'mail'" class="save-bar">
                    <span>{{
                        form.isDirty
                            ? 'Your changes have not been saved.'
                            : props.settings.updated_at
                              ? 'Last saved ' +
                                new Date(
                                    props.settings.updated_at,
                                ).toLocaleString()
                              : 'System defaults'
                    }}</span
                    ><button
                        v-if="canEdit"
                        type="button"
                        class="flow-button"
                        :disabled="form.processing || !form.isDirty"
                        @click="discard"
                    >
                        Discard changes</button
                    ><button
                        v-if="canEdit"
                        class="flow-button primary"
                        :disabled="form.processing || !form.isDirty"
                    >
                        {{ form.processing ? 'Saving…' : 'Save settings' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
<style scoped>
.settings-shell {
    display: grid;
    grid-template-columns: 255px minmax(0, 1fr);
    gap: 24px;
    margin-top: 24px;
}
.settings-nav {
    align-self: start;
    position: sticky;
    top: 20px;
}
.settings-nav > input {
    margin-bottom: 14px;
}
.settings-nav > button {
    width: 100%;
    display: flex;
    gap: 12px;
    align-items: flex-start;
    text-align: left;
    padding: 15px 12px;
    border: 1px solid transparent;
    border-radius: 10px;
    margin-bottom: 6px;
    cursor: pointer;
}
.settings-nav > button.active {
    background: #fff1f2;
    border-color: #f4d8da;
    color: #a3161e;
}
.settings-nav b,
.settings-nav small {
    display: block;
}
.settings-nav b {
    font-size: 13px;
}
.settings-nav small {
    font-size: 11px;
    color: #6b7280;
    margin-top: 4px;
}
.settings-note {
    padding: 16px;
    display: flex;
    gap: 10px;
    background: #f1f5f9;
    border-radius: 10px;
    margin-top: 20px;
    font-size: 12px;
    color: #64748b;
}
.settings-note svg {
    flex-shrink: 0;
}
.settings-fields {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 22px;
    margin: 20px 0;
}
.settings-fields label {
    display: flex;
    flex-direction: column;
    gap: 7px;
    font-weight: 600;
    font-size: 13px;
}
.settings-fields label span,
.settings-fields small {
    font-weight: 400;
    color: #6b7280;
    font-size: 12px;
}
.wide {
    grid-column: 1/-1;
}
.asset-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
    margin-top: 25px;
}
.asset-card {
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 18px;
}
.asset-card h3,
.fixed-preferences h3 {
    font-weight: 600;
}
.asset-card p,
.asset-card small {
    font-size: 12px;
    color: #6b7280;
    display: block;
    margin: 8px 0;
}
.asset-card input {
    font-size: 12px;
    margin: 12px 0;
    max-width: 100%;
}
.logo-preview {
    height: 130px;
    display: grid;
    place-items: center;
    background: repeating-conic-gradient(#f3f4f6 0% 25%, white 0% 50%) 50%/20px
        20px;
    border: 1px solid #eee;
    border-radius: 8px;
    margin: 14px 0;
}
.logo-preview img {
    max-width: 90%;
    max-height: 90px;
    object-fit: contain;
}
.logo-preview b {
    font-size: 30px;
    color: #a3161e;
}
.browser-preview {
    margin: 14px 0;
    height: 130px;
    background: #f1f3f7;
    border-radius: 8px;
    overflow: hidden;
    border: 1px solid #ddd;
}
.browser-preview > div:first-child {
    display: flex;
    gap: 8px;
    align-items: center;
    background: white;
    padding: 12px;
    font-size: 12px;
}
.browser-preview img {
    width: 18px;
    height: 18px;
}
.browser-preview span:nth-child(2) {
    flex: 1;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.browser-address {
    margin: 10px;
    border-radius: 20px;
    background: white;
    padding: 8px 12px;
    color: #94a3b8;
    font-size: 11px;
}
.settings-status {
    padding: 7px 12px;
    border-radius: 20px;
    background: #ecfdf5;
    color: #166534;
    font-size: 12px;
}
.save-bar {
    position: sticky;
    bottom: 12px;
    display: flex;
    align-items: center;
    gap: 10px;
    background: white;
    padding: 16px;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    box-shadow: 0 4px 18px #0000000d;
}
.save-bar > span {
    flex: 1;
    font-size: 12px;
    color: #6b7280;
}
.document-preview {
    padding: 24px;
    border: 1px solid #e5e7eb;
    border-top: 3px solid #a3161e;
    border-radius: 10px;
    line-height: 1.8;
}
.document-preview img {
    max-height: 50px;
    max-width: 160px;
}
.document-preview h3 {
    font-size: 20px;
    font-weight: 600;
}
.document-preview p,
.document-preview small {
    color: #6b7280;
    white-space: pre-line;
}
.document-preview hr {
    margin: 16px 0;
}
.document-preview > span {
    display: block;
    text-align: center;
    padding: 30px;
    color: #cbd5e1;
}
.footer-preview {
    border-top: 1px solid #eee;
    padding-top: 12px;
    font-size: 12px;
}
.login-preview {
    background: linear-gradient(140deg, #a3161e, #650d13);
    border-radius: 12px;
    padding: 30px;
    color: white;
}
.login-preview h3 {
    font-size: 25px;
    margin: 20px 0;
}
.login-preview p,
.login-preview small {
    opacity: 0.8;
}
.fixed-preferences {
    padding: 20px;
    background: #f8fafc;
    margin-top: 20px;
    border-radius: 10px;
}
.fixed-preferences p {
    font-size: 12px;
    color: #64748b;
    margin-top: 8px;
}
.settings-errors {
    border: 1px solid #fecaca;
    border-radius: 10px;
    padding: 16px;
    background: #fef2f2;
    color: #991b1b;
    margin-bottom: 15px;
}
.settings-errors p {
    margin: 6px 0;
    font-size: 13px;
}
fieldset {
    border: 0;
    padding: 0;
    min-width: 0;
}
@media (max-width: 1100px) {
    .settings-shell {
        grid-template-columns: 210px minmax(0, 1fr);
    }
    .asset-grid {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 800px) {
    .settings-shell {
        grid-template-columns: 1fr;
    }
    .settings-nav {
        position: static;
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }
    .settings-nav > button {
        width: auto;
    }
    .settings-nav > input {
        width: 100%;
    }
    .settings-nav small,
    .settings-note {
        display: none;
    }
    .settings-fields {
        grid-template-columns: 1fr;
    }
    .wide {
        grid-column: auto;
    }
    .save-bar {
        flex-wrap: wrap;
    }
    .save-bar > span {
        flex-basis: 100%;
    }
}
</style>
