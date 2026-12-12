<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import FlowIcon from '@/components/FlowIcon.vue';
import { update, test } from '@/routes/system-settings/mail';

export type MailSettings = {
    enabled: boolean;
    host: string;
    port: number;
    encryption: 'tls' | 'ssl' | 'none';
    username: string;
    from_address: string;
    from_name: string;
    has_password: boolean;
    version: number;
};
const props = defineProps<{ settings: MailSettings; canEdit: boolean }>();
const emit = defineEmits<{ dirty: [value: boolean] }>();
const saved = ref({ ...props.settings });
const form = reactive({
    ...props.settings,
    password: '',
    clear_password: false,
});
const recipient = ref('');
const busy = ref<'save' | 'test' | null>(null);
const notice = ref('');
const errors = ref<Record<string, string[]>>({});
const dirty = computed(
    () =>
        JSON.stringify({ ...form, password: '', clear_password: false }) !==
            JSON.stringify({
                ...saved.value,
                password: '',
                clear_password: false,
            }) ||
        !!form.password ||
        form.clear_password,
);
watch(dirty, (value) => emit('dirty', value));
function reset() {
    Object.assign(form, saved.value, { password: '', clear_password: false });
    errors.value = {};
    notice.value = '';
}
async function submit(kind: 'save' | 'test') {
    if (busy.value || !props.canEdit) return;
    busy.value = kind;
    errors.value = {};
    notice.value = '';
    try {
        const token = document.cookie
            .split('; ')
            .find((row) => row.startsWith('XSRF-TOKEN='))
            ?.slice('XSRF-TOKEN='.length);
        const response = await fetch(
            kind === 'save' ? update.url() : test.url(),
            {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(token
                        ? { 'X-XSRF-TOKEN': decodeURIComponent(token) }
                        : {}),
                },
                body: JSON.stringify(
                    kind === 'save'
                        ? form
                        : {
                              recipient: recipient.value,
                              version: saved.value.version,
                          },
                ),
            },
        );
        const data = await response.json();
        if (!response.ok) {
            errors.value = data.errors || {
                request: [
                    response.status === 419
                        ? 'Your session expired. Refresh this page and try again.'
                        : response.status === 429
                          ? 'Too many attempts. Wait a minute before trying again.'
                          : data.message || 'Unable to complete the request.',
                ],
            };
            return;
        }
        if (kind === 'save') {
            saved.value = data.settings;
            Object.assign(form, data.settings, {
                password: '',
                clear_password: false,
            });
        }
        notice.value = data.message;
    } catch {
        errors.value = {
            request: ['Unable to contact the server. Please try again.'],
        };
    } finally {
        busy.value = null;
    }
}
</script>
<template>
    <section class="flow-card mail-settings" @keydown.enter.prevent>
        <h2>
            <FlowIcon name="mail" />Mail server
            <span class="status" :class="{ enabled: saved.enabled }">{{
                saved.enabled ? 'SMTP enabled' : 'Environment defaults'
            }}</span>
        </h2>
        <div class="flow-body">
            <p class="flow-muted">
                Configure outgoing system email. Save your settings, then send a
                test message to verify delivery.
            </p>
            <fieldset :disabled="!canEdit || !!busy">
                <label class="toggle"
                    ><input v-model="form.enabled" type="checkbox" />Use this
                    SMTP server for system email</label
                >
                <p class="help">
                    When disabled, the system uses its existing environment mail
                    configuration.
                </p>
                <div class="fields">
                    <label
                        >SMTP host<input
                            v-model="form.host"
                            placeholder="smtp.example.com"
                            maxlength="253"
                            autocomplete="off"
                    /></label>
                    <label
                        >Port<input
                            v-model.number="form.port"
                            type="number"
                            min="1"
                            max="65535"
                    /></label>
                    <label
                        >Encryption<select v-model="form.encryption">
                            <option value="tls">STARTTLS (usually 587)</option>
                            <option value="ssl">SSL / TLS (usually 465)</option>
                            <option value="none">
                                None (local mail servers)
                            </option>
                        </select></label
                    >
                    <label
                        >Username<input
                            v-model="form.username"
                            maxlength="255"
                            autocomplete="off"
                            placeholder="mail@example.com"
                    /></label>
                    <label
                        >Password<input
                            v-model="form.password"
                            type="password"
                            maxlength="1024"
                            autocomplete="new-password"
                            :disabled="form.clear_password"
                            :placeholder="
                                saved.has_password
                                    ? 'Saved securely — leave blank to keep'
                                    : 'Enter SMTP password or app password'
                            "
                        /><small
                            >Stored encrypted. The saved password is never
                            displayed.</small
                        ></label
                    >
                    <label
                        >From email<input
                            v-model="form.from_address"
                            type="email"
                            placeholder="hello@example.com"
                            maxlength="255"
                    /></label>
                    <label
                        >From name<input
                            v-model="form.from_name"
                            placeholder="FLOW Travel & Tours"
                            maxlength="150"
                    /></label>
                </div>
                <label v-if="saved.has_password" class="toggle"
                    ><input
                        v-model="form.clear_password"
                        type="checkbox"
                    />Remove saved password</label
                >
            </fieldset>
            <div v-if="canEdit" class="actions">
                <span class="help">{{
                    dirty
                        ? 'Unsaved mail settings'
                        : 'Mail settings are up to date'
                }}</span>
                <button
                    type="button"
                    class="flow-button"
                    :disabled="!!busy || !dirty"
                    @click="reset"
                >
                    Discard
                </button>
                <button
                    type="button"
                    class="flow-button primary"
                    :disabled="!!busy || !dirty"
                    @click="submit('save')"
                >
                    {{ busy === 'save' ? 'Saving…' : 'Save mail settings' }}
                </button>
            </div>
            <div class="test-panel">
                <h3>Send a test email</h3>
                <p class="help">
                    Uses the saved SMTP settings. Save any changes before
                    testing.
                </p>
                <div class="test-row">
                    <input
                        v-model="recipient"
                        type="email"
                        placeholder="Recipient email address"
                        aria-label="Test recipient email"
                        :disabled="!canEdit || !!busy"
                    />
                    <button
                        type="button"
                        class="flow-button"
                        :disabled="
                            !canEdit ||
                            !!busy ||
                            dirty ||
                            !saved.enabled ||
                            !recipient
                        "
                        @click="submit('test')"
                    >
                        <FlowIcon name="mail" />{{
                            busy === 'test' ? 'Sending…' : 'Send test email'
                        }}
                    </button>
                </div>
            </div>
            <div v-if="notice" class="message success" role="status">
                {{ notice }}
            </div>
            <div
                v-if="Object.keys(errors).length"
                class="message error"
                role="alert"
            >
                <p v-for="(messages, field) in errors" :key="field">
                    {{ messages.join(' ') }}
                </p>
            </div>
        </div>
    </section>
</template>
<style scoped>
h2 {
    display: flex;
    align-items: center;
    gap: 10px;
}
.status {
    margin-left: auto;
    background: #f1f5f9;
    color: #64748b;
    font-size: 11px;
    padding: 5px 9px;
    border-radius: 20px;
}
.status.enabled {
    background: #dcfce7;
    color: #166534;
}
fieldset {
    border: 0;
    margin: 0;
    padding: 0;
    min-width: 0;
}
.fields {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
    margin: 22px 0;
}
label {
    display: flex;
    flex-direction: column;
    gap: 7px;
    font-size: 12px;
    font-weight: 600;
    color: #334155;
}
input:not([type='checkbox']),
select {
    width: 100%;
    border: 1px solid #dbe3ec;
    border-radius: 9px;
    background: white;
    padding: 11px 12px;
    font-size: 13px;
    color: #0f172a;
}
input:focus,
select:focus {
    outline: 2px solid #bfdbfe;
    border-color: #3b82f6;
}
.toggle {
    flex-direction: row;
    align-items: center;
    margin-top: 16px;
}
.help,
small {
    color: #64748b;
    font-size: 12px;
    line-height: 1.6;
    font-weight: 400;
}
.actions {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 22px;
    flex-wrap: wrap;
}
.actions span {
    margin-right: auto;
}
.test-panel {
    border-top: 1px solid #e2e8f0;
    margin-top: 24px;
    padding-top: 20px;
}
h3 {
    font-size: 14px;
    font-weight: 600;
}
.test-row {
    display: flex;
    gap: 10px;
    margin-top: 12px;
}
.test-row input {
    flex: 1;
    min-width: 0;
}
.message {
    padding: 12px 14px;
    border-radius: 10px;
    margin-top: 18px;
    font-size: 13px;
}
.success {
    background: #f0fdf4;
    color: #166534;
}
.error {
    background: #fef2f2;
    color: #b91c1c;
}
@media (max-width: 640px) {
    .fields {
        grid-template-columns: 1fr;
    }
    .test-row {
        flex-direction: column;
    }
}
</style>
